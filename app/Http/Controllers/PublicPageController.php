<?php

namespace App\Http\Controllers;

use App\Models\CaseStatistic;
use App\Models\CourtSchedule;
use App\Models\Document;
use App\Models\MenuItem;
use App\Models\Official;
use App\Models\Page;
use App\Models\Post;
use App\Models\SatkerSetting;
use App\Services\SimtepaJsonService;
use App\Services\SipetaViewService;
use App\Services\SippWebFeedService;
use App\Support\SafeHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class PublicPageController extends Controller
{
    public const string SECTION_CACHE_VERSION_KEY = 'public_pages.section_cache_ver';

    public static function flushCache(): void
    {
        $nextVersion = ((int) Cache::get(self::SECTION_CACHE_VERSION_KEY, 1)) + 1;
        Cache::forever(self::SECTION_CACHE_VERSION_KEY, $nextVersion);
    }

    public function show(Request $request, string $slug): View|Response
    {
        $cleanSlug = trim($slug, '/');
        $satker = SatkerSetting::current();
        $activeTingkat = $satker?->tingkat ?? 'pertama';

        $user = $request->user();
        $canPreviewDraft = $request->boolean('preview')
            && $user !== null
            && ($user->can('manage-pages') || $user->hasAnyRole(['super_admin', 'admin_konten', 'penilai_internal']));

        $pageQuery = Page::query()->where('slug', $cleanSlug);
        if (! $canPreviewDraft) {
            $pageQuery->where('is_published', true)
                ->whereIn('tingkat_scope', ['all', $activeTingkat]);
        }

        $page = $pageQuery->firstOrFail();
        $isPreviewMode = $canPreviewDraft && ! $page->is_published;

        $resolvedTitle = $satker !== null
            ? $satker->replacePlaceholders($page->title)
            : $page->title;

        $selectedYear = $request->integer('tahun');
        $docSearch = mb_substr(trim((string) $request->query('cari_dok', '')), 0, 100);
        $forceFallback = $request->boolean('fallback');
        $requestedSimtepaTab = (string) $request->query('simtepa_tab', '');
        $rawBlocks = is_array($page->blocks) ? $page->blocks : [];

        $documentsByCollection = [];
        $yearsByCollection = [];
        $postsByCategory = [];
        $needsOfficials = false;
        $needsOrgChart = false;
        $needsSchedules = false;
        $needsStatistics = false;

        $blocks = array_map(function (array $block) use (
            $request,
            $satker,
            $selectedYear,
            $docSearch,
            $forceFallback,
            $requestedSimtepaTab,
            &$documentsByCollection,
            &$yearsByCollection,
            &$postsByCategory,
            &$needsOfficials,
            &$needsOrgChart,
            &$needsSchedules,
            &$needsStatistics
        ): array {
            if ($satker !== null) {
                foreach (['heading', 'content', 'description', 'note'] as $textField) {
                    if (isset($block[$textField]) && is_string($block[$textField])) {
                        $block[$textField] = $satker->replacePlaceholders($block[$textField]);
                    }
                }
            }

            $type = $block['type'] ?? 'richtext';

            if ($type === 'article_list') {
                $cat = (string) ($block['post_category'] ?? 'layanan_hukum');
                if (! array_key_exists($cat, $postsByCategory)) {
                    $postsByCategory[$cat] = Post::query()
                        ->select(['id', 'title', 'slug', 'category', 'excerpt', 'featured_image_path', 'featured_image_alt', 'is_pinned', 'views_count', 'published_at', 'created_at'])
                        ->withCount('approvedComments')
                        ->publishedActive()
                        ->when($cat !== 'semua', fn ($q) => $q->where('category', $cat))
                        ->orderByDesc('is_pinned')
                        ->orderByDesc('published_at')
                        ->orderByDesc('id')
                        ->limit(12)
                        ->get();
                }
            }

            if ($type === 'document_list') {
                $col = (string) ($block['collection_type'] ?? 'lkjip');
                if (! array_key_exists($col, $documentsByCollection)) {
                    $yearsByCollection[$col] = Document::query()
                        ->where('collection_type', $col)
                        ->where('is_published', true)
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year')
                        ->all();

                    $escapedDocSearch = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $docSearch);

                    $documentsByCollection[$col] = Document::query()
                        ->where('collection_type', $col)
                        ->where('is_published', true)
                        ->when($selectedYear > 0, fn ($q) => $q->where('year', $selectedYear))
                        ->when($docSearch !== '', function ($q) use ($escapedDocSearch): void {
                            $like = "%{$escapedDocSearch}%";
                            $q->where(fn ($sub) => $sub->where('title', 'like', $like)->orWhere('status_label', 'like', $like));
                        })
                        ->orderByDesc('year')
                        ->orderByDesc('month')
                        ->orderByDesc('id')
                        ->paginate(20, ['*'], 'hal_'.$col)
                        ->withQueryString();
                }
            }

            if ($type === 'embed_fallback') {
                $fallbackMode = (string) ($block['fallback_mode'] ?? 'officials_table');
                $sourceKey = (string) ($block['source_key'] ?? '');
                $customOverride = isset($block['custom_embed_url']) ? (string) $block['custom_embed_url'] : null;

                $resolvedSource = $satker !== null
                    ? $satker->resolveEmbedSource($sourceKey, $customOverride)
                    : ['embed_url' => SafeHtml::cleanUrl($customOverride), 'tabs' => []];

                $activeTabKey = $requestedSimtepaTab;
                $activeEmbedUrl = $resolvedSource['embed_url'];
                $activeJsonUrl = $resolvedSource['tabs'][0]['json_url']
                    ?? ($satker !== null ? $satker->resolveSimtepaJsonUrl($sourceKey, $customOverride) : null);

                foreach ($resolvedSource['tabs'] as $tabItem) {
                    if ($tabItem['key'] === $activeTabKey) {
                        $activeEmbedUrl = $tabItem['html_url'];
                        $activeJsonUrl = $tabItem['json_url'];
                        break;
                    }
                }

                $embedViewMode = (string) $request->query('embed_mode', 'native');
                $isNativeMode = ! $forceFallback && $embedViewMode !== 'iframe';

                $simtepaNativeProfiles = null;
                $simtepaNativeOrgChart = null;
                $sippNativeSchedules = null;
                $sippNativeStatistics = null;
                $sippNativeCases = null;
                $sippPage = max(1, min(100, $request->integer('sipp_page', 1)));
                $sippQuery = mb_substr(trim((string) $request->query('sipp_q', '')), 0, 100);

                if ($isNativeMode) {
                    if ($sourceKey === 'simtepa_struktur' || ($fallbackMode === 'org_chart' && is_string($activeEmbedUrl) && str_contains($activeEmbedUrl, 'struktur_organisasi'))) {
                        $simtepaNativeOrgChart = app(SimtepaJsonService::class)->fetchOrganizationChart($activeEmbedUrl, $satker);
                    }

                    if ($simtepaNativeOrgChart === null && is_string($activeJsonUrl) && $activeJsonUrl !== '') {
                        $simtepaNativeProfiles = app(SimtepaJsonService::class)->fetchProfiles($activeJsonUrl);
                    }

                    if ($sourceKey === 'sipp_jadwal') {
                        $backendPage = $sippQuery !== '' ? 1 : ((int) floor(($sippPage - 1) / 5) + 1);
                        $rawSchedules = app(SippWebFeedService::class)->fetchSchedules($satker?->sipp_url, $backendPage);
                        $sippNativeSchedules = is_array($rawSchedules)
                            ? $this->paginateSippFeed($rawSchedules, $sippPage, 10, 50, $backendPage, $sippQuery, true)
                            : null;
                    } elseif ($sourceKey === 'sipp_statistik') {
                        $sippYear = $request->filled('sipp_tahun') ? $request->integer('sipp_tahun') : null;
                        $sippMonth = $request->filled('sipp_bulan') ? $request->integer('sipp_bulan') : null;
                        $sippNativeStatistics = app(SippWebFeedService::class)->fetchStatistics($satker?->sipp_url, $sippYear, $sippMonth);
                    } elseif ($sourceKey === 'sipp_perkara') {
                        $backendPage = $sippQuery !== '' ? 1 : ((int) floor(($sippPage - 1) / 5) + 1);
                        $rawCases = app(SippWebFeedService::class)->fetchCases(
                            $satker?->sipp_url,
                            $backendPage,
                            $sippQuery !== '' ? $sippQuery : null
                        );
                        $sippNativeCases = is_array($rawCases)
                            ? $this->paginateSippFeed($rawCases, $sippPage, 10, 50, $backendPage, $sippQuery, false)
                            : null;
                    }
                }

                $block['resolved_embed_url'] = $activeEmbedUrl;
                $block['resolved_json_url'] = $activeJsonUrl;
                $block['resolved_embed_tabs'] = $resolvedSource['tabs'];
                $block['active_simtepa_tab'] = $activeTabKey !== '' ? $activeTabKey : ($resolvedSource['tabs'][0]['key'] ?? '');
                $block['simtepa_native_profiles'] = $simtepaNativeProfiles;
                $block['simtepa_native_org_chart'] = $simtepaNativeOrgChart;
                $block['sipp_native_schedules'] = $sippNativeSchedules;
                $block['sipp_native_statistics'] = $sippNativeStatistics;
                $block['sipp_native_cases'] = $sippNativeCases;
                $block['sipp_page'] = $sippPage;
                $block['sipp_q'] = $sippQuery;
                $block['embed_view_mode'] = $embedViewMode === 'iframe' ? 'iframe' : 'native';
                $isSippEmbed = str_starts_with($sourceKey, 'sipp')
                    || (is_string($activeEmbedUrl) && str_contains(strtolower((string) parse_url($activeEmbedUrl, PHP_URL_HOST)), 'sipp'));
                $block['is_cross_site_sipp'] = $isSippEmbed && $this->isCrossSiteEmbed($request, $activeEmbedUrl);

                if ($forceFallback || empty($activeEmbedUrl)) {
                    match ($fallbackMode) {
                        'org_chart' => $needsOrgChart = true,
                        'court_schedule' => $needsSchedules = true,
                        'case_statistics' => $needsStatistics = true,
                        default => $needsOfficials = true,
                    };
                }
            }

            if ($type === 'external_portal') {
                $urlSource = (string) ($block['url_source'] ?? '');
                $resolved = ($satker !== null && $urlSource !== '' && isset($satker->{$urlSource}) && filled($satker->{$urlSource}))
                    ? (string) $satker->{$urlSource}
                    : (string) ($block['default_url'] ?? '');
                $block['resolved_portal_url'] = SafeHtml::cleanUrl($resolved) ?? '';

                $sipetaService = app(SipetaViewService::class);
                $sipetaDef = $sipetaService->detectFromUrl($block['resolved_portal_url']);
                $block['sipeta_native_view'] = null;
                $block['sipp_native_cases'] = null;

                if ($urlSource === 'sipp_url' && $block['resolved_portal_url'] !== '') {
                    $sippPage = max(1, min(100, $request->integer('sipp_page', 1)));
                    $sippQuery = mb_substr(trim((string) $request->query('sipp_q', '')), 0, 100);
                    $backendPage = $sippQuery !== '' ? 1 : ((int) floor(($sippPage - 1) / 5) + 1);
                    $block['sipp_page'] = $sippPage;
                    $block['sipp_q'] = $sippQuery;
                    $rawCases = app(SippWebFeedService::class)->fetchCases(
                        $block['resolved_portal_url'],
                        $backendPage,
                        $sippQuery !== '' ? $sippQuery : null
                    );
                    $block['sipp_native_cases'] = is_array($rawCases)
                        ? $this->paginateSippFeed($rawCases, $sippPage, 10, 50, $backendPage, $sippQuery, false)
                        : null;
                }

                if ($sipetaDef !== null) {
                    $currentYear = (int) date('Y');
                    $hasExplicitYear = $request->filled('sipeta_tahun');
                    $selectedSipetaYear = $hasExplicitYear
                        ? max(2015, min($currentYear + 1, $request->integer('sipeta_tahun')))
                        : $currentYear;

                    $selectedSipetaMonth = null;
                    if ($sipetaDef['filter'] === 'month') {
                        $reqMonth = trim((string) $request->query('sipeta_bulan', ''));
                        $validMonths = array_values(SipetaViewService::MONTHS);
                        $selectedSipetaMonth = in_array($reqMonth, $validMonths, true)
                            ? $reqMonth
                            : SipetaViewService::MONTHS[(int) date('n')];
                    }

                    $selectedSipetaSemester = null;
                    if ($sipetaDef['filter'] === 'semester') {
                        $reqSem = strtoupper(trim((string) $request->query('sipeta_semester', '')));
                        $selectedSipetaSemester = in_array($reqSem, ['I', 'II'], true)
                            ? $reqSem
                            : ((int) date('n') <= 6 ? 'I' : 'II');
                    }

                    $sipetaReport = $sipetaService->fetchReport(
                        $sipetaDef['base_url'],
                        $sipetaDef['code'],
                        $selectedSipetaYear,
                        $selectedSipetaMonth,
                        $selectedSipetaSemester
                    );

                    if (! $hasExplicitYear && $sipetaDef['filter'] === 'year' && is_array($sipetaReport) && $sipetaReport['items'] === []) {
                        $previousYear = $selectedSipetaYear - 1;
                        $previousReport = $sipetaService->fetchReport(
                            $sipetaDef['base_url'],
                            $sipetaDef['code'],
                            $previousYear
                        );
                        if (is_array($previousReport) && $previousReport['items'] !== []) {
                            $selectedSipetaYear = $previousYear;
                            $sipetaReport = $previousReport;
                        }
                    }

                    if (is_array($sipetaReport)) {
                        $block['sipeta_native_view'] = [
                            'definition' => $sipetaDef,
                            'year' => $selectedSipetaYear,
                            'month' => $selectedSipetaMonth,
                            'semester' => $selectedSipetaSemester,
                            'available_years' => range($currentYear, max(2018, $currentYear - 6)),
                            'report' => $sipetaReport,
                        ];
                    }
                }
            }

            return $block;
        }, $rawBlocks);

        $officials = $needsOfficials
            ? Official::query()->where('is_active', true)->orderBy('sort_order')->get()
            : collect();

        // SK Badilag: struktur organisasi hanya menampilkan pimpinan & pejabat struktural/fungsional (tanpa staf/honorer)
        $orgOfficials = $needsOrgChart
            ? Official::query()
                ->where('is_active', true)
                ->whereIn('kategori', ['pimpinan', 'pejabat', 'hakim'])
                ->with('parent')
                ->orderBy('sort_order')
                ->get()
            : collect();

        $schedules = $needsSchedules
            ? CourtSchedule::query()->orderByDesc('tanggal_sidang')->limit(50)->get()
            : collect();

        $statistics = $needsStatistics
            ? CaseStatistic::query()->orderByDesc('year')->orderByDesc('month')->get()
            : collect();

        $sectionPrefix = str_contains($cleanSlug, '/') ? explode('/', $cleanSlug)[0] : '';
        $sectionLabels = [
            'profil' => 'Profil Pengadilan',
            'layanan-hukum' => 'Layanan Hukum',
            'transparansi' => 'Transparansi',
            'layanan-publik' => 'Layanan Publik',
        ];
        $sectionLabel = $this->resolveMenuSectionLabel($page, $activeTingkat)
            ?? ($sectionLabels[$sectionPrefix] ?? 'Informasi & Layanan');

        $relatedSectionPages = collect();
        if ($sectionPrefix !== '') {
            $sectionCacheVersion = (int) Cache::get(self::SECTION_CACHE_VERSION_KEY, 1);
            $sectionCacheKey = 'public_pages.section.arr.v'.$sectionCacheVersion.'.'.$activeTingkat.'.'.sha1($sectionPrefix);

            $cachedRows = Cache::get($sectionCacheKey);
            if (! is_array($cachedRows)) {
                $cachedRows = Page::query()
                    ->select(['id', 'title', 'slug', 'criteria_code'])
                    ->where('is_published', true)
                    ->where('slug', 'like', $sectionPrefix.'/%')
                    ->whereIn('tingkat_scope', ['all', $activeTingkat])
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (Page $row): array => $row->getAttributes())
                    ->all();

                Cache::put($sectionCacheKey, $cachedRows, 300);
            }

            $relatedSectionPages = collect($cachedRows)->map(function (array $attrs) use ($satker): Page {
                $relPage = (new Page)->newFromBuilder($attrs);
                if ($satker !== null) {
                    $relPage->title = $satker->replacePlaceholders($relPage->title);
                }

                return $relPage;
            });
        }

        $viewData = [
            'page' => $page,
            'resolvedTitle' => $resolvedTitle,
            'sectionLabel' => $sectionLabel,
            'relatedSectionPages' => $relatedSectionPages,
            'satker' => $satker,
            'blocks' => $blocks,
            'documentsByCollection' => $documentsByCollection,
            'yearsByCollection' => $yearsByCollection,
            'postsByCategory' => $postsByCategory,
            'selectedYear' => $selectedYear,
            'docSearch' => $docSearch,
            'forceFallback' => $forceFallback,
            'officials' => $officials,
            'orgOfficials' => $orgOfficials,
            'schedules' => $schedules,
            'statistics' => $statistics,
            'isPreviewMode' => $isPreviewMode,
        ];

        if ($isPreviewMode) {
            return response()
                ->view('public.page', $viewData)
                ->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return view('public.page', $viewData);
    }

    private function resolveMenuSectionLabel(Page $page, string $tingkat): ?string
    {
        $headerMenus = MenuItem::cachedPublicMenus($tingkat)['header'];
        $targetPath = '/halaman/'.trim($page->slug, '/');

        foreach ($headerMenus as $topMenu) {
            if ($this->menuBranchContainsPage($topMenu, $page->id, $targetPath)) {
                return $topMenu->title;
            }
        }

        return null;
    }

    private function menuBranchContainsPage(MenuItem $item, int $pageId, string $targetPath): bool
    {
        if ($item->page_id === $pageId) {
            return true;
        }

        $url = $item->resolvedUrl();
        if ($url !== '#' && ! str_starts_with($url, 'http')) {
            $norm = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
            if ($norm === $targetPath) {
                return true;
            }
        }

        foreach ($item->children as $child) {
            if ($this->menuBranchContainsPage($child, $pageId, $targetPath)) {
                return true;
            }
        }

        return false;
    }

    private function isCrossSiteEmbed(Request $request, ?string $embedUrl): bool
    {
        if ($embedUrl === null || trim($embedUrl) === '') {
            return false;
        }

        $parts = parse_url($embedUrl);
        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $embedScheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $requestScheme = $request->isSecure() ? 'https' : strtolower($request->getScheme());

        if ($embedScheme !== $requestScheme) {
            return true;
        }

        $embedSite = $this->registrableSite((string) $parts['host']);
        $requestSite = $this->registrableSite($request->getHost());

        return $embedSite === '' || $requestSite === '' || $embedSite !== $requestSite;
    }

    private function registrableSite(string $host): string
    {
        $clean = rtrim(strtolower(trim($host, '[]')), '.');
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) !== false) {
            return $clean;
        }

        $labels = explode('.', $clean);
        $count = count($labels);
        if ($count <= 2) {
            return $clean;
        }

        $twoLevelPublicSuffixes = [
            'go.id', 'ac.id', 'or.id', 'co.id', 'sch.id', 'web.id', 'my.id', 'net.id', 'biz.id', 'mil.id', 'desa.id',
        ];
        $lastTwo = $labels[$count - 2].'.'.$labels[$count - 1];

        if (in_array($lastTwo, $twoLevelPublicSuffixes, true)) {
            return $labels[$count - 3].'.'.$lastTwo;
        }

        return $lastTwo;
    }

    /**
     * Slice SIPP feed items into clean 10-per-page UI views across multi-item SIPP pages.
     *
     * @param  array<string, mixed>  $feed
     * @return array<string, mixed>
     */
    private function paginateSippFeed(
        array $feed,
        int $viewPage,
        int $perPage,
        int $backendPageSize,
        int $backendPage,
        string $filterQuery = '',
        bool $applyLocalFilter = false
    ): array {
        $items = is_array($feed['items'] ?? null) ? $feed['items'] : [];
        $rawBatchCount = count($items);

        if ($applyLocalFilter && $filterQuery !== '') {
            $needle = mb_strtolower($filterQuery);
            $items = array_values(array_filter(
                $items,
                static function (array $item) use ($needle): bool {
                    $haystack = mb_strtolower(implode(' ', [
                        (string) ($item['tanggal_sidang'] ?? ''),
                        (string) ($item['nomor_perkara'] ?? ''),
                        (string) ($item['ruang_sidang'] ?? ''),
                        (string) ($item['agenda'] ?? ''),
                    ]));

                    return str_contains($haystack, $needle);
                }
            ));
        }

        $totalInBatch = count($items);
        $pagesPerBatch = max(1, (int) floor($backendPageSize / $perPage));
        $firstUiPageOfBatch = (($backendPage - 1) * $pagesPerBatch) + 1;
        $localPageIndex = $filterQuery !== '' ? max(0, $viewPage - 1) : max(0, $viewPage - $firstUiPageOfBatch);
        $totalPagesInBatch = max(1, (int) ceil($totalInBatch / $perPage));

        if ($localPageIndex >= $totalPagesInBatch && $totalInBatch > 0) {
            $localPageIndex = $totalPagesInBatch - 1;
            $viewPage = ($filterQuery !== '' ? 1 : $firstUiPageOfBatch) + $localPageIndex;
        }

        $offset = $localPageIndex * $perPage;
        $sliced = array_slice($items, $offset, $perPage);
        $globalBaseOffset = ($filterQuery !== '' ? 0 : (($backendPage - 1) * $backendPageSize)) + $offset;
        $from = $sliced !== [] ? $globalBaseOffset + 1 : 0;
        $to = $sliced !== [] ? $globalBaseOffset + count($sliced) : 0;

        $hasMoreInBatch = ($offset + $perPage) < $totalInBatch;
        $hasPotentialNextBatch = $filterQuery === '' && $rawBatchCount >= $backendPageSize && $backendPage < 20;
        $hasNext = $hasMoreInBatch || $hasPotentialNextBatch;
        $hasPrev = $viewPage > 1;

        $startNum = $filterQuery !== '' ? 1 : $firstUiPageOfBatch;
        $endNum = $startNum + $totalPagesInBatch - 1;
        $pageNumbers = range($startNum, $endNum);

        return [
            ...$feed,
            'items' => $sliced,
            'pagination' => [
                'page' => $viewPage,
                'per_page' => $perPage,
                'total_in_batch' => $totalInBatch,
                'has_exact_total' => $backendPage === 1 && ! $hasPotentialNextBatch,
                'from' => $from,
                'to' => $to,
                'has_prev' => $hasPrev,
                'has_next' => $hasNext,
                'page_numbers' => $pageNumbers,
            ],
        ];
    }
}
