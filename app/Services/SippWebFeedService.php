<?php

namespace App\Services;

use App\Support\SafeHtml;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class SippWebFeedService
{
    /**
     * Fetch and parse real-time hearing schedules from a satker's SIPP Web (`/list_jadwal_sidang`).
     *
     * @return array{
     *     source_url: string,
     *     fetched_at: string,
     *     stale: bool,
     *     items: list<array{
     *         no: string,
     *         tanggal_sidang: string,
     *         nomor_perkara: string,
     *         sidang_keliling: bool,
     *         ruang_sidang: string,
     *         agenda: string,
     *         detail_url: ?string
     *     }>
     * }|null
     */
    public function fetchSchedules(?string $baseUrl, int $page = 1, int $timeoutSeconds = 7, bool $allowStaleRefresh = false): ?array
    {
        $origin = $this->normalizeBaseUrl($baseUrl);
        if ($origin === null) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.sipp_fetch_in_tests', false)) {
            return null;
        }

        $safePage = max(1, min(20, $page));
        $targetUrl = $safePage > 1
            ? "{$origin}/list_jadwal_sidang/page/{$safePage}"
            : "{$origin}/list_jadwal_sidang";

        $cacheKey = 'sipp.native.schedules.v1.'.sha1($targetUrl);
        $staleKey = $cacheKey.'.stale';

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('ok', $cached)) {
            if ($cached['ok']) {
                return $cached['payload'];
            }

            $stale = Cache::get($staleKey);

            return is_array($stale) ? [...$stale, 'stale' => true] : null;
        }

        $safeTimeout = max(1, min(15, $timeoutSeconds));
        $connectTimeout = min(3, $safeTimeout);

        if ($allowStaleRefresh) {
            $stale = Cache::get($staleKey);
            if (is_array($stale)) {
                if (function_exists('fastcgi_finish_request') && ! app()->runningUnitTests()) {
                    $service = $this;
                    defer(static function () use ($service, $origin, $targetUrl, $cacheKey, $staleKey, $connectTimeout, $safeTimeout): void {
                        $service->refreshSchedulesCache($origin, $targetUrl, $cacheKey, $staleKey, $connectTimeout, $safeTimeout);
                    });
                }

                return [...$stale, 'stale' => true];
            }
        }

        return $this->refreshSchedulesCache($origin, $targetUrl, $cacheKey, $staleKey, $connectTimeout, $safeTimeout);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function refreshSchedulesCache(
        string $origin,
        string $targetUrl,
        string $cacheKey,
        string $staleKey,
        int $connectTimeout,
        int $safeTimeout,
    ): ?array {
        try {
            $response = Http::connectTimeout($connectTimeout)
                ->timeout($safeTimeout)
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.3'])
                ->get($targetUrl);

            if (! $response->successful()) {
                return $this->failWithStale($cacheKey, $staleKey);
            }

            $items = $this->parseSchedulesHtml($response->body(), $origin);
            $payload = [
                'source_url' => $targetUrl,
                'fetched_at' => now()->toIso8601String(),
                'stale' => false,
                'items' => $items,
            ];

            Cache::put($cacheKey, ['ok' => true, 'payload' => $payload], now()->addMinutes(10));
            Cache::put($staleKey, $payload, now()->addHours(24));

            return $payload;
        } catch (Throwable) {
            return $this->failWithStale($cacheKey, $staleKey);
        }
    }

    /**
     * Fetch and parse real-time monthly case statistics from SIPP Web (`/statistik_perkara`).
     *
     * @return array{
     *     source_url: string,
     *     fetched_at: string,
     *     stale: bool,
     *     year: int,
     *     month: int,
     *     available_years: list<int>,
     *     totals: array{sisa_lalu: int, masuk: int, putus: int, minutasi: int, belum_minutasi: int, sisa: int, rasio_putus: float},
     *     rows: list<array{
     *         klasifikasi: string,
     *         sisa_lalu: int,
     *         masuk: int,
     *         putus: int,
     *         minutasi: int,
     *         belum_minutasi: int,
     *         sisa: int
     *     }>
     * }|null
     */
    public function fetchStatistics(?string $baseUrl, ?int $year = null, ?int $month = null): ?array
    {
        $origin = $this->normalizeBaseUrl($baseUrl);
        if ($origin === null) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.sipp_fetch_in_tests', false)) {
            return null;
        }

        $targetYear = ($year !== null && $year >= 2015 && $year <= ((int) date('Y') + 1)) ? $year : (int) date('Y');
        $targetMonth = ($month !== null && $month >= 1 && $month <= 12) ? $month : (int) date('n');
        $targetUrl = "{$origin}/statistik_perkara";

        $cacheKey = 'sipp.native.stats.v1.'.sha1("{$targetUrl}|{$targetYear}|{$targetMonth}");
        $staleKey = $cacheKey.'.stale';

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('ok', $cached)) {
            if ($cached['ok']) {
                return $cached['payload'];
            }

            $stale = Cache::get($staleKey);

            return is_array($stale) ? [...$stale, 'stale' => true] : null;
        }

        try {
            $client = Http::connectTimeout(3)
                ->timeout(7)
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.2']);

            $isDefaultCurrent = $year === null && $month === null;
            $response = $isDefaultCurrent
                ? $client->get($targetUrl)
                : $client->asForm()->post($targetUrl, [
                    'bulan' => str_pad((string) $targetMonth, 2, '0', STR_PAD_LEFT),
                    'tahun' => (string) $targetYear,
                ]);

            if (! $response->successful()) {
                return $this->failWithStale($cacheKey, $staleKey);
            }

            $parsed = $this->parseStatisticsHtml($response->body(), $targetYear, $targetMonth);
            $payload = [
                'source_url' => $targetUrl,
                'fetched_at' => now()->toIso8601String(),
                'stale' => false,
                ...$parsed,
            ];

            Cache::put($cacheKey, ['ok' => true, 'payload' => $payload], now()->addMinutes(30));
            Cache::put($staleKey, $payload, now()->addHours(24));

            return $payload;
        } catch (Throwable) {
            return $this->failWithStale($cacheKey, $staleKey);
        }
    }

    /**
     * Fetch and parse real-time case tracking list from SIPP Web (`/list_perkara`).
     *
     * @return array{
     *     source_url: string,
     *     fetched_at: string,
     *     stale: bool,
     *     page: int,
     *     items: list<array{
     *         no: string,
     *         nomor_perkara: string,
     *         tanggal_register: string,
     *         klasifikasi: string,
     *         para_pihak: string,
     *         status_perkara: string,
     *         lama_proses: string,
     *         detail_url: ?string
     *     }>
     * }|null
     */
    public function fetchCases(?string $baseUrl, int $page = 1, ?string $search = null): ?array
    {
        $origin = $this->normalizeBaseUrl($baseUrl);
        if ($origin === null) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.sipp_fetch_in_tests', false)) {
            return null;
        }

        $safePage = max(1, min(20, $page));
        $trimmedSearch = trim((string) $search);
        $targetUrl = $trimmedSearch !== ''
            ? "{$origin}/list_perkara/search"
            : ($safePage > 1 ? "{$origin}/list_perkara/page/{$safePage}" : "{$origin}/list_perkara");

        $cacheKey = 'sipp.native.cases.v1.'.sha1("{$targetUrl}|{$trimmedSearch}");
        $staleKey = $cacheKey.'.stale';

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('ok', $cached)) {
            if ($cached['ok']) {
                return $cached['payload'];
            }

            $stale = Cache::get($staleKey);

            return is_array($stale) ? [...$stale, 'stale' => true] : null;
        }

        try {
            $client = Http::connectTimeout(3)
                ->timeout(7)
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.2']);

            $response = $trimmedSearch !== ''
                ? $client->asForm()->post($targetUrl, ['search_keyword' => $trimmedSearch])
                : $client->get($targetUrl);

            if (! $response->successful()) {
                return $this->failWithStale($cacheKey, $staleKey);
            }

            $items = $this->parseCasesHtml($response->body(), $origin);
            $payload = [
                'source_url' => $trimmedSearch !== '' ? "{$origin}/list_perkara" : $targetUrl,
                'fetched_at' => now()->toIso8601String(),
                'stale' => false,
                'page' => $safePage,
                'items' => $items,
            ];

            Cache::put($cacheKey, ['ok' => true, 'payload' => $payload], now()->addMinutes(5));
            Cache::put($staleKey, $payload, now()->addHours(24));

            return $payload;
        } catch (Throwable) {
            return $this->failWithStale($cacheKey, $staleKey);
        }
    }

    /**
     * Parse `#tablePerkaraAll` from SIPP `/list_jadwal_sidang`.
     *
     * @return list<array{
     *     no: string,
     *     tanggal_sidang: string,
     *     nomor_perkara: string,
     *     sidang_keliling: bool,
     *     ruang_sidang: string,
     *     agenda: string,
     *     detail_url: ?string
     * }>
     */
    public function parseSchedulesHtml(string $html, string $origin): array
    {
        $xpath = $this->createXPath($html);
        if ($xpath === null) {
            return [];
        }

        $rows = $xpath->query('//table[@id="tablePerkaraAll"]//tr');
        if ($rows === false) {
            return [];
        }

        $items = [];
        foreach ($rows as $index => $row) {
            if (! $row instanceof DOMElement || $index === 0) {
                continue;
            }

            $cells = $xpath->query('./td', $row);
            if ($cells === false || $cells->length < 6) {
                continue;
            }

            $nomor = $this->cleanText($cells->item(2)?->textContent ?? '');
            if ($nomor === '' || strcasecmp($nomor, 'Nomor Perkara') === 0) {
                continue;
            }

            $detailUrl = null;
            if ($cells->length >= 7) {
                $link = $xpath->query('.//a', $cells->item(6))?->item(0);
                if ($link instanceof DOMElement) {
                    $onClick = (string) $link->getAttribute('onclick');
                    if ($onClick === '') {
                        $onClick = (string) $link->getAttribute('onClick');
                    }
                    if (preg_match("/detilSidang\('([^']+)'\)/", $onClick, $m) === 1) {
                        $detailUrl = SafeHtml::cleanUrl("{$origin}/detil_jadwal_sidang/".rawurlencode($m[1]));
                    } else {
                        $href = trim((string) $link->getAttribute('href'));
                        if ($href !== '' && $href !== '#') {
                            $detailUrl = SafeHtml::cleanUrl(str_starts_with($href, 'http') ? $href : "{$origin}/".ltrim($href, '/'));
                        }
                    }
                }
            }

            $kelilingText = strtoupper($this->cleanText($cells->item(3)?->textContent ?? ''));

            $items[] = [
                'no' => $this->cleanText($cells->item(0)?->textContent ?? (string) count($items) + 1),
                'tanggal_sidang' => $this->cleanText($cells->item(1)?->textContent ?? ''),
                'nomor_perkara' => $nomor,
                'sidang_keliling' => str_contains($kelilingText, 'YA'),
                'ruang_sidang' => $this->cleanText($cells->item(4)?->textContent ?? ''),
                'agenda' => $this->cleanText($cells->item(5)?->textContent ?? ''),
                'detail_url' => $detailUrl,
            ];
        }

        return $items;
    }

    /**
     * Parse `#tablePerkaraAll` and period dropdowns from SIPP `/statistik_perkara`.
     *
     * @return array{
     *     year: int,
     *     month: int,
     *     available_years: list<int>,
     *     totals: array{sisa_lalu: int, masuk: int, putus: int, minutasi: int, belum_minutasi: int, sisa: int, rasio_putus: float},
     *     rows: list<array{
     *         klasifikasi: string,
     *         sisa_lalu: int,
     *         masuk: int,
     *         putus: int,
     *         minutasi: int,
     *         belum_minutasi: int,
     *         sisa: int
     *     }>
     * }
     */
    public function parseStatisticsHtml(string $html, int $fallbackYear, int $fallbackMonth): array
    {
        $xpath = $this->createXPath($html);
        $availableYears = [];
        $selectedYear = $fallbackYear;
        $selectedMonth = $fallbackMonth;
        $parsedRows = [];

        if ($xpath !== null) {
            $yearOpts = $xpath->query('//select[@name="tahun"]/option');
            if ($yearOpts !== false) {
                foreach ($yearOpts as $opt) {
                    if (! $opt instanceof DOMElement) {
                        continue;
                    }
                    $val = (int) trim($opt->getAttribute('value') ?: $opt->textContent);
                    if ($val >= 2010 && $val <= ((int) date('Y') + 1)) {
                        $availableYears[] = $val;
                        if ($opt->hasAttribute('selected')) {
                            $selectedYear = $val;
                        }
                    }
                }
            }

            $monthOpts = $xpath->query('//select[@name="bulan"]/option');
            if ($monthOpts !== false) {
                foreach ($monthOpts as $opt) {
                    if ($opt instanceof DOMElement && $opt->hasAttribute('selected')) {
                        $mVal = (int) trim($opt->getAttribute('value'));
                        if ($mVal >= 1 && $mVal <= 12) {
                            $selectedMonth = $mVal;
                        }
                    }
                }
            }

            $rows = $xpath->query('//table[@id="tablePerkaraAll"]//tr');
            if ($rows !== false) {
                foreach ($rows as $index => $row) {
                    if (! $row instanceof DOMElement || $index === 0) {
                        continue;
                    }
                    $cells = $xpath->query('./td', $row);
                    if ($cells === false || $cells->length < 8) {
                        continue;
                    }
                    $klasifikasi = $this->cleanText($cells->item(1)?->textContent ?? '');
                    if ($klasifikasi === '' || strcasecmp($klasifikasi, 'Klasifikasi') === 0 || strcasecmp($klasifikasi, 'Total') === 0) {
                        continue;
                    }

                    $parsedRows[] = [
                        'klasifikasi' => $klasifikasi,
                        'sisa_lalu' => $this->toInt($cells->item(2)?->textContent ?? '0'),
                        'masuk' => $this->toInt($cells->item(3)?->textContent ?? '0'),
                        'putus' => $this->toInt($cells->item(4)?->textContent ?? '0'),
                        'minutasi' => $this->toInt($cells->item(5)?->textContent ?? '0'),
                        'belum_minutasi' => $this->toInt($cells->item(6)?->textContent ?? '0'),
                        'sisa' => $this->toInt($cells->item(7)?->textContent ?? '0'),
                    ];
                }
            }
        }

        if ($availableYears === []) {
            $cur = (int) date('Y');
            $availableYears = range($cur, $cur - 4);
        } else {
            $availableYears = array_values(array_unique($availableYears));
            rsort($availableYears);
        }

        $sisaLalu = array_sum(array_column($parsedRows, 'sisa_lalu'));
        $masuk = array_sum(array_column($parsedRows, 'masuk'));
        $putus = array_sum(array_column($parsedRows, 'putus'));
        $minutasi = array_sum(array_column($parsedRows, 'minutasi'));
        $belumMinutasi = array_sum(array_column($parsedRows, 'belum_minutasi'));
        $sisa = array_sum(array_column($parsedRows, 'sisa'));
        $beban = $sisaLalu + $masuk;
        $rasioPutus = $beban > 0 ? round(($putus / $beban) * 100, 1) : 0.0;

        return [
            'year' => $selectedYear,
            'month' => $selectedMonth,
            'available_years' => $availableYears,
            'totals' => [
                'sisa_lalu' => $sisaLalu,
                'masuk' => $masuk,
                'putus' => $putus,
                'minutasi' => $minutasi,
                'belum_minutasi' => $belumMinutasi,
                'sisa' => $sisa,
                'rasio_putus' => $rasioPutus,
            ],
            'rows' => $parsedRows,
        ];
    }

    /**
     * Parse `#tablePerkaraAll` from SIPP `/list_perkara`.
     *
     * @return list<array{
     *     no: string,
     *     nomor_perkara: string,
     *     tanggal_register: string,
     *     klasifikasi: string,
     *     para_pihak: string,
     *     status_perkara: string,
     *     lama_proses: string,
     *     detail_url: ?string
     * }>
     */
    public function parseCasesHtml(string $html, string $origin): array
    {
        $xpath = $this->createXPath($html);
        if ($xpath === null) {
            return [];
        }

        $rows = $xpath->query('//table[@id="tablePerkaraAll"]//tr');
        if ($rows === false) {
            return [];
        }

        $items = [];
        foreach ($rows as $index => $row) {
            if (! $row instanceof DOMElement || $index === 0) {
                continue;
            }

            $cells = $xpath->query('./td', $row);
            if ($cells === false || $cells->length < 7) {
                continue;
            }

            $nomor = $this->cleanText($cells->item(1)?->textContent ?? '');
            if ($nomor === '' || strcasecmp($nomor, 'Nomor Perkara') === 0) {
                continue;
            }

            $detailUrl = null;
            if ($cells->length >= 8) {
                $link = $xpath->query('.//a[@href]', $cells->item(7))?->item(0);
                if ($link instanceof DOMElement) {
                    $href = trim((string) $link->getAttribute('href'));
                    if ($href !== '' && $href !== '#') {
                        $detailUrl = SafeHtml::cleanUrl(str_starts_with($href, 'http') ? $href : "{$origin}/".ltrim($href, '/'));
                    }
                }
            }

            $pihakRaw = $this->cleanText(str_replace(["\r", "\n"], ' ', (string) ($cells->item(4)?->textContent ?? '')));
            $pihakClean = preg_replace('/(?<=\S)(Tergugat:|Termohon:|Penggugat:|Pemohon:)/i', ' · $1', $pihakRaw) ?? $pihakRaw;
            $pihakClean = preg_replace('/(Penggugat:|Tergugat:|Pemohon:|Termohon:)\s*/i', '$1 ', $pihakClean) ?? $pihakClean;

            $items[] = [
                'no' => $this->cleanText($cells->item(0)?->textContent ?? (string) (count($items) + 1)),
                'nomor_perkara' => $nomor,
                'tanggal_register' => $this->cleanText($cells->item(2)?->textContent ?? ''),
                'klasifikasi' => $this->cleanText($cells->item(3)?->textContent ?? ''),
                'para_pihak' => trim($pihakClean),
                'status_perkara' => $this->cleanText($cells->item(5)?->textContent ?? ''),
                'lama_proses' => $this->cleanText($cells->item(6)?->textContent ?? ''),
                'detail_url' => $detailUrl,
            ];
        }

        return $items;
    }

    public function normalizeBaseUrl(?string $baseUrl): ?string
    {
        $clean = SafeHtml::cleanUrl($baseUrl);
        if ($clean === null) {
            return null;
        }

        $parts = parse_url($clean);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true) || str_ends_with($host, '.local')) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        $port = isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)
            ? ':'.(int) $parts['port']
            : '';

        return "{$scheme}://{$host}{$port}";
    }

    private function createXPath(string $html): ?DOMXPath
    {
        if (trim($html) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? new DOMXPath($dom) : null;
    }

    private function cleanText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $decoded)));
    }

    private function toInt(string $text): int
    {
        $digits = preg_replace('/[^0-9]/', '', $text) ?? '';

        return $digits === '' ? 0 : (int) $digits;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function failWithStale(string $cacheKey, string $staleKey): ?array
    {
        Cache::put($cacheKey, ['ok' => false, 'payload' => null], now()->addMinutes(5));
        $stale = Cache::get($staleKey);

        return is_array($stale) ? [...$stale, 'stale' => true] : null;
    }
}
