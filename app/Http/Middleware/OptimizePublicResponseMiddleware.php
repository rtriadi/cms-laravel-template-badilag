<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OptimizePublicResponseMiddleware
{
    /**
     * Compressible text MIME prefixes eligible for gzip fallback when the web server does not compress PHP responses.
     *
     * @var array<int, string>
     */
    private const array COMPRESSIBLE_CONTENT_TYPES = [
        'text/html',
        'text/plain',
        'text/markdown',
        'text/xml',
        'application/xml',
        'application/json',
    ];

    /**
     * Trim redundant Blade HTML indentation and apply gzip compression when supported by the client.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            ! $request->isMethod('GET')
            || $response->getStatusCode() !== 200
            || $response instanceof BinaryFileResponse
            || $response instanceof StreamedResponse
            || $this->shouldSkip($request)
        ) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (! $this->isCompressibleType($contentType)) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || $content === '') {
            return $response;
        }

        if (str_contains($contentType, 'text/html') && ! $response->headers->has('Content-Encoding')) {
            $trimmed = $this->trimHtmlIndentation($content);
            if ($trimmed !== $content) {
                $content = $trimmed;
                $response->setContent($content);
            }
        }

        if (
            strlen($content) >= 1024
            && ! $response->headers->has('Content-Encoding')
            && function_exists('gzencode')
            && ! $this->isZlibOutputCompressionEnabled()
            && $this->clientAcceptsGzip($request)
        ) {
            $compressed = @gzencode($content, 6);
            if (is_string($compressed) && strlen($compressed) < strlen($content)) {
                $response->setContent($compressed);
                $response->headers->set('Content-Encoding', 'gzip');
                $response->headers->set('Content-Length', (string) strlen($compressed));
                $this->appendVaryAcceptEncoding($response);
            }
        }

        return $response;
    }

    /**
     * Safely collapse redundant Blade line indentation and blank lines outside preformatted/script/style blocks.
     */
    private function trimHtmlIndentation(string $html): string
    {
        $parts = preg_split(
            '/(<(?:pre|textarea|script|style)\b[^>]*>[\s\S]*?<\/(?:pre|textarea|script|style)>)/i',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
        );

        if (! is_array($parts)) {
            return $html;
        }

        $out = '';
        foreach ($parts as $segment) {
            if (preg_match('/^<(?:pre|textarea|script|style)\b/i', $segment) === 1) {
                $out .= $segment;

                continue;
            }

            $cleaned = preg_replace('/^[ \t]+|[ \t]+$/m', '', $segment) ?? $segment;
            $cleaned = preg_replace('/\R{2,}/', "\n", $cleaned) ?? $cleaned;
            $out .= $cleaned;
        }

        return $out;
    }

    private function shouldSkip(Request $request): bool
    {
        $adminPath = trim((string) config('satker.admin_path', 'panel-admin'), '/');

        return $request->is(
            $adminPath,
            $adminPath.'/*',
            'setup',
            'setup/*',
            'livewire/*',
            'livewire-*/*',
            'flux/*',
            'login',
            'logout',
            'two-factor-challenge',
            'user/*',
            'captcha-image',
            'captcha-text',
            '_system',
            '_system/*',
            '_boost/*',
        );
    }

    private function isCompressibleType(string $contentType): bool
    {
        foreach (self::COMPRESSIBLE_CONTENT_TYPES as $prefix) {
            if (str_contains($contentType, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function clientAcceptsGzip(Request $request): bool
    {
        $acceptEncoding = strtolower((string) $request->headers->get('Accept-Encoding', ''));

        return str_contains($acceptEncoding, 'gzip');
    }

    private function isZlibOutputCompressionEnabled(): bool
    {
        $raw = strtolower(trim((string) ini_get('zlib.output_compression')));

        return $raw !== '' && $raw !== '0' && $raw !== 'off';
    }

    private function appendVaryAcceptEncoding(Response $response): void
    {
        $existing = (string) $response->headers->get('Vary', '');
        if ($existing === '') {
            $response->headers->set('Vary', 'Accept-Encoding');

            return;
        }

        $tokens = array_values(array_filter(array_map('trim', explode(',', $existing))));
        foreach ($tokens as $token) {
            if (strcasecmp($token, 'Accept-Encoding') === 0) {
                return;
            }
        }

        $tokens[] = 'Accept-Encoding';
        $response->headers->set('Vary', implode(', ', $tokens));
    }
}
