<?php

namespace App\Services;

use App\Support\SafeHtml;
use Illuminate\Support\Facades\Http;
use Throwable;

class CctvEmbedProbeService
{
    /**
     * Hosts known to disallow third-party iframe framing via X-Frame-Options.
     *
     * @var array<int, string>
     */
    private const array KNOWN_NON_EMBEDDABLE_HOSTS = [
        'cctv.badilag.net',
    ];

    /**
     * Determine whether a remote CCTV URL permits third-party iframe embedding.
     *
     * Respects X-Frame-Options and Content-Security-Policy frame-ancestors headers strictly.
     */
    public function isEmbeddable(?string $url): bool
    {
        $clean = SafeHtml::cleanUrl($url);
        if ($clean === null) {
            return false;
        }

        $parts = parse_url($clean);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($scheme !== 'https' || $host === '' || $this->isPrivateOrLocalHost($host)) {
            return false;
        }

        if (in_array($host, self::KNOWN_NON_EMBEDDABLE_HOSTS, true)) {
            return false;
        }

        if ($this->normalizeYouTubeEmbedUrl($clean) !== null) {
            return true;
        }

        if (app()->runningUnitTests() && ! config('satker.cctv_probe_in_tests', false)) {
            return false;
        }

        try {
            $response = Http::connectTimeout(2)
                ->timeout(3)
                ->withoutRedirecting()
                ->withHeaders(['User-Agent' => 'SatkerCMS/1.2'])
                ->head($clean);

            $xfo = strtolower(implode(',', (array) $response->header('X-Frame-Options')));
            if (str_contains($xfo, 'deny') || str_contains($xfo, 'sameorigin')) {
                return false;
            }

            $csp = strtolower(implode(';', (array) $response->header('Content-Security-Policy')));
            if (preg_match('/frame-ancestors\s+([^;]+)/i', $csp, $matches) === 1) {
                $ancestors = trim($matches[1]);
                if (str_contains($ancestors, "'none'") || ($ancestors === "'self'")) {
                    return false;
                }
                if (! str_contains($ancestors, '*') && ! str_contains($ancestors, 'https:')) {
                    return false;
                }
            }

            return $response->status() >= 200 && $response->status() < 400;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Convert a standard YouTube watch/live/short URL to its privacy-enhanced embed URL when applicable.
     */
    public function normalizeEmbedUrl(?string $url): ?string
    {
        $clean = SafeHtml::cleanUrl($url);
        if ($clean === null) {
            return null;
        }

        $yt = $this->normalizeYouTubeEmbedUrl($clean);
        if ($yt !== null) {
            return $yt;
        }

        return $clean;
    }

    private function normalizeYouTubeEmbedUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com'], true)) {
            if (preg_match('#^/(?:embed|live)/([A-Za-z0-9_-]{11})#', $path, $m) === 1) {
                return "https://www.youtube-nocookie.com/embed/{$m[1]}?autoplay=1&mute=1&rel=0";
            }

            parse_str((string) ($parts['query'] ?? ''), $query);
            $vid = (string) ($query['v'] ?? '');
            if (preg_match('/^[A-Za-z0-9_-]{11}$/', $vid) === 1) {
                return "https://www.youtube-nocookie.com/embed/{$vid}?autoplay=1&mute=1&rel=0";
            }
        }

        if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{11})#', $path, $m) === 1) {
            return "https://www.youtube-nocookie.com/embed/{$m[1]}?autoplay=1&mute=1&rel=0";
        }

        return null;
    }

    private function isPrivateOrLocalHost(string $host): bool
    {
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true) || str_ends_with($host, '.local')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return false;
    }
}
