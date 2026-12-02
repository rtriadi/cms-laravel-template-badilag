<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageVisit;
use App\Models\Post;
use App\Models\SatkerSetting;
use App\Support\CmsVersion;
use App\Support\Tanggal;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class PublicComplianceController extends Controller
{
    public static function flushCache(): void
    {
        Cache::forget('public_sitemap_xml.pertama');
        Cache::forget('public_sitemap_xml.banding');
        Cache::forget('public_sitemap_html.pertama');
        Cache::forget('public_sitemap_html.banding');
        Cache::forget('public_llms_txt.pertama');
        Cache::forget('public_llms_txt.banding');
        Cache::forget('public_visitor_stats');
        Cache::forget('public_visitor_stats_v2');
    }

    public function accessibility(): View
    {
        return view('public.accessibility', [
            'satker' => SatkerSetting::current(),
        ]);
    }

    public function systemStatus(Request $request): View
    {
        return view('public.system-status', [
            'satker' => SatkerSetting::current(),
            'cmsVersion' => CmsVersion::current(),
            'laravelVersion' => app()->version(),
            'phpVersion' => PHP_VERSION,
            'isPhpNonEol' => version_compare(PHP_VERSION, '8.4.0', '>='),
            'isHttps' => $request->isSecure(),
        ]);
    }

    public function visitorStats(): View
    {
        $satker = SatkerSetting::current();
        $stats = Cache::get('public_visitor_stats_v2');

        if (! is_array($stats) || ! isset($stats['totalVisits'], $stats['last30Days'], $stats['dailyStats'], $stats['topPaths'])) {
            $today = now()->toDateString();
            $totalVisits = (int) PageVisit::query()->sum('visits_count');
            $todayVisits = (int) PageVisit::query()
                ->where('visit_date', $today)
                ->sum('visits_count');
            $last7Days = (int) PageVisit::query()
                ->where('visit_date', '>=', now()->subDays(6)->toDateString())
                ->sum('visits_count');
            $last30Days = (int) PageVisit::query()
                ->where('visit_date', '>=', now()->subDays(29)->toDateString())
                ->sum('visits_count');

            $earliestRaw = PageVisit::query()->min('visit_date');
            $earliestDate = $earliestRaw ? Carbon::parse((string) $earliestRaw) : null;
            $hasLegacyArchive = $earliestDate !== null && $earliestDate->year < now()->year;

            $dailyStats = PageVisit::query()
                ->selectRaw('visit_date, SUM(visits_count) as total')
                ->groupBy('visit_date')
                ->orderByDesc('visit_date')
                ->limit(14)
                ->get()
                ->map(function (PageVisit $row): array {
                    $dateObj = $row->visit_date instanceof CarbonInterface
                        ? $row->visit_date
                        : Carbon::parse((string) $row->visit_date);

                    return [
                        'visit_date' => $dateObj->format('Y-m-d'),
                        'label_full' => Tanggal::format($dateObj, 'l, d M Y'),
                        'label_short' => Tanggal::format($dateObj, 'd M'),
                        'total' => (int) $row->getAttribute('total'),
                    ];
                })
                ->all();

            $rawTopRows = PageVisit::query()
                ->selectRaw('path, SUM(visits_count) as total')
                ->groupBy('path')
                ->orderByDesc('total')
                ->limit(12)
                ->get();

            $pageSlugs = [];
            $postSlugs = [];
            foreach ($rawTopRows as $row) {
                $p = (string) $row->path;
                if (str_starts_with($p, '/halaman/')) {
                    $pageSlugs[] = trim(substr($p, strlen('/halaman/')), '/');
                } elseif (str_starts_with($p, '/publikasi/')) {
                    $postSlugs[] = trim(substr($p, strlen('/publikasi/')), '/');
                }
            }

            $pageTitles = $pageSlugs !== []
                ? Page::query()->whereIn('slug', array_unique($pageSlugs))->pluck('title', 'slug')->all()
                : [];
            $postTitles = $postSlugs !== []
                ? Post::query()->whereIn('slug', array_unique($postSlugs))->pluck('title', 'slug')->all()
                : [];

            $staticMap = [
                '/' => ['Beranda Portal', 'Halaman Utama'],
                '/publikasi' => ['Daftar Berita & Publikasi Resmi', 'Publikasi'],
                '/statistik-pengunjung' => ['Statistik Pengunjung Portal', 'Transparansi'],
                '/status-sistem' => ['Informasi Status Sistem', 'Transparansi'],
                '/peta-situs' => ['Peta Situs Portal', 'Navigasi'],
                '/aksesibilitas' => ['Panduan Aksesibilitas', 'Aksesibilitas'],
                '/cari' => ['Pencarian Informasi Portal', 'Pencarian'],
            ];

            $topPaths = $rawTopRows
                ->map(function (PageVisit $row) use ($pageTitles, $postTitles, $staticMap, $satker, $hasLegacyArchive): array {
                    $path = (string) $row->path;
                    $total = (int) $row->getAttribute('total');
                    $title = $path;
                    $category = 'Halaman Portal';
                    $note = null;

                    if (isset($staticMap[$path])) {
                        [$title, $category] = $staticMap[$path];
                        if ($path === '/' && $hasLegacyArchive) {
                            $note = 'Termasuk akumulasi arsip kunjungan website lama';
                        }
                    } elseif (str_starts_with($path, '/halaman/')) {
                        $slug = trim(substr($path, strlen('/halaman/')), '/');
                        $rawTitle = $pageTitles[$slug] ?? str($slug)->afterLast('/')->replace('-', ' ')->title()->toString();
                        $title = $satker !== null ? $satker->replacePlaceholders($rawTitle) : $rawTitle;
                        $category = 'Halaman Layanan';
                    } elseif (str_starts_with($path, '/publikasi/')) {
                        $slug = trim(substr($path, strlen('/publikasi/')), '/');
                        $title = $postTitles[$slug] ?? str($slug)->replace('-', ' ')->title()->toString();
                        $category = 'Berita & Publikasi';
                    }

                    return [
                        'path' => $path,
                        'title' => $title,
                        'category' => $category,
                        'note' => $note,
                        'total' => $total,
                    ];
                })
                ->all();

            $avgDaily14 = count($dailyStats) > 0
                ? (int) round(array_sum(array_column($dailyStats, 'total')) / count($dailyStats))
                : 0;

            $stats = [
                'totalVisits' => $totalVisits,
                'todayVisits' => $todayVisits,
                'last7Days' => $last7Days,
                'last30Days' => $last30Days,
                'avgDaily14' => $avgDaily14,
                'earliestLabel' => $earliestDate ? Tanggal::format($earliestDate, 'F Y') : null,
                'hasLegacyArchive' => $hasLegacyArchive,
                'dailyStats' => $dailyStats,
                'topPaths' => $topPaths,
            ];

            Cache::put('public_visitor_stats_v2', $stats, 120);
        }

        return view('public.visitor-stats', [
            'satker' => $satker,
            'totalVisits' => (int) $stats['totalVisits'],
            'todayVisits' => (int) ($stats['todayVisits'] ?? 0),
            'last7Days' => (int) ($stats['last7Days'] ?? 0),
            'last30Days' => (int) $stats['last30Days'],
            'avgDaily14' => (int) ($stats['avgDaily14'] ?? 0),
            'earliestLabel' => $stats['earliestLabel'] ?? null,
            'hasLegacyArchive' => (bool) ($stats['hasLegacyArchive'] ?? false),
            'dailyStats' => collect($stats['dailyStats'])->map(fn (array $row): object => (object) $row),
            'topPaths' => collect($stats['topPaths'])->map(fn (array $row): object => (object) $row),
        ]);
    }

    public function sitemapHtml(): View
    {
        $satker = SatkerSetting::current();
        $activeTingkat = $satker?->tingkat ?? 'pertama';
        $cacheKey = 'public_sitemap_html.'.$activeTingkat;
        $cached = Cache::get($cacheKey);

        if (! is_array($cached) || ! isset($cached['pages'], $cached['posts'])) {
            $cached = [
                'pages' => Page::query()
                    ->select(['id', 'title', 'slug', 'criteria_code'])
                    ->where('is_published', true)
                    ->whereIn('tingkat_scope', ['all', $activeTingkat])
                    ->orderBy('slug')
                    ->get()
                    ->map(fn (Page $page): array => $page->getAttributes())
                    ->all(),
                'posts' => Post::query()
                    ->select(['id', 'title', 'slug', 'published_at'])
                    ->publishedActive()
                    ->orderByDesc('published_at')
                    ->limit(40)
                    ->get()
                    ->map(fn (Post $post): array => $post->getAttributes())
                    ->all(),
            ];

            Cache::put($cacheKey, $cached, 600);
        }

        $pages = (new Collection(array_map(
            fn (array $attrs): Page => (new Page)->newFromBuilder($attrs),
            $cached['pages']
        )))->map(function (Page $page) use ($satker): Page {
            if ($satker !== null) {
                $page->title = $satker->replacePlaceholders($page->title);
            }

            return $page;
        });

        $posts = new Collection(array_map(
            fn (array $attrs): Post => (new Post)->newFromBuilder($attrs),
            $cached['posts']
        ));

        return view('public.sitemap', [
            'satker' => $satker,
            'pages' => $pages,
            'posts' => $posts,
        ]);
    }

    public function sitemapXml(Request $request): Response
    {
        $satker = SatkerSetting::current();
        $activeTingkat = $satker?->tingkat ?? 'pertama';
        $cacheKey = 'public_sitemap_xml.'.$activeTingkat;
        $expectedHost = (string) parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST);
        $isCanonicalHost = $expectedHost === '' || strcasecmp($request->getHost(), $expectedHost) === 0;
        $xml = $isCanonicalHost ? Cache::get($cacheKey) : null;

        if (! is_string($xml) || $xml === '') {
            $pages = Page::query()
                ->where('is_published', true)
                ->whereIn('tingkat_scope', ['all', $activeTingkat])
                ->orderBy('slug')
                ->get(['slug', 'updated_at']);

            $posts = Post::query()
                ->publishedActive()
                ->orderByDesc('updated_at')
                ->limit(49000)
                ->get(['slug', 'updated_at']);

            $satkerLastMod = $satker?->updated_at;
            $latestPageMod = $pages->max('updated_at');
            $latestPostMod = $posts->max('updated_at');

            $timestamps = array_values(array_filter(
                [$satkerLastMod, $latestPageMod, $latestPostMod],
                static fn (mixed $ts): bool => $ts !== null
            ));
            $siteLastMod = $timestamps !== []
                ? Carbon::parse(max($timestamps))->toAtomString()
                : Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC')->toAtomString();
            $postsLastMod = $latestPostMod !== null
                ? Carbon::parse($latestPostMod)->toAtomString()
                : $siteLastMod;
            $staticLastMod = $satkerLastMod !== null
                ? $satkerLastMod->toAtomString()
                : $siteLastMod;

            $urls = [
                ['loc' => route('home'), 'lastmod' => $siteLastMod],
                ['loc' => route('public.posts'), 'lastmod' => $postsLastMod],
                ['loc' => route('public.accessibility'), 'lastmod' => $staticLastMod],
                ['loc' => route('public.system-status'), 'lastmod' => $staticLastMod],
                ['loc' => route('public.visitor-stats'), 'lastmod' => $staticLastMod],
                ['loc' => route('public.sitemap'), 'lastmod' => $siteLastMod],
            ];

            foreach ($pages as $page) {
                $urls[] = [
                    'loc' => route('public.page', ['slug' => $page->slug]),
                    'lastmod' => $page->updated_at?->toAtomString() ?? $siteLastMod,
                ];
            }

            foreach ($posts as $post) {
                $urls[] = [
                    'loc' => route('public.posts.show', ['slug' => $post->slug]),
                    'lastmod' => $post->updated_at?->toAtomString() ?? $postsLastMod,
                ];
            }

            $xml = view('public.sitemap-xml', ['urls' => $urls])->render();
            if ($isCanonicalHost) {
                Cache::put($cacheKey, $xml, 900);
            }
        }

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
            'Vary' => 'Host',
        ]);
    }

    public function robotsTxt(): Response
    {
        $adminPath = trim((string) config('satker.admin_path', 'panel-admin'), '/');
        $sitemapUrl = route('public.sitemap.xml');

        $lines = [
            'User-agent: *',
        ];

        // Only list the default admin path; avoid broadcasting a customized stealth ADMIN_PATH.
        if ($adminPath === 'panel-admin') {
            $lines[] = 'Disallow: /panel-admin';
        }

        $lines = [
            ...$lines,
            'Disallow: /login',
            'Disallow: /two-factor-challenge',
            'Disallow: /setup',
            'Disallow: /cari',
            'Disallow: /captcha-image',
            'Disallow: /captcha-text',
            'Disallow: /livewire/',
            'Disallow: /_system',
            '',
            "Sitemap: {$sitemapUrl}",
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'Vary' => 'Host',
        ]);
    }

    public function llmsTxt(Request $request): Response
    {
        $satker = SatkerSetting::current();
        $activeTingkat = $satker?->tingkat ?? 'pertama';
        $cacheKey = 'public_llms_txt.'.$activeTingkat;
        $expectedHost = (string) parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST);
        $isCanonicalHost = $expectedHost === '' || strcasecmp($request->getHost(), $expectedHost) === 0;
        $markdown = $isCanonicalHost ? Cache::get($cacheKey) : null;

        if (! is_string($markdown) || $markdown === '') {
            $satkerName = $satker?->nama_satker ?: 'Satuan Kerja Peradilan Agama';
            $tingkatLabel = (string) config("satker.tingkat.{$activeTingkat}", 'Tingkat Pertama');
            $address = $satker?->formattedAddress() ?: '';

            $pages = Page::query()
                ->select(['title', 'slug', 'summary'])
                ->where('is_published', true)
                ->whereIn('tingkat_scope', ['all', $activeTingkat])
                ->orderBy('slug')
                ->limit(40)
                ->get();

            $lines = [
                "# {$satkerName}",
                '',
                "> Portal informasi dan layanan publik resmi {$satkerName} ({$tingkatLabel}, Direktorat Jenderal Badan Peradilan Agama Mahkamah Agung Republik Indonesia).",
            ];

            if ($address !== '') {
                $lines[] = "> Alamat: {$address}.";
            }

            $lines = [
                ...$lines,
                '',
                '## Tautan Utama Portal',
                '',
                '- [Beranda Portal]('.route('home').'): Ringkasan layanan perkara, jadwal sidang, pengumuman, dan transparansi kinerja.',
                '- [Berita & Publikasi Resmi]('.route('public.posts').'): Berita pelayanan peradilan, pengumuman resmi, dan artikel bantuan hukum.',
                '- [Peta Situs Portal]('.route('public.sitemap').'): Direktori lengkap halaman layanan dan publikasi.',
                '- [Panduan Aksesibilitas]('.route('public.accessibility').'): Informasi standar WCAG 2.2 AA dan fitur bantu disabilitas.',
                '- [Statistik Pengunjung]('.route('public.visitor-stats').'): Transparansi ringkasan kunjungan portal tanpa pelacakan pribadi.',
                '- [Status Sistem]('.route('public.system-status').'): Dokumentasi versi perangkat lunak dan keamanan portal.',
                '- [Peta Situs XML]('.route('public.sitemap.xml').'): Indeks URL terstruktur untuk perayap dan agen otomatis.',
            ];

            if ($pages->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Halaman Layanan & Transparansi';
                $lines[] = '';

                foreach ($pages as $page) {
                    $title = $satker !== null ? $satker->replacePlaceholders($page->title) : $page->title;
                    $url = route('public.page', ['slug' => $page->slug]);
                    $summary = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($page->summary ?? ''))));
                    $lines[] = $summary !== ''
                        ? "- [{$title}]({$url}): {$summary}"
                        : "- [{$title}]({$url})";
                }
            }

            $lines[] = '';
            $markdown = implode("\n", $lines);

            if ($isCanonicalHost) {
                Cache::put($cacheKey, $markdown, 3600);
            }
        }

        return response($markdown, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'Vary' => 'Host',
        ]);
    }
}
