<?php

namespace App\Services;

use App\Models\SatkerSetting;
use App\Support\SafeHtml;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class SimtepaJsonService
{
    public const string PHOTO_BASE_URL = 'https://img.badilag.net/cache/foto_formal/300/';

    /**
     * Fetch, sanitize, and cache public official profiles from an official SIMTEPA Share Data JSON endpoint.
     *
     * Strictly omits sensitive personal data (NIP, birth date/place, religion, personal contact)
     * in accordance with SK Dirjen Badilag public privacy guidelines.
     *
     * @return array<int, array{
     *     nama_gelar: string,
     *     jabatan: string,
     *     pangkat_ruang: string,
     *     tmt_jabatan: string,
     *     photo_url: ?string,
     *     riwayat_pendidikan_html: string,
     *     riwayat_pekerjaan_html: string,
     * }>|null
     */
    public function fetchProfiles(?string $jsonUrl): ?array
    {
        if (! $this->isAllowedSimtepaJsonUrl($jsonUrl)) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.simtepa_fetch_in_tests', false)) {
            return null;
        }

        $cacheKey = 'simtepa.native.profiles.v1.'.sha1((string) $jsonUrl);
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && array_key_exists('ok', $cached)) {
            return $cached['ok'] ? $cached['profiles'] : null;
        }

        try {
            $response = Http::connectTimeout(2)
                ->timeout(5)
                ->withoutRedirecting()
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.0'])
                ->get((string) $jsonUrl);

            if (! $response->successful()) {
                Cache::put($cacheKey, ['ok' => false, 'profiles' => []], now()->addMinutes(10));

                return null;
            }

            $payload = $response->json();
            $profiles = $this->normalizePayload($payload);

            Cache::put($cacheKey, ['ok' => true, 'profiles' => $profiles], now()->addHours(2));

            return $profiles;
        } catch (Throwable) {
            Cache::put($cacheKey, ['ok' => false, 'profiles' => []], now()->addMinutes(10));

            return null;
        }
    }

    public function isAllowedSimtepaJsonUrl(?string $url): bool
    {
        if (! is_string($url) || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || str_contains($path, '..')) {
            return false;
        }

        return $scheme === 'https'
            && $host === 'simtepa.mahkamahagung.go.id'
            && str_starts_with($path, '/share/')
            && str_contains($path, '/json/');
    }

    /**
     * @return array<int, array{
     *     nama_gelar: string,
     *     jabatan: string,
     *     pangkat_ruang: string,
     *     tmt_jabatan: string,
     *     photo_url: ?string,
     *     riwayat_pendidikan_html: string,
     *     riwayat_pekerjaan_html: string,
     * }>
     */
    private function normalizePayload(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $rows = array_is_list($payload)
            ? $payload
            : (is_array($payload['data'] ?? null) ? $payload['data'] : []);

        $profiles = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = trim((string) ($row['nama_gelar'] ?? $row['nama_lengkap'] ?? $row['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $jabatan = trim((string) ($row['jabatan'] ?? ''));
            $pangkat = trim((string) ($row['pangkat_ruang'] ?? ''));
            $golongan = trim((string) ($row['golongan'] ?? ''));
            $pangkatDisplay = $pangkat !== ''
                ? ($golongan !== '' && ! str_contains($pangkat, $golongan) ? "{$pangkat} ({$golongan})" : $pangkat)
                : $golongan;

            $tmt = trim((string) ($row['tmt_jabatan_terakhir'] ?? ''));
            $photoRaw = trim((string) ($row['FotoFormal'] ?? $row['FotoPegawai'] ?? $row['foto'] ?? ''));
            $photoUrl = $this->resolvePhotoUrl($photoRaw);

            $eduRaw = trim((string) ($row['riwayat_pendidikan'] ?? ''));
            $workRaw = trim((string) ($row['riwayat_pekerjaan'] ?? ''));

            $profiles[] = [
                'nama_gelar' => $name,
                'jabatan' => $jabatan,
                'pangkat_ruang' => $pangkatDisplay,
                'tmt_jabatan' => $tmt,
                'photo_url' => $photoUrl,
                'riwayat_pendidikan_html' => $eduRaw !== '' ? SafeHtml::clean($eduRaw) : '',
                'riwayat_pekerjaan_html' => $workRaw !== '' ? SafeHtml::clean($workRaw) : '',
            ];
        }

        return $profiles;
    }

    private function resolvePhotoUrl(string $raw): ?string
    {
        if ($raw === '' || str_contains($raw, '..') || str_contains($raw, '\\')) {
            return null;
        }

        if (str_starts_with($raw, 'https://')) {
            $host = strtolower((string) parse_url($raw, PHP_URL_HOST));
            if (in_array($host, ['img.badilag.net', 'simtepa.mahkamahagung.go.id'], true)) {
                return SafeHtml::cleanUrl($raw);
            }

            return null;
        }

        $filename = basename($raw);
        if (preg_match('/^[A-Za-z0-9._-]+\.(?:jpe?g|png|webp)$/i', $filename) !== 1) {
            return null;
        }

        return self::PHOTO_BASE_URL.$filename;
    }

    /**
     * Fetch and parse the official Perma 7/2015 organization chart from SIMTEPA into a structured native tree.
     *
     * Optionally enriches functional and staff roles from SIMTEPA JSON endpoints (still strictly omitting PII).
     *
     * @return array{
     *     source_url: string,
     *     fetched_at: string,
     *     dasar_hukum: string,
     *     ketua: ?array{role: string, name: string, photo_url: ?string},
     *     wakil: ?array{role: string, name: string, photo_url: ?string},
     *     hakim: list<array{role: string, name: string, photo_url: ?string}>,
     *     panitera: ?array{role: string, name: string, photo_url: ?string},
     *     panmud: list<array{role: string, name: string, photo_url: ?string}>,
     *     kepaniteraan_groups: list<array{label: string, members: list<array{name: string, photo_url: ?string, jabatan?: string}>}>,
     *     sekretaris: ?array{role: string, name: string, photo_url: ?string},
     *     kasubbag: list<array{role: string, name: string, photo_url: ?string}>,
     *     kesekretariatan_fungsional: list<array{name: string, photo_url: ?string, jabatan: string}>,
     *     kesekretariatan_pelaksana: list<array{name: string, photo_url: ?string, jabatan: string}>,
     *     kesekretariatan_members: list<array{name: string, photo_url: ?string, jabatan?: string}>,
     * }|null
     */
    public function fetchOrganizationChart(?string $strukturUrl, ?SatkerSetting $satker = null): ?array
    {
        $resolvedUrl = $this->resolveAllowedStrukturUrl($strukturUrl, $satker);
        if ($resolvedUrl === null) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.simtepa_fetch_in_tests', false)) {
            return null;
        }

        $cacheKey = 'simtepa.native.orgchart.v2.'.sha1($resolvedUrl);
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('ok', $cached)) {
            return $cached['ok'] ? $cached['chart'] : null;
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout(8)
                ->withoutRedirecting()
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.2'])
                ->get($resolvedUrl);

            if (! $response->successful()) {
                Cache::put($cacheKey, ['ok' => false, 'chart' => null], now()->addMinutes(10));

                return null;
            }

            $chart = $this->parseOrganizationTreeHtml($response->body(), $resolvedUrl);
            if ($chart['ketua'] === null && $chart['wakil'] === null && $chart['panitera'] === null && $chart['sekretaris'] === null) {
                Cache::put($cacheKey, ['ok' => false, 'chart' => null], now()->addMinutes(10));

                return null;
            }

            $chart = $this->enrichOrganizationChartWithJsonRoles($chart, $resolvedUrl);

            Cache::put($cacheKey, ['ok' => true, 'chart' => $chart], now()->addHours(2));

            return $chart;
        } catch (Throwable) {
            Cache::put($cacheKey, ['ok' => false, 'chart' => null], now()->addMinutes(10));

            return null;
        }
    }

    /**
     * Parse SIMTEPA `/share/struktur_organisasi/{token}` HTML `<div class="tree">` into a clean native hierarchy.
     *
     * @return array{
     *     source_url: string,
     *     fetched_at: string,
     *     dasar_hukum: string,
     *     ketua: ?array{role: string, name: string, photo_url: ?string},
     *     wakil: ?array{role: string, name: string, photo_url: ?string},
     *     hakim: list<array{role: string, name: string, photo_url: ?string}>,
     *     panitera: ?array{role: string, name: string, photo_url: ?string},
     *     panmud: list<array{role: string, name: string, photo_url: ?string}>,
     *     kepaniteraan_groups: list<array{label: string, members: list<array{name: string, photo_url: ?string, jabatan?: string}>}>,
     *     sekretaris: ?array{role: string, name: string, photo_url: ?string},
     *     kasubbag: list<array{role: string, name: string, photo_url: ?string}>,
     *     kesekretariatan_fungsional: list<array{name: string, photo_url: ?string, jabatan: string}>,
     *     kesekretariatan_pelaksana: list<array{name: string, photo_url: ?string, jabatan: string}>,
     *     kesekretariatan_members: list<array{name: string, photo_url: ?string, jabatan?: string}>,
     * }
     */
    public function parseOrganizationTreeHtml(string $html, string $sourceUrl = ''): array
    {
        $chart = [
            'source_url' => $sourceUrl,
            'fetched_at' => now()->toIso8601String(),
            'dasar_hukum' => 'Peraturan Mahkamah Agung RI Nomor 7 Tahun 2015',
            'ketua' => null,
            'wakil' => null,
            'hakim' => [],
            'panitera' => null,
            'panmud' => [],
            'kepaniteraan_groups' => [],
            'sekretaris' => null,
            'kasubbag' => [],
            'kesekretariatan_fungsional' => [],
            'kesekretariatan_pelaksana' => [],
            'kesekretariatan_members' => [],
        ];

        if (trim($html) === '') {
            return $chart;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return $chart;
        }

        $xpath = new DOMXPath($dom);

        $legendSub = $xpath->query('//*[contains(@class, "legend-sub")]')?->item(0);
        if ($legendSub instanceof DOMElement) {
            $dasar = $this->cleanOrgText($legendSub->textContent);
            if ($dasar !== '') {
                $chart['dasar_hukum'] = $dasar;
            }
        }

        $listItems = $xpath->query('//div[contains(@class, "tree")]//li[not(contains(@class, "hidden-hakim")) and not(contains(@class, "hidden-spacer")) and not(contains(@class, "spacer-line"))]');
        if ($listItems === false) {
            return $chart;
        }

        $seenHakim = [];
        $seenPanmud = [];
        $seenKasubbag = [];

        foreach ($listItems as $liNode) {
            if (! $liNode instanceof DOMElement) {
                continue;
            }

            $roleSpan = $xpath->query('./a/span[1]', $liNode)?->item(0);
            if (! $roleSpan instanceof DOMElement) {
                continue;
            }

            $role = $this->cleanOrgText($roleSpan->textContent);
            if ($role === '') {
                continue;
            }

            $roleLower = mb_strtolower($role);

            if ($roleLower === 'ketua') {
                $chart['ketua'] = $this->extractSingleOfficial($xpath, $liNode, $role);
            } elseif ($roleLower === 'wakil ketua') {
                $chart['wakil'] = $this->extractSingleOfficial($xpath, $liNode, $role);
            } elseif ($roleLower === 'hakim') {
                foreach ($this->extractTableMembers($xpath, $liNode) as $member) {
                    $key = mb_strtolower($member['name']);
                    if (! isset($seenHakim[$key])) {
                        $seenHakim[$key] = true;
                        $chart['hakim'][] = ['role' => 'Hakim', ...$member];
                    }
                }
            } elseif ($roleLower === 'panitera') {
                $chart['panitera'] = $this->extractSingleOfficial($xpath, $liNode, $role);
            } elseif (str_starts_with($roleLower, 'panitera muda')) {
                $official = $this->extractSingleOfficial($xpath, $liNode, $role);
                if ($official !== null && ! isset($seenPanmud[$roleLower])) {
                    $seenPanmud[$roleLower] = true;
                    $chart['panmud'][] = $official;
                }
            } elseif (str_contains($roleLower, 'kelompok jabatan fungsional')) {
                $groupDivs = $xpath->query('./a//div[contains(@class, "list-scroll")]/div | ./div[contains(@class, "list-scroll")]/div', $liNode);
                if ($groupDivs !== false) {
                    foreach ($groupDivs as $gDiv) {
                        if (! $gDiv instanceof DOMElement) {
                            continue;
                        }
                        $lblNode = $xpath->query('.//div[contains(@class, "group-label")]', $gDiv)?->item(0);
                        $lblRaw = $lblNode instanceof DOMElement ? $this->cleanOrgText($lblNode->textContent) : 'Fungsional';
                        $lblClean = trim((string) preg_replace('/\s*\d+\s*$/', '', $lblRaw));
                        $members = $this->extractTableMembers($xpath, $gDiv, true);
                        if ($members !== []) {
                            $chart['kepaniteraan_groups'][] = [
                                'label' => $lblClean !== '' ? $lblClean : 'Jabatan Fungsional',
                                'members' => $members,
                            ];
                        }
                    }
                }
            } elseif ($roleLower === 'sekretaris') {
                $chart['sekretaris'] = $this->extractSingleOfficial($xpath, $liNode, $role);
            } elseif (str_contains($roleLower, 'kepala sub bagian') || str_contains($roleLower, 'kasubbag') || str_contains($roleLower, 'kepala bagian')) {
                $official = $this->extractSingleOfficial($xpath, $liNode, $role);
                if ($official !== null && ! isset($seenKasubbag[$roleLower])) {
                    $seenKasubbag[$roleLower] = true;
                    $chart['kasubbag'][] = $official;
                }
            } elseif (str_contains($roleLower, 'fungsional') && str_contains($roleLower, 'pelaksana')) {
                $chart['kesekretariatan_members'] = $this->extractTableMembers($xpath, $liNode);
            }
        }

        // Order Panitera Muda & Kasubbag cleanly following Perma 7/2015
        usort($chart['panmud'], static function (array $a, array $b): int {
            $rank = static function (string $role): int {
                $r = mb_strtolower($role);
                if (str_contains($r, 'permohonan')) {
                    return 1;
                }
                if (str_contains($r, 'gugatan')) {
                    return 2;
                }
                if (str_contains($r, 'hukum')) {
                    return 3;
                }

                return 9;
            };

            return $rank($a['role']) <=> $rank($b['role']);
        });

        usort($chart['kasubbag'], static function (array $a, array $b): int {
            $rank = static function (string $role): int {
                $r = mb_strtolower($role);
                if (str_contains($r, 'perencanaan')) {
                    return 1;
                }
                if (str_contains($r, 'kepegawaian')) {
                    return 2;
                }
                if (str_contains($r, 'umum')) {
                    return 3;
                }

                return 9;
            };

            return $rank($a['role']) <=> $rank($b['role']);
        });

        $chart['kesekretariatan_pelaksana'] = array_map(
            static fn (array $m): array => ['name' => $m['name'], 'photo_url' => $m['photo_url'], 'jabatan' => ''],
            $chart['kesekretariatan_members']
        );

        return $chart;
    }

    /**
     * Enrich parsed organization chart with exact non-PII jabatan from SIMTEPA JSON feeds when reachable.
     *
     * @param  array<string, mixed>  $chart
     * @return array<string, mixed>
     */
    private function enrichOrganizationChartWithJsonRoles(array $chart, string $resolvedUrl): array
    {
        if (preg_match('/([a-f0-9]{32})/i', $resolvedUrl, $m) !== 1) {
            return $chart;
        }

        $token = strtolower($m[1]);
        $kepProfiles = $this->fetchProfiles("https://simtepa.mahkamahagung.go.id/share/profil_kepaniteraan/json/{$token}") ?? [];
        $pelProfiles = $this->fetchProfiles("https://simtepa.mahkamahagung.go.id/share/profil_pelaksana/json/{$token}") ?? [];
        $fungProfiles = $this->fetchProfiles("https://simtepa.mahkamahagung.go.id/share/profil_fungsional/json/{$token}") ?? [];

        $roleByName = [];
        foreach ([$kepProfiles, $fungProfiles, $pelProfiles] as $list) {
            foreach ($list as $profile) {
                $key = mb_strtolower(trim((string) ($profile['nama_gelar'] ?? '')));
                $jab = trim((string) ($profile['jabatan'] ?? ''));
                if ($key !== '' && $jab !== '') {
                    $roleByName[$key] = $jab;
                }
            }
        }

        if ($roleByName === []) {
            return $chart;
        }

        // Split Juru Sita Pengganti into its own Perma 7/2015 subgroup under Kepaniteraan
        $rebuiltKepGroups = [];
        $jspMembers = [];
        foreach ($chart['kepaniteraan_groups'] as $group) {
            $labelLower = mb_strtolower((string) ($group['label'] ?? ''));
            if (str_contains($labelLower, 'juru sita') || str_contains($labelLower, 'jurusita')) {
                $regularJs = [];
                foreach ($group['members'] as $member) {
                    $jab = $roleByName[mb_strtolower($member['name'])] ?? '';
                    if (str_contains(mb_strtolower($jab), 'pengganti')) {
                        $jspMembers[] = [...$member, 'jabatan' => $jab];
                    } else {
                        $regularJs[] = [...$member, 'jabatan' => $jab];
                    }
                }
                if ($regularJs !== []) {
                    $rebuiltKepGroups[] = ['label' => 'Jurusita', 'members' => $regularJs];
                }
            } else {
                $rebuiltKepGroups[] = [
                    'label' => $group['label'],
                    'members' => array_map(
                        static fn (array $member): array => [
                            ...$member,
                            'jabatan' => $roleByName[mb_strtolower($member['name'])] ?? '',
                        ],
                        $group['members']
                    ),
                ];
            }
        }
        if ($jspMembers !== []) {
            $rebuiltKepGroups[] = ['label' => 'Jurusita Pengganti', 'members' => $jspMembers];
        }
        $chart['kepaniteraan_groups'] = $rebuiltKepGroups;

        // Separate Jabatan Fungsional Kesekretariatan (Pranata Komputer, Arsiparis, etc.) from Staf Pelaksana
        $fungsionalKeywords = ['pranata komputer', 'arsiparis', 'auditor', 'perencana', 'pustakawan', 'pranata keuangan', 'analis pengelolaan keuangan', 'analis sdm', 'analis anggaran', 'statistisi'];
        $fungsional = [];
        $pelaksana = [];

        foreach ($chart['kesekretariatan_members'] as $member) {
            $jab = $roleByName[mb_strtolower($member['name'])] ?? '';
            $jabLower = mb_strtolower($jab);
            $enriched = [
                'name' => $member['name'],
                'photo_url' => $member['photo_url'],
                'jabatan' => $jab,
            ];

            $isFung = false;
            foreach ($fungsionalKeywords as $kw) {
                if (str_contains($jabLower, $kw)) {
                    $isFung = true;
                    break;
                }
            }

            if ($isFung) {
                $fungsional[] = $enriched;
            } else {
                $pelaksana[] = $enriched;
            }
        }

        $chart['kesekretariatan_fungsional'] = $fungsional;
        $chart['kesekretariatan_pelaksana'] = $pelaksana;

        return $chart;
    }

    private function resolveAllowedStrukturUrl(?string $strukturUrl, ?SatkerSetting $satker): ?string
    {
        $candidate = SafeHtml::cleanUrl($strukturUrl);
        if ($candidate !== null) {
            $parts = parse_url($candidate);
            if (is_array($parts)
                && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
                && strtolower((string) ($parts['host'] ?? '')) === 'simtepa.mahkamahagung.go.id'
                && str_starts_with((string) ($parts['path'] ?? ''), '/share/struktur_organisasi/')) {
                return $candidate;
            }
        }

        $token = $satker?->extractSimtepaToken();
        if ($token !== null) {
            return "https://simtepa.mahkamahagung.go.id/share/struktur_organisasi/{$token}";
        }

        return null;
    }

    /**
     * @return array{role: string, name: string, photo_url: ?string}|null
     */
    private function extractSingleOfficial(DOMXPath $xpath, DOMElement $liContainer, string $role): ?array
    {
        $font = $xpath->query('./a//font[contains(@class, "detail")] | ./font[contains(@class, "detail")]', $liContainer)?->item(0);
        $img = $xpath->query('./a//img[@src] | ./img[@src]', $liContainer)?->item(0);
        $name = $font instanceof DOMElement ? $this->cleanOrgText($font->textContent) : '';

        if ($name === '') {
            $spans = $xpath->query('./a/span', $liContainer);
            if ($spans !== false && $spans->length >= 2) {
                $name = $this->cleanOrgText($spans->item(1)?->textContent ?? '');
            }
        }

        if ($name === '') {
            return null;
        }

        $photoSrc = $img instanceof DOMElement ? trim((string) $img->getAttribute('src')) : '';

        return [
            'role' => $role,
            'name' => $name,
            'photo_url' => $photoSrc !== '' ? $this->resolvePhotoUrl($photoSrc) : null,
        ];
    }

    /**
     * @return list<array{name: string, photo_url: ?string}>
     */
    private function extractTableMembers(DOMXPath $xpath, DOMElement $container, bool $allowDescendants = false): array
    {
        $query = $allowDescendants
            ? './/table//tr'
            : './a//table//tr | ./table//tr | ./div//table//tr';
        $rows = $xpath->query($query, $container);
        if ($rows === false) {
            return [];
        }

        $members = [];
        $seen = [];

        foreach ($rows as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }
            $tds = $xpath->query('./td', $row);
            if ($tds === false || $tds->length === 0) {
                continue;
            }
            $img = $xpath->query('.//img[@src]', $row)?->item(0);
            $nameCell = $tds->length >= 2 ? $tds->item(1) : $tds->item(0);
            $name = $this->cleanOrgText($nameCell?->textContent ?? '');
            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $photoSrc = $img instanceof DOMElement ? trim((string) $img->getAttribute('src')) : '';
            $members[] = [
                'name' => $name,
                'photo_url' => $photoSrc !== '' ? $this->resolvePhotoUrl($photoSrc) : null,
            ];
        }

        return $members;
    }

    private function cleanOrgText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $decoded)));
    }
}
