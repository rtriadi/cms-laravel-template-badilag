@php
    $firstSlide = $sliders->first();
    $firstSlideImage = $firstSlide && ! empty($firstSlide->image_path) ? $firstSlide->image_path : null;
    $homeOgImage = $firstSlideImage ? asset('storage/' . $firstSlideImage) : null;
    $heroStageSizes = '(max-width: 1024px) calc(100vw - 64px), 620px';
    $firstSlideImgAttrs = $firstSlideImage
        ? \App\Services\ImageOptimizerService::responsiveAttributes($firstSlideImage, [480, 800, 1280], $heroStageSizes, null, 1280)
        : null;
    $homeDescription = $satker
        ? "Portal Resmi {$satker->nama_satker}. Layanan perkara SIPP, jadwal sidang harian, e-Court, Prodeo & Posbakum, serta transparansi peradilan."
        : null;
    $transparentPixel = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';

    $sh = config('satker.service_hours', []);
    $fmtH = static fn (string $v): string => str_replace(':', '.', $v);
    $shTz = (string) ($sh['timezone_label'] ?? 'WITA');

    $defaultDockChannels = [
        [
            'tag' => 'SIPP',
            'title' => 'Penelusuran Perkara',
            'subtitle' => 'Status & nomor perkara',
            'url' => route('public.page', ['slug' => 'layanan-hukum/sipp']),
        ],
        [
            'tag' => 'SIDANG',
            'title' => 'Jadwal Persidangan',
            'subtitle' => 'Agenda ruang sidang harian',
            'url' => route('public.page', ['slug' => 'layanan-hukum/jadwal-sidang']),
        ],
        [
            'tag' => 'E-COURT',
            'title' => 'Daftar Perkara Online',
            'subtitle' => 'e-Filing & e-Litigation MARI',
            'url' => route('public.page', ['slug' => 'layanan-hukum/ecourt']),
        ],
        [
            'tag' => 'GRATIS',
            'title' => 'Prodeo & Posbakum',
            'subtitle' => 'Bantuan hukum bagi warga',
            'url' => route('public.page', ['slug' => 'layanan-hukum/hak-pencari-keadilan']),
        ],
    ];

    $dockChannels = ($hasCustomShortcuts ?? false)
        ? collect($shortcuts)->take(4)->map(fn (array $item): array => [
            'tag' => strtoupper((string) ($item['tag'] ?? 'LAYANAN')),
            'title' => (string) $item['label'],
            'subtitle' => 'Akses cepat layanan resmi',
            'url' => (string) $item['url'],
        ])->all()
        : $defaultDockChannels;

    $extraShortcuts = ($hasCustomShortcuts ?? false) ? array_slice($shortcuts, 4) : [];

    $safeSkmHomeUrl = \App\Support\SafeHtml::cleanUrl($satker?->skm_url);
    $safeVideoProfilUrl = \App\Support\SafeHtml::cleanUrl($satker?->video_profil_url);
    $safeVideoPtspUrl = \App\Support\SafeHtml::cleanUrl($satker?->video_ptsp_url);
    $safeVideoKebijakanUrl = \App\Support\SafeHtml::cleanUrl($satker?->video_kebijakan_ma_url);

    $leadNews = $latestNews->first();
    $secondaryNews = $latestNews->slice(1);

    $configuredRelatedLinks = $satker?->resolvedRelatedLinks() ?? [];
    if ($configuredRelatedLinks !== []) {
        $relatedLinks = $configuredRelatedLinks;
    } else {
        $relatedLinks = [
            [
                'code' => 'MARI',
                'title' => 'Mahkamah Agung Republik Indonesia',
                'subtitle' => 'Portal Resmi Mahkamah Agung RI',
                'url' => 'https://www.mahkamahagung.go.id',
                'logo_path' => null,
            ],
            [
                'code' => 'BADILAG',
                'title' => 'Direktorat Jenderal Badilag MARI',
                'subtitle' => 'Badan Peradilan Agama MA RI',
                'url' => 'https://badilag.mahkamahagung.go.id',
                'logo_path' => null,
            ],
        ];
        $safePtaHomeUrl = \App\Support\SafeHtml::cleanUrl($satker?->pta_url);
        if ($safePtaHomeUrl !== null) {
            $relatedLinks[] = [
                'code' => 'PTA',
                'title' => $satker?->pta_nama ?: 'Pengadilan Tinggi Agama',
                'subtitle' => 'Pengadilan Tingkat Banding',
                'url' => $safePtaHomeUrl,
                'logo_path' => null,
            ];
        }
    }
    $socialChannels = $satker?->socialChannels() ?? [];
    $portalLogos = $satker?->resolvedPortalLogos() ?? [];
    $hasTautan = $relatedLinks !== [];

    $safeSippPortalUrl = \App\Support\SafeHtml::cleanUrl($satker?->sipp_url) ?? route('public.page', ['slug' => 'layanan-hukum/sipp']);
    $safeEcourtPortalUrl = \App\Support\SafeHtml::cleanUrl($satker?->ecourt_url) ?? 'https://ecourt.mahkamahagung.go.id';
    $safePutusanPortalUrl = \App\Support\SafeHtml::cleanUrl($satker?->direktori_putusan_url) ?? 'https://putusan3.mahkamahagung.go.id';
    $safeSiwasPortalUrl = \App\Support\SafeHtml::cleanUrl($satker?->siwas_url) ?? 'https://siwas.mahkamahagung.go.id';

    $electronicPortals = [
        [
            'key' => 'sipp',
            'title' => 'SIPP',
            'subtitle' => 'Telusuri status perkara',
            'url' => $safeSippPortalUrl,
            'external' => str_starts_with($safeSippPortalUrl, 'http'),
            'logo_path' => $portalLogos['sipp'] ?? null,
            'emblem_class' => 'bg-primary text-white',
        ],
        [
            'key' => 'ecourt',
            'title' => 'e-Court MA',
            'subtitle' => 'Daftar & sidang online',
            'url' => $safeEcourtPortalUrl,
            'external' => true,
            'logo_path' => $portalLogos['ecourt'] ?? null,
            'emblem_class' => 'bg-obsidian text-gold',
        ],
        [
            'key' => 'gugatan_mandiri',
            'title' => 'Gugatan Mandiri',
            'subtitle' => 'Buat surat gugatan',
            'url' => 'https://gugatanmandiri.badilag.net',
            'external' => true,
            'logo_path' => $portalLogos['gugatan_mandiri'] ?? null,
            'emblem_class' => 'bg-primary-soft text-primary',
        ],
        [
            'key' => 'direktori_putusan',
            'title' => 'Direktori Putusan',
            'subtitle' => 'Arsip salinan putusan',
            'url' => $safePutusanPortalUrl,
            'external' => true,
            'logo_path' => $portalLogos['direktori_putusan'] ?? null,
            'emblem_class' => 'bg-amber-50 text-amber-800',
        ],
        [
            'key' => 'siwas',
            'title' => 'SIWAS MA',
            'subtitle' => 'Pengaduan integritas',
            'url' => $safeSiwasPortalUrl,
            'external' => true,
            'logo_path' => $portalLogos['siwas'] ?? null,
            'emblem_class' => 'bg-primary-deep text-amber-300',
        ],
        [
            'key' => 'jdih',
            'title' => 'JDIH MA',
            'subtitle' => 'Peraturan & SEMA',
            'url' => 'https://jdih.mahkamahagung.go.id',
            'external' => true,
            'logo_path' => $portalLogos['jdih'] ?? null,
            'emblem_class' => 'bg-primary-soft text-primary-deep',
        ],
    ];
@endphp
<x-layouts.public
    title="Beranda"
    :description="$homeDescription"
    :canonical="route('home')"
    :og-image="$homeOgImage"
    :og-image-path="$firstSlideImage"
    :og-image-alt="$firstSlide?->image_alt"
    :preload-image="$firstSlideImgAttrs['src'] ?? null"
    :preload-image-srcset="$firstSlideImgAttrs['srcset'] ?? null"
    :preload-image-sizes="$firstSlideImgAttrs['sizes'] ?? null"
    :flush-footer="true"
>
    {{-- Banner Informasi Serta Merta --}}
    @if ($sertaMerta->isNotEmpty())
        <section aria-label="Informasi Serta Merta" class="border-b border-amber-300 bg-amber-50 text-ink">
            <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-2.5 sm:px-6 lg:px-8">
                @foreach ($sertaMerta as $alertPost)
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="rounded bg-obsidian px-2.5 py-0.5 font-mono text-2xs font-bold text-amber-300 uppercase">
                                Informasi Serta Merta
                            </span>
                            <a href="{{ route('public.posts.show', ['slug' => $alertPost->slug]) }}" class="text-ink underline-offset-2 hover:text-primary-deep hover:underline">
                                {{ $alertPost->title }}
                            </a>
                        </div>
                        <a href="{{ route('public.posts.show', ['slug' => $alertPost->slug]) }}" class="inline-flex items-center gap-1 font-bold text-primary-deep hover:underline">
                            <span>Baca Selengkapnya</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Seksi 1: Full-Width Visual Banner Slider + Integrated Citizen Action Dock --}}
    <section aria-label="Sorotan Utama dan Akses Layanan Cepat" class="border-b border-hairline/70 bg-ivory">
        <div class="mx-auto max-w-7xl px-4 pt-5 pb-8 sm:px-6 lg:px-8 lg:pt-6 lg:pb-10">
            @if ($sliders->isNotEmpty())
                @php
                    $defaultSlideSubtitle = 'Portal resmi ' . ($satker?->nama_satker ?? 'Peradilan Agama') . ' untuk penelusuran perkara SIPP, agenda persidangan harian, layanan bantuan hukum Prodeo & Posbakum, serta keterbukaan informasi publik.';
                @endphp
                <div
                    data-hero-slider
                    role="region"
                    aria-roledescription="carousel"
                    aria-label="Informasi Utama Satuan Kerja"
                    tabindex="0"
                    class="pub-hero-stage relative overflow-hidden rounded-2xl border border-emerald-900/40 text-white shadow-[0_24px_56px_-22px_rgba(2,44,32,0.58)] focus:outline-none"
                >
                    {{-- Subtle Top Gold Crown Accent --}}
                    <div aria-hidden="true" class="h-[3px] w-full bg-gradient-to-r from-gold via-amber-300 to-gold/40"></div>

                    {{-- Subtle Architectural Scales Crest Watermark --}}
                    <svg aria-hidden="true" class="pointer-events-none absolute -bottom-10 -left-10 size-64 text-white/[0.04] sm:size-80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="0.9">
                        <path d="M12 3v18M5 7h14M8 21h8M5 7l-3 6h6l-3-6zM19 7l-3 6h6l-3-6z" />
                    </svg>

                    <div class="relative z-10 grid items-center gap-7 p-5 sm:p-8 lg:grid-cols-12 lg:gap-10 lg:px-11 lg:pt-9 lg:pb-8">
                        {{-- Left 5 Columns: Elevated Editorial Story & Actions --}}
                        <div class="min-w-0 space-y-5 lg:col-span-5">
                            <div class="inline-flex items-center gap-2.5 rounded-full border border-white/15 bg-white/[0.08] px-3.5 py-1.5 backdrop-blur-xs">
                                <span class="inline-block size-2 rounded-full bg-gold" aria-hidden="true"></span>
                                <span class="font-mono text-[10px] font-bold tracking-[0.14em] text-emerald-100 uppercase">Sorotan Resmi</span>
                                @if ($sliders->count() > 1)
                                    <span aria-hidden="true" class="h-3 w-px bg-white/20"></span>
                                    <span data-slider-counter class="font-mono text-[11px] font-bold text-amber-300">
                                        01 / {{ str_pad((string) $sliders->count(), 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                @endif
                            </div>

                            <div aria-live="polite" aria-atomic="false">
                                @foreach ($sliders as $slideIndex => $slide)
                                    @php
                                        $ctaTarget = $slide->cta_url ? (str_starts_with($slide->cta_url, 'http') ? $slide->cta_url : url($slide->cta_url)) : null;
                                        $isProdeoCta = $ctaTarget !== null && str_contains($ctaTarget, 'hak-pencari-keadilan');
                                    @endphp
                                    <div
                                        data-hero-slide
                                        data-slide-title="{{ $slide->title }}"
                                        role="group"
                                        aria-roledescription="slide"
                                        aria-label="Slide {{ $slideIndex + 1 }} dari {{ $sliders->count() }}"
                                        @if ($slideIndex !== 0) hidden @endif
                                        class="space-y-4"
                                    >
                                        @if ($slideIndex === 0)
                                            <h1 class="font-serif text-2xl leading-[1.14] font-bold tracking-tight text-white sm:text-3xl lg:text-[2.3rem]">
                                                {{ $slide->title }}
                                            </h1>
                                        @else
                                            <h2 class="font-serif text-2xl leading-[1.14] font-bold tracking-tight text-white sm:text-3xl lg:text-[2.3rem]">
                                                {{ $slide->title }}
                                            </h2>
                                        @endif

                                        <div aria-hidden="true" class="h-[3px] w-12 rounded-full bg-gold"></div>

                                        <p class="max-w-lg text-xs leading-relaxed text-emerald-50/90 sm:text-sm">
                                            {{ filled($slide->subtitle) ? $slide->subtitle : $defaultSlideSubtitle }}
                                        </p>

                                        <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                            @if ($slide->cta_label && $ctaTarget)
                                                <a
                                                    href="{{ $ctaTarget }}"
                                                    class="pub-btn inline-flex min-h-11 items-center gap-2 rounded-lg bg-gold px-5 text-xs font-bold text-ink shadow-[0_10px_24px_-8px_rgba(255,153,0,0.55)] hover:opacity-95"
                                                >
                                                    <span>{{ $slide->cta_label }}</span>
                                                    <span aria-hidden="true">&rarr;</span>
                                                </a>
                                            @endif
                                            <a
                                                href="{{ route('public.page', ['slug' => $isProdeoCta ? 'layanan-hukum/jadwal-sidang' : 'layanan-hukum/hak-pencari-keadilan']) }}"
                                                class="pub-btn inline-flex min-h-11 items-center rounded-lg border border-white/30 bg-white/[0.08] px-4 text-xs font-semibold text-white backdrop-blur-xs hover:border-white/60 hover:bg-white/15"
                                            >
                                                {{ $isProdeoCta ? 'Jadwal Sidang Hari Ini' : 'Panduan Prodeo & Posbakum' }}
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Right 7 Columns: Illuminated Glass-Bezel 16:9 Visual Stage (100% Unobstructed Image) --}}
                        <div class="relative min-w-0 lg:col-span-7">
                            {{-- Subtle Ambient Gold/Emerald Halo Behind Visual Frame --}}
                            <div aria-hidden="true" class="pointer-events-none absolute -inset-3 rounded-3xl bg-radial from-gold/18 via-emerald-400/10 to-transparent blur-2xl"></div>

                            <div class="relative rounded-2xl border border-white/20 bg-white/[0.08] p-1.5 shadow-[0_26px_60px_-16px_rgba(0,0,0,0.65)] backdrop-blur-sm sm:p-2">
                                <div class="relative aspect-[16/9] w-full overflow-hidden rounded-xl bg-[#011c14] ring-1 ring-black/25">
                                    @foreach ($sliders as $slideIndex => $slide)
                                        <div
                                            data-hero-media-slide
                                            @if ($slideIndex !== 0) hidden @endif
                                            class="h-full w-full"
                                        >
                                            @if ($slide->image_path)
                                                @php
                                                    $slideImg = \App\Services\ImageOptimizerService::responsiveAttributes($slide->image_path, [480, 800, 1280], $heroStageSizes, null, 1280);
                                                @endphp
                                                @if ($slideIndex === 0)
                                                    <img
                                                        src="{{ $slideImg['src'] }}"
                                                        @if ($slideImg['srcset']) srcset="{{ $slideImg['srcset'] }}" sizes="{{ $slideImg['sizes'] }}" @endif
                                                        alt="{{ $slide->image_alt }}"
                                                        width="1280"
                                                        height="720"
                                                        decoding="sync"
                                                        fetchpriority="high"
                                                        class="h-full w-full object-cover"
                                                    />
                                                @else
                                                    <img
                                                        src="{{ $transparentPixel }}"
                                                        data-lazy-src="{{ $slideImg['src'] }}"
                                                        @if ($slideImg['srcset']) data-lazy-srcset="{{ $slideImg['srcset'] }}" data-lazy-sizes="{{ $slideImg['sizes'] }}" @endif
                                                        alt="{{ $slide->image_alt }}"
                                                        width="1280"
                                                        height="720"
                                                        decoding="async"
                                                        class="h-full w-full object-cover"
                                                    />
                                                @endif
                                            @else
                                                <div class="sr-only">{{ $slide->image_alt }}</div>
                                                <div class="flex h-full w-full flex-col items-center justify-center bg-obsidian/70 px-6 text-center" aria-hidden="true">
                                                    <svg class="size-24 text-gold/75 sm:size-32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M12 3v18" />
                                                        <path d="M5 7h14" />
                                                        <path d="M8 21h8" />
                                                        <path d="M5 7l-3 6h6l-3-6z" />
                                                        <path d="M19 7l-3 6h6l-3-6z" />
                                                    </svg>
                                                    <span class="mt-2 font-mono text-2xs font-bold tracking-wider text-emerald-200 uppercase">{{ $satker?->nama_satker ?? 'Peradilan Agama' }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach

                                    @if ($sliders->count() > 1)
                                        {{-- Edge Frosted-Glass Arrows (Clear of Center Banner Content) --}}
                                        <button
                                            type="button"
                                            data-slider-prev
                                            aria-label="Slide sebelumnya"
                                            class="pub-btn absolute top-1/2 left-2.5 z-10 hidden size-10 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full border border-white/25 bg-obsidian/70 text-white shadow-md backdrop-blur-sm hover:border-gold hover:bg-gold hover:text-ink sm:inline-flex"
                                        >
                                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            data-slider-next
                                            aria-label="Slide berikutnya"
                                            class="pub-btn absolute top-1/2 right-2.5 z-10 hidden size-10 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full border border-white/25 bg-obsidian/70 text-white shadow-md backdrop-blur-sm hover:border-gold hover:bg-gold hover:text-ink sm:inline-flex"
                                        >
                                            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    @if ($sliders->count() > 1)
                        {{-- Interactive Editorial Slide Selector Rail (Desktop) + Compact Controls (Mobile) --}}
                        <div class="relative z-10 border-t border-white/12 bg-black/22 backdrop-blur-md">
                            {{-- Desktop Named Slide Tabs --}}
                            <div class="hidden items-stretch md:flex">
                                <div class="grid flex-1 divide-x divide-white/10" style="grid-template-columns: repeat({{ $sliders->count() }}, minmax(0, 1fr));" role="group" aria-label="Pilih sorotan utama">
                                    @foreach ($sliders as $tabIdx => $tabSlide)
                                        <button
                                            type="button"
                                            data-slider-tab="{{ $tabIdx }}"
                                            aria-current="{{ $tabIdx === 0 ? 'true' : 'false' }}"
                                            @class([
                                                'group/tab relative flex min-h-14 min-w-0 cursor-pointer flex-col justify-center px-4 py-2.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-gold',
                                                'bg-white/10 text-white' => $tabIdx === 0,
                                                'text-emerald-100/75 hover:bg-white/[0.06] hover:text-white' => $tabIdx !== 0,
                                            ])
                                        >
                                            <span aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-[3px] overflow-hidden bg-white/10">
                                                <span
                                                    data-slider-tab-progress
                                                    @class([
                                                        'block h-full w-full bg-gold',
                                                        'pub-slider-progress-bar' => $tabIdx === 0,
                                                        'opacity-0' => $tabIdx !== 0,
                                                    ])
                                                ></span>
                                            </span>
                                            <span
                                                data-slider-tab-num
                                                aria-hidden="true"
                                                @class([
                                                    'font-mono text-[10px] font-bold tracking-wider',
                                                    'text-amber-300' => $tabIdx === 0,
                                                    'text-emerald-200/70 group-hover/tab:text-amber-200' => $tabIdx !== 0,
                                                ])
                                            >
                                                {{ str_pad((string) ($tabIdx + 1), 2, '0', STR_PAD_LEFT) }}
                                            </span>
                                            <span class="mt-0.5 line-clamp-1 text-xs font-semibold">
                                                <span class="sr-only">Pilih slide {{ $tabIdx + 1 }}: </span>{{ $tabSlide->title }}
                                            </span>
                                        </button>
                                    @endforeach
                                </div>

                                <div class="flex shrink-0 items-center border-l border-white/12 px-3">
                                    <button
                                        type="button"
                                        data-slider-pause
                                        aria-pressed="false"
                                        class="pub-btn inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.06] px-3 text-xs font-semibold text-emerald-50 hover:border-white/40 hover:bg-white/15"
                                    >
                                        <span data-slider-pause-label>Jeda</span>
                                    </button>
                                </div>
                            </div>

                            {{-- Mobile Compact Controls Dock --}}
                            <div class="flex items-center justify-between gap-2 px-3 py-2 md:hidden">
                                <div class="flex items-center gap-0.5" role="group" aria-label="Pilih slide">
                                    @foreach ($sliders as $dotIndex => $dotSlide)
                                        <button
                                            type="button"
                                            data-slider-dot="{{ $dotIndex }}"
                                            aria-label="Pilih slide {{ $dotIndex + 1 }}: {{ $dotSlide->title }}"
                                            aria-current="{{ $dotIndex === 0 ? 'true' : 'false' }}"
                                            class="group/dot inline-flex min-h-10 min-w-7 cursor-pointer items-center justify-center px-1.5 focus-visible:outline-2 focus-visible:outline-gold"
                                        >
                                            <span
                                                data-slider-pill
                                                @class([
                                                    'block h-2 rounded-full transition-all duration-300',
                                                    'w-6 bg-gold' => $dotIndex === 0,
                                                    'w-2.5 bg-white/30 group-hover/dot:bg-white/70' => $dotIndex !== 0,
                                                ])
                                            ></span>
                                        </button>
                                    @endforeach
                                </div>

                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        data-slider-prev
                                        aria-label="Slide sebelumnya"
                                        class="pub-btn inline-flex size-10 cursor-pointer items-center justify-center rounded-md border border-white/15 text-white hover:bg-white/15"
                                    >
                                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        data-slider-next
                                        aria-label="Slide berikutnya"
                                        class="pub-btn inline-flex size-10 cursor-pointer items-center justify-center rounded-md border border-white/15 text-white hover:bg-white/15"
                                    >
                                        <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        data-slider-pause
                                        aria-pressed="false"
                                        class="pub-btn inline-flex min-h-10 cursor-pointer items-center rounded-md border border-white/15 px-2.5 text-2xs font-semibold text-emerald-50 hover:bg-white/15"
                                    >
                                        <span data-slider-pause-label>Jeda</span>
                                    </button>
                                </div>
                            </div>

                            <div aria-hidden="true" class="h-[2px] w-full bg-white/10 md:hidden">
                                <div data-slider-progress class="pub-slider-progress-bar h-full w-full bg-gold"></div>
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <div class="pub-hero-grid-pattern overflow-hidden rounded-2xl border border-emerald-950/15 p-7 text-white sm:p-10">
                    <h1 class="font-serif text-2xl font-bold text-white sm:text-4xl">
                        Portal Resmi {{ $satker?->nama_satker ?? 'Peradilan Agama' }}
                    </h1>
                    <p class="mt-3 max-w-2xl text-sm leading-relaxed text-emerald-100">
                        Pelayanan informasi peradilan yang terbuka, cepat, transparan, dan mudah diakses pencari keadilan.
                    </p>
                </div>
            @endif

            {{-- Integrated Citizen Action Dock (5 Jalur Utama Pencari Keadilan) --}}
            <div class="mt-4 rounded-2xl border border-hairline bg-white p-2 shadow-[0_12px_28px_-14px_rgba(2,44,32,0.14)]">
                <div class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-12 lg:items-center lg:gap-0">
                    @foreach ($dockChannels as $dockIndex => $channel)
                        <a
                            href="{{ $channel['url'] }}"
                            @class([
                                'group flex min-h-14 flex-col justify-center rounded-xl px-4 py-3 transition-colors hover:bg-primary-soft lg:col-span-2 lg:rounded-lg',
                                'lg:border-l lg:border-hairline/80' => $dockIndex > 0,
                            ])
                        >
                            <span class="font-mono text-[10px] font-bold tracking-wider text-primary uppercase">
                                {{ $channel['tag'] }}
                            </span>
                            <span class="mt-0.5 text-sm font-bold text-ink group-hover:text-primary">
                                {{ $channel['title'] }}
                            </span>
                            <span class="text-[11px] text-ink-muted">
                                {{ $channel['subtitle'] }}
                            </span>
                        </a>
                    @endforeach

                    {{-- Integrated Quick Search Slot --}}
                    <div class="border-t border-hairline/80 pt-2 sm:col-span-2 lg:col-span-4 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-3">
                        <form action="{{ route('public.search') }}" method="GET" role="search" class="flex items-center gap-2 px-1.5 py-1">
                            <label for="hero-search-input" class="sr-only">Cari perkara, jadwal sidang, biaya, atau LKjIP</label>
                            <input
                                id="hero-search-input"
                                type="search"
                                name="q"
                                minlength="2"
                                required
                                placeholder="Cari perkara, biaya, LKjIP..."
                                class="min-h-11 min-w-0 flex-1 rounded-lg border border-hairline bg-ivory px-3.5 text-xs text-ink placeholder:text-ink-muted focus:border-primary focus:bg-white focus:outline-none"
                            />
                            <button
                                type="submit"
                                class="pub-btn min-h-11 shrink-0 cursor-pointer rounded-lg bg-primary px-4 text-xs font-bold text-white hover:bg-primary-hover"
                            >
                                Cari
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            @if ($extraShortcuts !== [])
                <ul aria-label="Pintasan Tambahan" class="mt-3 flex flex-wrap items-center gap-2">
                    @foreach ($extraShortcuts as $extraItem)
                        <li>
                            <a
                                href="{{ $extraItem['url'] }}"
                                class="inline-flex min-h-10 items-center rounded-lg border border-hairline bg-white px-3 text-xs font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary"
                            >
                                {{ $extraItem['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Seksi 1 (v7): Portal Layanan Elektronik Berlogo (6 Kartu) + Bilah Ringkas PTSP --}}
    <section aria-label="Portal Layanan Elektronik dan Layanan PTSP" class="border-b border-hairline/80 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-9 sm:px-6 lg:px-8 lg:py-10">
            <div class="pub-reveal flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="font-serif text-xl font-bold text-ink sm:text-2xl">
                        Portal Layanan Elektronik
                    </h2>
                    <span class="inline-flex items-center rounded-full border border-emerald-200 bg-primary-soft px-3 py-1 font-mono text-[10.5px] font-semibold text-primary-deep">
                        Mahkamah Agung &amp; Ditjen Badilag
                    </span>
                </div>
                <a
                    href="{{ route('public.page', ['slug' => 'layanan-publik/standar-maklumat-pelayanan']) }}"
                    class="inline-flex min-h-10 items-center gap-1 text-xs font-semibold text-primary hover:underline"
                >
                    <span>Standar &amp; Maklumat Pelayanan</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <ul class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6 lg:gap-3.5">
                @foreach ($electronicPortals as $pIdx => $portal)
                    <li class="pub-reveal" style="--stagger-delay: {{ $pIdx * 45 }}ms;">
                        <a
                            href="{{ $portal['url'] }}"
                            @if ($portal['external']) target="_blank" rel="noopener noreferrer" @endif
                            class="pub-portal-card group flex h-full flex-col justify-between gap-3.5 rounded-2xl border border-hairline bg-white p-4 shadow-[0_6px_16px_-8px_rgba(2,44,32,0.1)]"
                        >
                            <div class="flex items-start justify-between gap-2">
                                @if (! empty($portal['logo_path']))
                                    @php
                                        $portalLogoImg = \App\Services\ImageOptimizerService::responsiveAttributes($portal['logo_path'], [96], '44px', 96, 256);
                                    @endphp
                                    <span class="pub-icon-tile flex size-11 shrink-0 items-center justify-center rounded-xl border border-hairline bg-white p-1.5">
                                        <img
                                            src="{{ $portalLogoImg['src'] }}"
                                            @if ($portalLogoImg['srcset']) srcset="{{ $portalLogoImg['srcset'] }}" sizes="{{ $portalLogoImg['sizes'] }}" @endif
                                            alt="Logo {{ $portal['title'] }}"
                                            width="36"
                                            height="36"
                                            loading="lazy"
                                            decoding="async"
                                            class="size-full object-contain"
                                        />
                                    </span>
                                @else
                                    <span class="pub-icon-tile flex size-11 shrink-0 items-center justify-center rounded-xl {{ $portal['emblem_class'] }}" aria-hidden="true">
                                        @if ($portal['key'] === 'sipp')
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="11" cy="11" r="7" /><path stroke-linecap="round" d="m20 20-3.5-3.5M11 8v6M8 11h6" /></svg>
                                        @elseif ($portal['key'] === 'ecourt')
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="4" width="18" height="12" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M2 20h20M9 10l2 2 4-4" /></svg>
                                        @elseif ($portal['key'] === 'gugatan_mandiri')
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M9 15l2 2 4-4" /></svg>
                                        @elseif ($portal['key'] === 'direktori_putusan')
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" /><path stroke-linecap="round" stroke-linejoin="round" d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" /></svg>
                                        @elseif ($portal['key'] === 'siwas')
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3Z" /><path stroke-linecap="round" d="M12 8v4M12 16h.01" /></svg>
                                        @else
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M5 7h14M8 21h8M5 7l-3 6h6l-3-6zM19 7l-3 6h6l-3-6z" /></svg>
                                        @endif
                                    </span>
                                @endif
                                <span aria-hidden="true" class="pub-portal-arrow inline-flex size-7 shrink-0 items-center justify-center rounded-full border border-hairline/80 bg-ivory text-xs font-bold text-primary transition-colors group-hover:border-primary group-hover:bg-primary group-hover:text-white">
                                    {{ $portal['external'] ? '↗' : '→' }}
                                </span>
                            </div>

                            <div>
                                <span class="block text-sm font-bold text-ink transition-colors group-hover:text-primary">
                                    {{ $portal['title'] }}
                                </span>
                                <span class="mt-0.5 block text-[11.5px] leading-snug text-ink-muted">
                                    {{ $portal['subtitle'] }}
                                </span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>

            {{-- Bilah Ringkas Jam Pelayanan PTSP & Daftar Layanan Hukum Lengkap (Tanpa Pemotongan Judul) --}}
            <div class="pub-reveal mt-4 space-y-3 rounded-xl border border-emerald-200/80 bg-primary-soft p-4" style="--stagger-delay: 140ms;">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="pub-live-pulse relative inline-flex size-2.5 shrink-0 items-center justify-center" aria-hidden="true">
                            <span class="pub-live-ring absolute inline-flex size-full rounded-full bg-emerald-500"></span>
                            <span class="relative inline-flex size-2 rounded-full bg-emerald-600"></span>
                        </span>
                        <span class="text-xs font-bold text-primary-deep">Jam Pelayanan Pengadilan (PTSP)</span>
                        <span class="font-mono text-[11px] font-semibold text-primary">
                            Sen-Kam {{ $fmtH((string) ($sh['mon_thu_open'] ?? '08:00')) }}-{{ $fmtH((string) ($sh['mon_thu_close'] ?? '16:30')) }}
                            &middot; Jum {{ $fmtH((string) ($sh['fri_open'] ?? '08:00')) }}-{{ $fmtH((string) ($sh['fri_close'] ?? '17:00')) }} {{ $shTz }}
                        </span>
                    </div>

                    <a
                        href="{{ route('public.page', ['slug' => 'layanan-publik/standar-maklumat-pelayanan']) }}"
                        class="pub-btn inline-flex min-h-10 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-primary px-3.5 text-xs font-bold text-white hover:bg-primary-hover"
                    >
                        <span>Standar Pelayanan</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                @if ($servicePages->isNotEmpty())
                    <ul aria-label="Layanan Hukum di Kantor Pengadilan" class="flex flex-wrap items-stretch gap-2 border-t border-emerald-200/70 pt-3">
                        @foreach ($servicePages->take(6) as $sPage)
                            <li>
                                <a
                                    href="{{ route('public.page', ['slug' => $sPage->slug]) }}"
                                    class="pub-btn inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3.5 py-2 text-xs leading-snug font-semibold text-primary-deep hover:border-primary hover:bg-primary hover:text-white"
                                >
                                    <span>{{ $sPage->title }}</span>
                                    <span aria-hidden="true" class="opacity-75">&rarr;</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>

    {{-- Seksi 2 (v7): Hub Berita Visual Modern + Panel Tabbed Hari Ini di Pengadilan (7 / 5) --}}
    <section aria-label="Berita Terbaru, Video Layanan, Jadwal Sidang, dan Pengumuman" class="bg-ivory">
        <div class="mx-auto grid max-w-7xl grid-cols-1 gap-7 px-4 py-10 sm:px-6 lg:grid-cols-12 lg:items-stretch lg:gap-8 lg:px-8 lg:py-11">
            {{-- Left 7 Columns: Full-Bleed Overlay Lead News + 2 Horizontal Cards + 3 Compact Video MA Chips --}}
            <div class="min-w-0 space-y-4 lg:col-span-7">
                <div class="pub-reveal flex min-h-10 items-center justify-between gap-3">
                    <h2 class="font-serif text-xl font-bold text-ink sm:text-2xl">
                        Berita &amp; Publikasi Terbaru
                    </h2>
                    <a href="{{ route('public.posts') }}" class="inline-flex min-h-10 items-center gap-1 text-xs font-bold text-primary hover:underline">
                        <span>Semua Berita</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                @if ($latestNews->isEmpty())
                    <div class="pub-reveal rounded-2xl border border-hairline bg-white p-8 text-center text-sm text-ink-muted">
                        Belum ada berita pelayanan yang diterbitkan.
                    </div>
                @else
                    @if ($leadNews)
                        @php
                            $leadDate = $leadNews->published_at ?? $leadNews->created_at;
                            $leadCategory = \App\Models\Post::categoryLabels()[$leadNews->category] ?? $leadNews->category;
                        @endphp
                        <article class="pub-reveal pub-card group relative overflow-hidden rounded-2xl border border-emerald-950/15 bg-primary-deep text-white shadow-[0_14px_30px_-14px_rgba(2,44,32,0.32)]">
                            <div class="relative min-h-[248px] sm:min-h-[268px]">
                                @if ($leadNews->featured_image_path)
                                    @php
                                        $leadImg = \App\Services\ImageOptimizerService::responsiveAttributes($leadNews->featured_image_path, [480, 720, 1000], '(max-width: 1024px) calc(100vw - 32px), 720px', null, 1000);
                                    @endphp
                                    <img
                                        src="{{ $leadImg['src'] }}"
                                        @if ($leadImg['srcset']) srcset="{{ $leadImg['srcset'] }}" sizes="{{ $leadImg['sizes'] }}" @endif
                                        alt="{{ $leadNews->featured_image_alt ?: $leadNews->title }}"
                                        width="720"
                                        height="405"
                                        loading="lazy"
                                        decoding="async"
                                        class="pub-img-zoom absolute inset-0 h-full w-full object-cover"
                                    />
                                @else
                                    <div aria-hidden="true" class="pub-hero-grid-pattern absolute inset-0"></div>
                                @endif

                                <div aria-hidden="true" class="pub-lead-scrim absolute inset-0"></div>

                                <div class="relative z-10 flex min-h-[248px] flex-col justify-end p-5 sm:min-h-[268px] sm:p-6">
                                    <div class="flex flex-wrap items-center gap-2.5">
                                        <span class="rounded-md bg-gold px-2.5 py-0.5 font-mono text-[10px] font-bold tracking-wider text-ink uppercase">
                                            {{ $leadCategory }}
                                        </span>
                                        <span class="font-mono text-[11px] font-medium text-emerald-100">
                                            {{ \App\Support\Tanggal::format($leadDate, 'd M Y') }}
                                            &middot; {{ number_format((int) ($leadNews->views_count ?? 0)) }} dilihat
                                            &middot; {{ number_format((int) ($leadNews->approved_comments_count ?? 0)) }} komentar
                                        </span>
                                    </div>

                                    <h3 class="mt-2.5 font-serif text-xl leading-snug font-bold text-white sm:text-2xl">
                                        <a href="{{ route('public.posts.show', ['slug' => $leadNews->slug]) }}" class="after:absolute after:inset-0 hover:underline focus-visible:outline-none">
                                            {{ $leadNews->title }}
                                        </a>
                                    </h3>

                                    <div class="mt-2.5 flex flex-wrap items-end justify-between gap-3">
                                        @if ($leadNews->excerpt && trim(strip_tags($leadNews->excerpt)) !== '')
                                            <p class="line-clamp-2 max-w-xl text-xs leading-relaxed text-emerald-50/90">
                                                {{ \Illuminate\Support\Str::limit(trim(strip_tags($leadNews->excerpt)), 145) }}
                                            </p>
                                        @endif
                                        <span aria-hidden="true" class="pub-chevron shrink-0 text-xs font-bold text-amber-300">
                                            Baca Berita &rarr;
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endif

                    @if ($secondaryNews->isNotEmpty())
                        <div class="grid gap-3.5 sm:grid-cols-2">
                            @foreach ($secondaryNews->take(2) as $nIdx => $news)
                                @php
                                    $newsDate = $news->published_at ?? $news->created_at;
                                    $newsCategory = \App\Models\Post::categoryLabels()[$news->category] ?? $news->category;
                                @endphp
                                <article class="pub-reveal pub-card group flex items-center gap-3.5 rounded-xl border border-hairline bg-white p-3" style="--stagger-delay: {{ ($nIdx + 1) * 60 }}ms;">
                                    <a href="{{ route('public.posts.show', ['slug' => $news->slug]) }}" class="block h-20 w-24 shrink-0 overflow-hidden rounded-lg bg-primary-deep">
                                        @if ($news->featured_image_path)
                                            @php
                                                $nImg = \App\Services\ImageOptimizerService::responsiveAttributes($news->featured_image_path, [240, 400], '96px', 240, 1000);
                                            @endphp
                                            <img
                                                src="{{ $nImg['src'] }}"
                                                @if ($nImg['srcset']) srcset="{{ $nImg['srcset'] }}" sizes="{{ $nImg['sizes'] }}" @endif
                                                alt="{{ $news->featured_image_alt ?: $news->title }}"
                                                width="192"
                                                height="160"
                                                loading="lazy"
                                                decoding="async"
                                                class="pub-img-zoom h-full w-full object-cover"
                                            />
                                        @else
                                            <div aria-hidden="true" class="flex h-full w-full items-center justify-center bg-primary-deep px-2 text-center font-mono text-[9.5px] font-bold tracking-wider text-emerald-100 uppercase">
                                                {{ \Illuminate\Support\Str::limit($newsCategory, 10, '') }}
                                            </div>
                                        @endif
                                    </a>
                                    <div class="min-w-0 flex-1">
                                        <p class="font-mono text-[9.5px] font-bold tracking-wide text-primary uppercase">
                                            {{ $newsCategory }}
                                        </p>
                                        <h3 class="mt-1 line-clamp-2 font-serif text-sm leading-snug font-bold text-ink">
                                            <a href="{{ route('public.posts.show', ['slug' => $news->slug]) }}" class="group-hover:text-primary hover:underline">
                                                {{ $news->title }}
                                            </a>
                                        </h3>
                                        <p class="mt-1.5 font-mono text-[10px] text-ink-muted">
                                            {{ \App\Support\Tanggal::format($newsDate, 'd M Y') }}
                                            &middot; {{ number_format((int) ($news->views_count ?? 0)) }} dilihat
                                            &middot; {{ number_format((int) ($news->approved_comments_count ?? 0)) }} komentar
                                        </p>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                @endif

                {{-- 3 Compact Media & Sosialisasi Kebijakan MA Chips (Non-Embed Ringan) --}}
                <div class="pub-reveal grid gap-2.5 sm:grid-cols-3" style="--stagger-delay: 140ms;">
                    <a
                        href="{{ $safeVideoProfilUrl ?? route('public.page', ['slug' => 'profil/visi-misi']) }}"
                        @if ($safeVideoProfilUrl) target="_blank" rel="noopener noreferrer" @endif
                        class="pub-link-card flex min-h-13 items-center gap-2.5 rounded-xl border border-hairline bg-white px-3 py-2.5 hover:border-primary"
                    >
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gold text-ink" aria-hidden="true">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor"><polygon points="9 6 19 12 9 18 9 6" /></svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-xs font-bold text-ink">Video Profil Satker</span>
                            <span class="block text-[10.5px] font-semibold text-primary">{{ $safeVideoProfilUrl ? 'Tonton ↗' : 'Lihat Profil →' }}</span>
                        </span>
                    </a>
                    <a
                        href="{{ $safeVideoPtspUrl ?? route('public.page', ['slug' => 'layanan-publik/fasilitas-dan-ptsp']) }}"
                        @if ($safeVideoPtspUrl) target="_blank" rel="noopener noreferrer" @endif
                        class="pub-link-card flex min-h-13 items-center gap-2.5 rounded-xl border border-hairline bg-white px-3 py-2.5 hover:border-primary"
                    >
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gold text-ink" aria-hidden="true">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor"><polygon points="9 6 19 12 9 18 9 6" /></svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-xs font-bold text-ink">Alur PTSP &amp; Disabilitas</span>
                            <span class="block text-[10.5px] font-semibold text-primary">{{ $safeVideoPtspUrl ? 'Tonton ↗' : 'Lihat Layanan →' }}</span>
                        </span>
                    </a>
                    <a
                        href="{{ $safeVideoKebijakanUrl ?? route('public.posts', ['kategori' => 'infografis']) }}"
                        @if ($safeVideoKebijakanUrl) target="_blank" rel="noopener noreferrer" @endif
                        class="pub-link-card flex min-h-13 items-center gap-2.5 rounded-xl border border-hairline bg-white px-3 py-2.5 hover:border-primary"
                    >
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary" aria-hidden="true">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" /><path stroke-linecap="round" d="M7 15v-4M12 15V9M17 15v-6" /></svg>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-xs font-bold text-ink">Infografis Kebijakan MA</span>
                            <span class="block text-[10.5px] font-semibold text-primary">{{ $safeVideoKebijakanUrl ? 'Buka ↗' : 'Lihat Galeri →' }}</span>
                        </span>
                    </a>
                </div>
            </div>

            {{-- Right 5 Columns: Modern Tabbed Panel "Hari Ini di Pengadilan" (Flush-aligned top & bottom with News + Video column) --}}
            <div class="flex min-w-0 flex-col gap-4 lg:col-span-5">
                <div class="pub-reveal flex min-h-10 flex-wrap items-center justify-between gap-2">
                    <h2 class="font-serif text-xl font-bold text-ink sm:text-2xl">
                        Hari Ini di Pengadilan
                    </h2>
                    <span class="font-mono text-[11px] font-semibold text-primary">
                        {{ \App\Support\Tanggal::format(now(), 'd M Y') }}
                    </span>
                </div>

                {{-- Elevated Tabbed Card: Jadwal Sidang | Pengumuman --}}
                <div data-home-tabs class="pub-reveal flex w-full min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-hairline bg-white shadow-[0_12px_28px_-14px_rgba(2,44,32,0.14)]" style="--stagger-delay: 80ms;">
                    @php
                        $useLiveSippSchedules = isset($liveSippSchedules) && is_array($liveSippSchedules) && $liveSippSchedules !== [];
                        $scheduleBadgeCount = $useLiveSippSchedules ? (int) ($liveSippSchedulesTotal ?? count($liveSippSchedules)) : $todaySchedules->count();
                    @endphp
                    <div role="tablist" aria-label="Pilih tab Jadwal Sidang atau Pengumuman" class="grid shrink-0 grid-cols-2 gap-1.5 border-b border-hairline/80 bg-white p-2 sm:p-2.5">
                        <button
                            id="tab-btn-sidang"
                            type="button"
                            role="tab"
                            aria-selected="true"
                            aria-controls="home-tab-sidang"
                            data-home-tab="sidang"
                            class="pub-btn inline-flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-2.5 text-xs font-bold text-white sm:min-h-10 sm:px-3"
                        >
                            <span class="truncate">{{ $hasUpcomingSchedules ? 'Jadwal Sidang' : 'Agenda Sidang' }}</span>
                            <span class="shrink-0 rounded-full bg-white/20 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-white">{{ $scheduleBadgeCount }}</span>
                        </button>
                        <button
                            id="tab-btn-pengumuman"
                            type="button"
                            role="tab"
                            aria-selected="false"
                            aria-controls="home-tab-pengumuman"
                            data-home-tab="pengumuman"
                            tabindex="-1"
                            class="pub-btn inline-flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-ivory px-2.5 text-xs font-semibold text-ink-body hover:bg-primary-soft hover:text-primary sm:min-h-10 sm:px-3"
                        >
                            <span class="truncate">Pengumuman</span>
                            <span class="shrink-0 rounded-full bg-hairline px-1.5 py-0.5 font-mono text-[10px] font-semibold text-primary-deep">{{ $announcements->count() }}</span>
                        </button>
                    </div>

                    {{-- Tabpanel 1: Jadwal Sidang (Auto-scroll berputar terus & dapat digulir manual) --}}
                    <div id="home-tab-sidang" role="tabpanel" aria-labelledby="tab-btn-sidang" data-home-tabpanel="sidang" class="pub-tab-panel flex min-h-0 min-w-0 flex-1 flex-col [&[hidden]]:hidden">
                        @if ($useLiveSippSchedules)
                            <div class="relative min-h-0 min-w-0 flex-1 lg:min-h-[344px]">
                                <div
                                    data-schedule-ticker
                                    tabindex="0"
                                    aria-label="Daftar jadwal persidangan harian yang dapat digulir"
                                    class="max-h-[344px] w-full overflow-x-hidden overflow-y-auto overscroll-contain focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-primary lg:absolute lg:inset-0 lg:max-h-none"
                                >
                                    <ul class="divide-y divide-hairline/70 px-3 sm:px-4">
                                        @foreach ($liveSippSchedules as $sch)
                                            <li class="flex min-w-0 items-start gap-2.5 py-3 text-xs sm:items-center sm:gap-3 lg:items-start xl:items-center">
                                                <span class="flex w-12 shrink-0 flex-col items-center justify-center rounded-lg bg-primary-soft py-1.5 text-center font-mono sm:w-14">
                                                    <span class="text-xs leading-none font-bold text-primary-deep">{{ $sch['badge_day'] ?? '--' }}</span>
                                                    <span class="mt-0.5 text-[9.5px] font-semibold text-primary uppercase">{{ $sch['badge_month'] ?? 'SID' }}</span>
                                                </span>
                                                <div class="flex min-w-0 flex-1 flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3 lg:flex-col lg:items-start lg:gap-1.5 xl:flex-row xl:items-center xl:justify-between xl:gap-3">
                                                    <div class="min-w-0 flex-1">
                                                        <p class="break-words font-mono text-xs leading-snug font-bold text-ink">{{ $sch['nomor_perkara'] }}</p>
                                                        <p class="mt-0.5 line-clamp-2 text-[11.5px] leading-snug text-ink-muted">
                                                            {{ $sch['agenda'] ?: 'Persidangan Sesuai Jadwal' }}
                                                        </p>
                                                    </div>
                                                    @if (! empty($sch['ruang_sidang']))
                                                        <span
                                                            title="{{ $sch['ruang_sidang'] }}"
                                                            class="inline-block max-w-full self-start rounded-md border border-hairline bg-ivory px-2 py-0.5 font-mono text-[10px] leading-snug font-medium break-words text-ink-body sm:max-w-[44%] sm:shrink-0 sm:self-center sm:truncate sm:py-1 lg:max-w-full lg:shrink lg:self-start lg:overflow-visible lg:text-clip lg:whitespace-normal lg:py-0.5 xl:max-w-[44%] xl:shrink-0 xl:self-center xl:truncate xl:py-1"
                                                        >
                                                            {{ $sch['ruang_sidang'] }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        @elseif ($todaySchedules->isEmpty())
                            <div class="flex-1 p-5 text-xs leading-relaxed text-ink-muted">
                                Jadwal persidangan lokal belum dicatat. Masyarakat dapat memeriksa agenda persidangan harian langsung melalui portal SIPP satuan kerja.
                            </div>
                        @else
                            <div class="relative min-h-0 min-w-0 flex-1 lg:min-h-[344px]">
                                <div
                                    data-schedule-ticker
                                    tabindex="0"
                                    aria-label="Daftar jadwal persidangan harian yang dapat digulir"
                                    class="max-h-[344px] w-full overflow-x-hidden overflow-y-auto overscroll-contain focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-primary lg:absolute lg:inset-0 lg:max-h-none"
                                >
                                    <ul class="divide-y divide-hairline/70 px-3 sm:px-4">
                                        @foreach ($todaySchedules as $sch)
                                            <li class="flex min-w-0 items-start gap-2.5 py-3 text-xs sm:items-center sm:gap-3 lg:items-start xl:items-center">
                                                <span class="flex w-12 shrink-0 flex-col items-center justify-center rounded-lg bg-primary-soft py-1.5 text-center font-mono sm:w-14">
                                                    <span class="text-xs leading-none font-bold text-primary-deep">{{ $sch->tanggal_sidang?->format('d') ?? '--' }}</span>
                                                    <span class="mt-0.5 text-[9.5px] font-semibold text-primary uppercase">{{ \App\Support\Tanggal::format($sch->tanggal_sidang, 'M') }}</span>
                                                </span>
                                                <div class="flex min-w-0 flex-1 flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3 lg:flex-col lg:items-start lg:gap-1.5 xl:flex-row xl:items-center xl:justify-between xl:gap-3">
                                                    <div class="min-w-0 flex-1">
                                                        <p class="break-words font-mono text-xs leading-snug font-bold text-ink">{{ $sch->nomor_perkara }}</p>
                                                        <p class="mt-0.5 line-clamp-2 text-[11.5px] leading-snug text-ink-muted">
                                                            {{ $sch->agenda ?: 'Persidangan Sesuai Jadwal' }}
                                                        </p>
                                                    </div>
                                                    @if ($sch->ruang_sidang)
                                                        <span
                                                            title="{{ $sch->ruang_sidang }}"
                                                            class="inline-block max-w-full self-start rounded-md border border-hairline bg-ivory px-2 py-0.5 font-mono text-[10px] leading-snug font-medium break-words text-ink-body sm:max-w-[44%] sm:shrink-0 sm:self-center sm:truncate sm:py-1 lg:max-w-full lg:shrink lg:self-start lg:overflow-visible lg:text-clip lg:whitespace-normal lg:py-0.5 xl:max-w-[44%] xl:shrink-0 xl:self-center xl:truncate xl:py-1"
                                                        >
                                                            {{ $sch->ruang_sidang }}
                                                        </span>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        @endif

                        <div class="flex shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-hairline/80 bg-primary-soft px-3 py-1.5 text-xs sm:px-4 sm:py-2">
                            <a href="{{ route('public.page', ['slug' => 'layanan-hukum/jadwal-sidang']) }}" class="inline-flex min-h-11 items-center gap-1.5 font-bold text-primary-deep hover:underline sm:min-h-8">
                                @if ($useLiveSippSchedules)
                                    <span class="size-1.5 rounded-full bg-primary" aria-hidden="true"></span>
                                    <span>Semua Jadwal SIPP &rarr;</span>
                                @else
                                    <span>Semua Jadwal Sidang &rarr;</span>
                                @endif
                            </a>
                            <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                                @if (($useLiveSippSchedules && count($liveSippSchedules) > 4) || (! $useLiveSippSchedules && $todaySchedules->count() > 4))
                                    <button
                                        type="button"
                                        data-schedule-ticker-toggle
                                        aria-pressed="false"
                                        class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-md border border-emerald-300 bg-white px-3 font-mono text-[11px] font-semibold text-primary-deep hover:bg-ivory sm:min-h-8 sm:min-w-0 sm:px-2.5 sm:text-[10.5px]"
                                    >
                                        Jeda
                                    </button>
                                @endif
                                <a
                                    href="{{ $safeSippPortalUrl }}"
                                    @if (str_starts_with($safeSippPortalUrl, 'http')) target="_blank" rel="noopener noreferrer" @endif
                                    class="inline-flex min-h-11 items-center font-bold text-primary hover:underline sm:min-h-8"
                                >
                                    Buka SIPP &nearr;
                                </a>
                            </div>
                        </div>
                    </div>

                    {{-- Tabpanel 2: Pengumuman --}}
                    <div id="home-tab-pengumuman" role="tabpanel" aria-labelledby="tab-btn-pengumuman" data-home-tabpanel="pengumuman" hidden class="pub-tab-panel flex min-h-0 min-w-0 flex-1 flex-col [&[hidden]]:hidden">
                        @if ($announcements->isEmpty())
                            <div class="flex-1 p-5 text-xs leading-relaxed text-ink-muted">
                                Belum ada pengumuman resmi yang diterbitkan.
                            </div>
                        @else
                            <div class="relative min-h-0 min-w-0 flex-1 lg:min-h-[344px]">
                                <div class="max-h-[344px] w-full overflow-x-hidden overflow-y-auto overscroll-contain lg:absolute lg:inset-0 lg:max-h-none">
                                    <ul class="divide-y divide-hairline/70 px-3 sm:px-4">
                                        @foreach ($announcements as $ann)
                                            @php $annDate = $ann->published_at ?? $ann->created_at; @endphp
                                            <li>
                                                <a href="{{ route('public.posts.show', ['slug' => $ann->slug]) }}" class="group flex min-w-0 items-center gap-3 py-3 text-xs">
                                                    <span class="flex w-12 shrink-0 flex-col items-center justify-center rounded-lg border border-amber-200 bg-amber-50 py-1.5 text-center font-mono">
                                                        <span class="text-xs leading-none font-bold text-ink">{{ $annDate?->format('d') ?? '--' }}</span>
                                                        <span class="mt-0.5 text-[9.5px] font-semibold text-amber-800 uppercase">{{ \App\Support\Tanggal::format($annDate, 'M') }}</span>
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="line-clamp-2 font-semibold text-ink group-hover:text-primary group-hover:underline">
                                                            {{ $ann->title }}
                                                        </span>
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        @endif

                        <div class="flex shrink-0 items-center justify-between gap-2 border-t border-hairline/80 bg-primary-soft px-3 py-1.5 text-xs sm:px-4 sm:py-2">
                            <a href="{{ route('public.posts', ['kategori' => 'pengumuman']) }}" class="inline-flex min-h-11 items-center font-bold text-primary-deep hover:underline sm:min-h-8">
                                Lihat Arsip Pengumuman &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Seksi 3 (v7): Akuntabilitas Kompak — Indeks Survei Layanan + SAKIP 4x2 Icon Tiles (Dark Obsidian) --}}
    <section aria-label="Indeks Survei Layanan dan Transparansi Kinerja Anggaran SAKIP" class="bg-obsidian text-white">
        <div class="mx-auto grid max-w-7xl grid-cols-1 items-center gap-7 px-4 py-10 sm:px-6 lg:grid-cols-12 lg:gap-8 lg:px-8 lg:py-11">
            {{-- Left 4 Columns: Compact Indeks Survei Layanan --}}
            <div class="pub-reveal min-w-0 rounded-2xl border border-white/15 bg-primary-deep p-5 lg:col-span-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-serif text-lg font-bold text-white">
                        Indeks Survei Layanan
                    </h2>
                    @if ($satker?->survei_periode)
                        <span class="rounded-md bg-gold px-2.5 py-0.5 font-mono text-[10.5px] font-bold text-ink">
                            {{ $satker->survei_periode }}
                        </span>
                    @endif
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2">
                    <div class="min-w-0 rounded-xl border border-white/12 bg-obsidian p-2.5">
                        <p class="font-mono text-[9.5px] font-bold text-emerald-200 uppercase">IKM / SKM</p>
                        <p class="mt-1 truncate font-serif text-base font-bold text-white sm:text-lg">
                            {{ $satker?->nilai_skm ?: 'Tersedia' }}
                        </p>
                        <p class="text-[10.5px] text-emerald-100/80">Kepuasan</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-white/12 bg-obsidian p-2.5">
                        <p class="font-mono text-[9.5px] font-bold text-emerald-200 uppercase">IPAK / SPAK</p>
                        <p class="mt-1 truncate font-serif text-base font-bold text-white sm:text-lg">
                            {{ $satker?->nilai_spak ?: 'Tersedia' }}
                        </p>
                        <p class="text-[10.5px] text-emerald-100/80">Anti Korupsi</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-white/12 bg-obsidian p-2.5">
                        <p class="font-mono text-[9.5px] font-bold text-emerald-200 uppercase">IPKL / SPKP</p>
                        <p class="mt-1 truncate font-serif text-base font-bold text-white sm:text-lg">
                            {{ $satker?->nilai_spkp ?: 'Tersedia' }}
                        </p>
                        <p class="text-[10.5px] text-emerald-100/80">Kualitas</p>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <a
                        href="{{ $safeSkmHomeUrl ?? route('public.page', ['slug' => 'layanan-publik/survei-pelayanan']) }}"
                        @if ($safeSkmHomeUrl) target="_blank" rel="noopener noreferrer" @endif
                        class="pub-btn inline-flex min-h-10 flex-1 items-center justify-center gap-1 rounded-lg bg-gold px-3 text-xs font-bold text-ink hover:opacity-95"
                    >
                        <span>Isi Survei Pelayanan</span>
                        <span aria-hidden="true">{{ $safeSkmHomeUrl ? '↗' : '→' }}</span>
                    </a>
                    <a
                        href="{{ route('public.page', ['slug' => 'layanan-publik/survei-pelayanan']) }}"
                        class="pub-btn inline-flex min-h-10 items-center justify-center rounded-lg border border-white/30 bg-white/[0.06] px-3.5 text-xs font-semibold text-white hover:border-white/60 hover:bg-white/15"
                    >
                        Laporan
                    </a>
                </div>
            </div>

            {{-- Right 8 Columns: Transparansi SAKIP (4x2 Compact Icon-Tile Grid) --}}
            <div class="min-w-0 space-y-4 lg:col-span-8">
                <div class="pub-reveal flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p class="font-mono text-[10px] font-bold tracking-wider text-amber-300 uppercase">
                            Akuntabilitas &amp; Keterbukaan Informasi
                        </p>
                        <h2 class="mt-0.5 font-serif text-xl font-bold text-white sm:text-2xl">
                            Transparansi Kinerja &amp; Anggaran (SAKIP)
                        </h2>
                    </div>
                    <a
                        href="{{ route('public.sitemap') }}"
                        class="pub-btn inline-flex min-h-10 items-center gap-1 rounded-lg border border-white/30 bg-white/[0.06] px-3.5 text-xs font-semibold text-white hover:border-gold hover:bg-white/15"
                    >
                        <span>Direktori PDF</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                <ul class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    @forelse ($transparencyPages->take(8) as $tIdx => $tPage)
                        <li class="pub-reveal" style="--stagger-delay: {{ $tIdx * 35 }}ms;">
                            <a
                                href="{{ route('public.page', ['slug' => $tPage->slug]) }}"
                                class="pub-link-card group flex h-full min-h-16 items-center gap-2.5 rounded-xl border border-white/15 bg-white/[0.07] p-3 hover:border-gold hover:bg-primary"
                            >
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary text-amber-300 transition-transform duration-200 group-hover:scale-105 group-hover:bg-obsidian" aria-hidden="true">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M8 13h8M8 17h5" />
                                    </svg>
                                </span>
                                <span class="min-w-0 flex-1 text-xs leading-snug font-bold text-white">
                                    {{ $tPage->title }}
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="col-span-full text-xs text-emerald-100">Halaman transparansi belum tersedia.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </section>

    {{-- Seksi 4 (v7): Tautan Instansi Terkait Berlogo & Strip Penutup WCAG + Sosial Media --}}
    <section aria-label="Tautan Instansi Terkait, Aksesibilitas, dan Sosial Media Resmi" class="bg-white">
        <div class="mx-auto max-w-7xl space-y-6 px-4 py-10 sm:px-6 lg:px-8 lg:py-11">
            @if ($hasTautan)
                <div>
                    <div class="pub-reveal flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-serif text-xl font-bold text-ink">
                            Tautan Instansi Terkait
                        </h2>
                        <span class="font-mono text-[10.5px] font-semibold tracking-wider text-primary uppercase">
                            Jejaring Kelembagaan
                        </span>
                    </div>

                    @php
                        $instEmblemStyles = [
                            'bg-obsidian text-gold',
                            'bg-primary text-white',
                            'bg-primary-deep text-amber-300',
                            'bg-primary-soft text-primary',
                            'bg-amber-50 text-amber-800',
                        ];
                    @endphp

                    <ul class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        @foreach ($relatedLinks as $rIdx => $relLink)
                            <li class="pub-reveal" style="--stagger-delay: {{ $rIdx * 40 }}ms;">
                                <a
                                    href="{{ $relLink['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="pub-portal-card group flex h-full items-center gap-3 rounded-xl border border-hairline bg-ivory p-3.5 hover:bg-white"
                                >
                                    @if (! empty($relLink['logo_path']))
                                        @php
                                            $relLogoImg = \App\Services\ImageOptimizerService::responsiveAttributes($relLink['logo_path'], [96], '40px', 96, 256);
                                        @endphp
                                        <span class="pub-icon-tile flex size-10 shrink-0 items-center justify-center rounded-lg border border-hairline bg-white p-1">
                                            <img
                                                src="{{ $relLogoImg['src'] }}"
                                                @if ($relLogoImg['srcset']) srcset="{{ $relLogoImg['srcset'] }}" sizes="{{ $relLogoImg['sizes'] }}" @endif
                                                alt="Logo {{ $relLink['title'] }}"
                                                width="32"
                                                height="32"
                                                loading="lazy"
                                                decoding="async"
                                                class="size-full object-contain"
                                            />
                                        </span>
                                    @else
                                        <span class="pub-icon-tile flex size-10 shrink-0 items-center justify-center rounded-lg font-mono text-[10px] font-bold uppercase {{ $instEmblemStyles[$rIdx % count($instEmblemStyles)] }}">
                                            {{ \Illuminate\Support\Str::limit($relLink['code'], 5, '') }}
                                        </span>
                                    @endif

                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-xs font-bold text-ink group-hover:text-primary">
                                            {{ $relLink['title'] }}
                                        </span>
                                        <span class="mt-0.5 block truncate font-mono text-[10px] text-ink-muted">
                                            {{ $relLink['subtitle'] !== '' ? $relLink['subtitle'] : (parse_url($relLink['url'], PHP_URL_HOST) ?: 'Portal Resmi') }} &nearr;
                                        </span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Unified Closing Strip: Portal Ramah Disabilitas WCAG 2.2 AA + Sosial Media Resmi --}}
            <div class="pub-reveal flex flex-col gap-4 rounded-2xl border border-emerald-200/80 bg-primary-soft p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-start gap-3.5 sm:items-center">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary text-white" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="4.5" r="2" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 8.5h14M12 8.5v5.5m0 0-3 6m3-6 3 6" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-serif text-base font-bold text-primary-deep">
                            Portal Ramah Disabilitas
                        </h2>
                        <p class="mt-0.5 text-xs leading-relaxed text-ink-body">
                            Tersedia pembaca suara Bahasa Indonesia (id-ID), perbesar teks hingga 200%, mode kontras tinggi, dan navigasi keyboard penuh.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 lg:shrink-0">
                    <button
                        type="button"
                        data-open-a11y
                        class="pub-btn inline-flex min-h-10 cursor-pointer items-center justify-center rounded-lg bg-primary px-4 text-xs font-bold text-white hover:bg-primary-hover"
                    >
                        Buka Widget
                    </button>
                    <a
                        href="{{ route('public.accessibility') }}"
                        class="pub-btn inline-flex min-h-10 items-center justify-center rounded-lg border border-primary bg-white px-3.5 text-xs font-bold text-primary hover:bg-ivory"
                    >
                        Panduan
                    </a>

                    @if ($socialChannels !== [])
                        <ul aria-label="Sosial Media Resmi Satuan Kerja" class="flex items-center gap-1.5 border-emerald-200 lg:border-l lg:pl-3.5">
                            @foreach ($socialChannels as $soc)
                                <li>
                                    <a
                                        href="{{ $soc['url'] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label="{{ $soc['description'] }}"
                                        title="{{ $soc['label'] }}"
                                        class="pub-btn inline-flex size-10 items-center justify-center rounded-lg border border-emerald-200 bg-white text-primary hover:border-primary hover:bg-primary hover:text-white"
                                    >
                                        @if ($soc['key'] === 'facebook')
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-8.2h2.8l.4-3.2h-3.2V7.5c0-.9.3-1.6 1.6-1.6h1.7V3.1c-.3 0-1.3-.1-2.5-.1-2.5 0-4.1 1.5-4.1 4.2v2.4H7.5v3.2h2.7V21h3.3Z" /></svg>
                                        @elseif ($soc['key'] === 'instagram')
                                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none" /></svg>
                                        @elseif ($soc['key'] === 'tiktok')
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.6 5.8A4.4 4.4 0 0 1 15.5 3h-3.1v12.4a2.6 2.6 0 1 1-1.8-2.5V9.7a5.7 5.7 0 1 0 4.9 5.7V9.2a7.4 7.4 0 0 0 4.3 1.4V7.5a4.4 4.4 0 0 1-3.2-1.7Z" /></svg>
                                        @elseif ($soc['key'] === 'youtube')
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.6 7.2a2.7 2.7 0 0 0-1.9-1.9C18 4.8 12 4.8 12 4.8s-6 0-7.7.5a2.7 2.7 0 0 0-1.9 1.9C2 8.9 2 12 2 12s0 3.1.4 4.8a2.7 2.7 0 0 0 1.9 1.9c1.7.5 7.7.5 7.7.5s6 0 7.7-.5a2.7 2.7 0 0 0 1.9-1.9c.4-1.7.4-4.8.4-4.8s0-3.1-.4-4.8ZM10 15.2V8.8l5.3 3.2-5.3 3.2Z" /></svg>
                                        @else
                                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.2 3h3l-6.6 7.5L22.4 21h-6.1l-4.8-6.3L6 21H3l7.1-8.1L2.6 3h6.2l4.3 5.7L18.2 3Zm-1.1 16.2h1.7L7.9 4.7H6.1l11 14.5Z" /></svg>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </section>
</x-layouts.public>
