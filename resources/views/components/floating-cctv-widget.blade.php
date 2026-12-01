@props(['satker' => null])

@php
    $safeCctvUrl = \App\Support\SafeHtml::cleanUrl($satker?->cctv_aco_url);
    $probe = app(\App\Services\CctvEmbedProbeService::class);
    $safeStreamUrl = $probe->normalizeEmbedUrl($satker?->cctv_stream_url);
    $cctvLabel = trim((string) ($satker?->cctv_aco_label ?? '')) ?: 'Access CCTV Online (ACO)';

    $primaryExternalUrl = $safeCctvUrl ?? $safeStreamUrl;
    $inlineEmbedUrl = $safeStreamUrl ?? ((bool) ($satker?->cctv_aco_embeddable ?? false) ? $safeCctvUrl : null);
    $canInlineEmbed = $inlineEmbedUrl !== null;
@endphp

@if ($primaryExternalUrl !== null)
    <div
        data-cctv-widget
        data-cctv-url="{{ $primaryExternalUrl }}"
        data-cctv-embed-url="{{ $inlineEmbedUrl ?? '' }}"
        data-cctv-embeddable="{{ $canInlineEmbed ? '1' : '0' }}"
        class="fixed right-4 bottom-20 z-40 sm:right-6 lg:bottom-6"
    >
        {{-- Sticky Floating CCTV Pill (Mirrors Accessibility button on bottom-left; always anchored on bottom-right) --}}
        <button
            id="cctv-toggle-btn"
            type="button"
            data-cctv-toggle
            aria-expanded="false"
            aria-controls="cctv-floating-panel"
            aria-label="Buka pemantauan {{ $cctvLabel }}"
            title="{{ $cctvLabel }}"
            class="pub-btn inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border-2 border-white bg-obsidian px-4 py-2.5 text-xs font-bold text-white shadow-lg hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold"
        >
            <span class="pub-live-pulse relative inline-flex size-2 shrink-0 items-center justify-center" aria-hidden="true">
                <span class="pub-live-ring absolute inline-flex size-full rounded-full bg-emerald-400"></span>
                <span class="relative inline-flex size-2 rounded-full bg-emerald-400"></span>
            </span>
            <svg class="size-4 shrink-0 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 8.5 14.5 5l3 6.5-11.5 3.5L3 8.5Z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="m17.5 11.5 3.5-1.1v3.2l-3.5-1.1" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.5V19h4.5" />
            </svg>
            <span class="whitespace-nowrap">CCTV</span>
        </button>

        {{-- Expanded Draggable Floating Mini-Player / Smart Popup Launcher Card --}}
        <section
            id="cctv-floating-panel"
            data-cctv-panel
            role="dialog"
            aria-modal="false"
            aria-labelledby="cctv-floating-title"
            hidden
            class="w-[344px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-white/20 bg-obsidian text-white shadow-[0_24px_56px_-14px_rgba(2,44,32,0.65)]"
        >
            {{-- Draggable Header Bar --}}
            <div
                data-cctv-drag-handle
                tabindex="0"
                role="group"
                aria-label="Bilah seret pemutar CCTV. Gunakan tetikus atau tombol panah untuk memindahkan posisi."
                class="flex cursor-grab items-center justify-between gap-2 border-b border-white/12 bg-primary-deep px-3 py-2.5 select-none active:cursor-grabbing focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-gold"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <svg class="size-3.5 shrink-0 text-emerald-200/75" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <circle cx="9" cy="6" r="1.5" />
                        <circle cx="15" cy="6" r="1.5" />
                        <circle cx="9" cy="12" r="1.5" />
                        <circle cx="15" cy="12" r="1.5" />
                        <circle cx="9" cy="18" r="1.5" />
                        <circle cx="15" cy="18" r="1.5" />
                    </svg>
                    <span class="size-2 shrink-0 rounded-full bg-emerald-400" data-cctv-status-dot aria-hidden="true"></span>
                    <h2 id="cctv-floating-title" class="truncate text-xs font-bold text-white">
                        {{ $cctvLabel }}
                    </h2>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        data-cctv-minimize
                        aria-label="Perkecil panel CCTV"
                        title="Perkecil"
                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md bg-white/10 text-white transition-colors hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-gold"
                    >
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" d="M5 12h14" />
                        </svg>
                    </button>
                    <a
                        href="{{ $primaryExternalUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Buka {{ $cctvLabel }} di tab baru"
                        title="Buka di tab baru"
                        class="inline-flex size-8 items-center justify-center rounded-md bg-white/10 text-white transition-colors hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-gold"
                    >
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                        </svg>
                    </a>
                    <button
                        type="button"
                        data-cctv-close
                        aria-label="Tutup pemutar CCTV"
                        title="Tutup"
                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md bg-white/10 text-white transition-colors hover:bg-red-500/80 focus-visible:outline-2 focus-visible:outline-gold"
                    >
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                            <path stroke-linecap="round" d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            @if ($canInlineEmbed)
                {{-- Inline Stream / Embed Stage (Only rendered when target allows embedding or satker stream is set) --}}
                <div data-cctv-stage class="relative aspect-[16/9] w-full bg-[#011811]">
                    <div
                        data-cctv-loading
                        class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2.5 bg-[#011811] px-5 text-center"
                    >
                        <span class="size-7 animate-spin rounded-full border-2 border-amber-300/30 border-t-amber-300" aria-hidden="true"></span>
                        <p class="text-xs font-medium text-emerald-100">Menghubungkan ke siaran CCTV...</p>
                        <a
                            href="{{ $primaryExternalUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="text-[11px] font-bold text-amber-300 underline-offset-2 hover:underline"
                        >
                            Buka langsung di tab baru &nearr;
                        </a>
                    </div>

                    <iframe
                        data-cctv-iframe
                        title="{{ $cctvLabel }}"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        allow="autoplay; fullscreen"
                        class="h-full w-full border-0"
                    ></iframe>
                </div>
            @endif

            {{-- Smart Popup / Direct Launch Card (Default for non-embeddable hosts like cctv.badilag.net, never shows broken iframe) --}}
            <div data-cctv-fallback @if ($canInlineEmbed) hidden @endif class="space-y-3 bg-obsidian p-4">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-primary-deep text-amber-300" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 8.5 14.5 5l3 6.5-11.5 3.5L3 8.5Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="m17.5 11.5 3.5-1.1v3.2l-3.5-1.1" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.5V19h4.5" />
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-white">Siaran Langsung Portal ACO Badilag</p>
                        <p class="mt-1 text-[11.5px] leading-relaxed text-emerald-100/90" data-cctv-fallback-text>
                            Portal ACO melindungi siaran dengan kebijakan keamanan jendela penuh. Klik tombol di bawah untuk memantau melalui jendela mini melayang atau tab resmi.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        data-cctv-popup
                        class="pub-btn hidden min-h-10 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-gold px-3 text-xs font-bold text-ink hover:opacity-95 sm:inline-flex"
                    >
                        <span>Jendela Mini Melayang</span>
                    </button>
                    <a
                        href="{{ $primaryExternalUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        @class([
                            'pub-btn inline-flex min-h-10 flex-1 items-center justify-center gap-1.5 rounded-lg px-3 text-xs font-bold',
                            'bg-gold text-ink hover:opacity-95 sm:border sm:border-white/25 sm:bg-white/10 sm:text-white sm:hover:bg-white/20',
                        ])
                    >
                        <span>Buka Portal ACO</span>
                        <span aria-hidden="true">&nearr;</span>
                    </a>
                    @if ($canInlineEmbed)
                        <button
                            type="button"
                            data-cctv-retry
                            class="pub-btn inline-flex min-h-10 cursor-pointer items-center justify-center rounded-lg border border-white/25 bg-white/10 px-3 text-xs font-semibold text-white hover:bg-white/20"
                        >
                            Coba Embed
                        </button>
                    @endif
                </div>
            </div>

            {{-- Bottom Status Bar --}}
            <div class="flex items-center justify-between gap-2 border-t border-white/10 bg-primary-deep px-3 py-2 text-[11px]">
                @if ($canInlineEmbed)
                    <button
                        type="button"
                        data-cctv-toggle-fallback
                        class="cursor-pointer font-medium text-emerald-100/85 underline-offset-2 hover:text-white hover:underline"
                    >
                        Siaran tidak tampil?
                    </button>
                @else
                    <span class="text-emerald-100/80">Seret bilah atas untuk pindah posisi</span>
                @endif
                <a
                    href="{{ $primaryExternalUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 font-bold text-amber-300 hover:underline"
                >
                    <span>Portal ACO</span>
                    <span aria-hidden="true">&nearr;</span>
                </a>
            </div>
        </section>
    </div>
@endif
