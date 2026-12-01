<?php

namespace App\Services;

use App\Support\SafeHtml;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class SipetaViewService
{
    /**
     * Indonesian month names expected by SIPETA `/home/cariData?bulan=...`.
     *
     * @var array<int, string>
     */
    public const array MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Mapping of all 14 SIPETA `/informasi/{id}` views to report parameters and SatkerCMS document collections.
     *
     * @var array<string, array{code: string, label: string, filter: string, collection: string, tag: string}>
     */
    public const array REPORT_DEFINITIONS = [
        '1' => ['code' => 'lhkpn', 'label' => 'LHKPN', 'filter' => 'year', 'collection' => 'lhkpn', 'tag' => 'SIPETA · LHKPN'],
        '2' => ['code' => 'calk', 'label' => 'Laporan CALK', 'filter' => 'year', 'collection' => 'calk', 'tag' => 'SIPETA · CALK'],
        '3' => ['code' => 'dipa', 'label' => 'Laporan DIPA', 'filter' => 'year', 'collection' => 'dipa', 'tag' => 'SIPETA · DIPA'],
        '4' => ['code' => 'neraca', 'label' => 'Laporan Neraca', 'filter' => 'year', 'collection' => 'calk', 'tag' => 'SIPETA · Neraca'],
        '5' => ['code' => 'rkakl', 'label' => 'Laporan RKAK-L', 'filter' => 'year', 'collection' => 'dipa', 'tag' => 'SIPETA · RKAK-L'],
        '6' => ['code' => 'tahunan', 'label' => 'Laporan Tahunan', 'filter' => 'year', 'collection' => 'laporan_tahunan', 'tag' => 'SIPETA · Tahunan'],
        '7' => ['code' => 'realisasi_anggaran', 'label' => 'Laporan Realisasi Anggaran', 'filter' => 'month', 'collection' => 'lra', 'tag' => 'SIPETA · LRA'],
        '8' => ['code' => 'aset_inventaris', 'label' => 'Daftar Aset dan Inventaris', 'filter' => 'year', 'collection' => 'aset_bmn', 'tag' => 'SIPETA · BMN'],
        '9' => ['code' => 'informasi_publik', 'label' => 'Laporan Pelayanan Informasi Publik', 'filter' => 'year', 'collection' => 'akses_informasi', 'tag' => 'SIPETA · PPID'],
        '10' => ['code' => 'lhkasn', 'label' => 'LHKASN', 'filter' => 'year', 'collection' => 'lhkpn', 'tag' => 'SIPETA · LHKASN'],
        '11' => ['code' => 'realisasi_pnbp', 'label' => 'Realisasi PNBP', 'filter' => 'semester', 'collection' => 'lra', 'tag' => 'SIPETA · PNBP'],
        '12' => ['code' => 'biaya_perkara', 'label' => 'Laporan Biaya Perkara', 'filter' => 'year', 'collection' => 'biaya_perkara', 'tag' => 'SIPETA · Biaya Perkara'],
        '13' => ['code' => 'keuangan', 'label' => 'Laporan Keuangan', 'filter' => 'year', 'collection' => 'lra', 'tag' => 'SIPETA · Keuangan'],
        '14' => ['code' => 'lkjip', 'label' => 'LKjIP', 'filter' => 'year', 'collection' => 'lkjip', 'tag' => 'SIPETA · LKjIP'],
    ];

    /**
     * Detect whether an external portal URL points to a SIPETA `/informasi/{1..14}` page.
     *
     * @return array{
     *     base_url: string,
     *     info_id: string,
     *     code: string,
     *     label: string,
     *     filter: string,
     *     collection: string,
     *     tag: string
     * }|null
     */
    public function detectFromUrl(?string $url): ?array
    {
        $clean = SafeHtml::cleanUrl($url);
        if ($clean === null) {
            return null;
        }

        $parts = parse_url($clean);
        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $baseUrl = $this->normalizeBaseUrl($clean);

        if ($baseUrl === null || ! str_contains($host, 'sipeta')) {
            return null;
        }

        if (preg_match('#^/informasi/(\d{1,2})/?$#', $path, $matches) !== 1) {
            return null;
        }

        $infoId = $matches[1];
        $def = self::REPORT_DEFINITIONS[$infoId] ?? null;
        if ($def === null) {
            return null;
        }

        return [
            'base_url' => $baseUrl,
            'info_id' => $infoId,
            ...$def,
        ];
    }

    /**
     * Build the exact `/home/cariData` query URL for a SIPETA report definition.
     */
    public function buildCariDataUrl(
        string $baseUrl,
        string $code,
        int $year,
        ?string $month = null,
        ?string $semester = null
    ): string {
        $params = ['laporan' => $code];
        if ($month !== null && $month !== '') {
            $params['bulan'] = $month;
        }
        if ($semester !== null && $semester !== '') {
            $params['semester'] = $semester;
        }
        $params['tahun'] = (string) $year;

        return rtrim($baseUrl, '/').'/home/cariData?'.http_build_query($params);
    }

    /**
     * Fetch and parse a SIPETA `/home/cariData` HTML fragment with caching and stale fallback.
     *
     * @return array{
     *     heading: string,
     *     source_url: string,
     *     fetched_at: string,
     *     stale: bool,
     *     empty_message: ?string,
     *     items: list<array{title: string, subtitle: string, url: string}>
     * }|null
     */
    public function fetchReport(
        string $baseUrl,
        string $code,
        int $year,
        ?string $month = null,
        ?string $semester = null
    ): ?array {
        $origin = $this->normalizeBaseUrl($baseUrl);
        if ($origin === null) {
            return null;
        }

        if (app()->runningUnitTests() && ! config('satker.sipeta_fetch_in_tests', false)) {
            return null;
        }

        $targetUrl = $this->buildCariDataUrl($origin, $code, $year, $month, $semester);
        $cacheKey = 'sipeta.view.v1.'.sha1($targetUrl);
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
            $response = Http::connectTimeout(3)
                ->timeout(7)
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.2'])
                ->get($targetUrl);

            if (! $response->successful()) {
                return $this->failWithStale($cacheKey, $staleKey);
            }

            $parsed = $this->parseCariDataHtml($response->body(), $origin);
            $payload = [
                'heading' => $parsed['heading'],
                'source_url' => $targetUrl,
                'fetched_at' => now()->toIso8601String(),
                'stale' => false,
                'empty_message' => $parsed['empty_message'],
                'items' => $parsed['items'],
            ];

            Cache::put($cacheKey, ['ok' => true, 'payload' => $payload], now()->addMinutes(30));
            Cache::put($staleKey, $payload, now()->addHours(24));

            return $payload;
        } catch (Throwable) {
            return $this->failWithStale($cacheKey, $staleKey);
        }
    }

    /**
     * Parse the HTML fragment returned by SIPETA `/home/cariData`.
     *
     * @return array{
     *     heading: string,
     *     empty_message: ?string,
     *     items: list<array{title: string, subtitle: string, url: string}>
     * }
     */
    public function parseCariDataHtml(string $html, string $origin = ''): array
    {
        $result = [
            'heading' => '',
            'empty_message' => null,
            'items' => [],
        ];

        if (trim($html) === '') {
            return $result;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return $result;
        }

        $xpath = new DOMXPath($dom);

        $h4 = $xpath->query('//h4|//h3')?->item(0);
        if ($h4 instanceof DOMElement) {
            $result['heading'] = $this->cleanText($h4->textContent);
        }

        $callout = $xpath->query('//*[contains(@class, "callout-danger")]//p')?->item(0);
        if ($callout instanceof DOMElement) {
            $result['empty_message'] = $this->cleanText($callout->textContent);

            return $result;
        }

        $rows = $xpath->query('//table//tbody//tr');
        if ($rows === false || $rows->length === 0) {
            $rows = $xpath->query('//table//tr');
        }

        if ($rows === false) {
            return $result;
        }

        foreach ($rows as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }
            $cells = $xpath->query('./td', $row);
            if ($cells === false || $cells->length < 2) {
                continue;
            }

            $link = $xpath->query('.//a[@href]', $row)?->item(0);
            if (! $link instanceof DOMElement) {
                continue;
            }

            $rawHref = trim((string) $link->getAttribute('href'));
            if ($rawHref === '' || $rawHref === '#') {
                continue;
            }

            $resolvedHref = str_starts_with($rawHref, 'http')
                ? $rawHref
                : ($origin !== '' ? rtrim($origin, '/').'/'.ltrim($rawHref, '/') : '');
            $cleanUrl = SafeHtml::cleanUrl($resolvedHref);
            if ($cleanUrl === null) {
                continue;
            }

            $textParts = [];
            for ($i = 0; $i < $cells->length; $i++) {
                $cell = $cells->item($i);
                if (! $cell instanceof DOMElement) {
                    continue;
                }
                if ($xpath->query('.//a[@href]', $cell)?->length > 0) {
                    continue;
                }
                $txt = $this->cleanText($cell->textContent);
                if ($txt === '' || ($i === 0 && ctype_digit(rtrim($txt, '.')))) {
                    continue;
                }
                $textParts[] = $txt;
            }

            $title = $textParts[0] ?? ($result['heading'] !== '' ? $result['heading'] : 'Dokumen SIPETA');
            $subtitle = count($textParts) > 1 ? implode(' · ', array_slice($textParts, 1)) : '';

            $result['items'][] = [
                'title' => $title,
                'subtitle' => $subtitle,
                'url' => $cleanUrl,
            ];
        }

        return $result;
    }

    public function normalizeBaseUrl(?string $url): ?string
    {
        $clean = SafeHtml::cleanUrl($url);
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

    private function cleanText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $decoded)));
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
