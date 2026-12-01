@php
    $items = is_array($sippCases['items'] ?? null) ? $sippCases['items'] : [];
    $isStale = (bool) ($sippCases['stale'] ?? false);
    $pagination = is_array($sippCases['pagination'] ?? null) ? $sippCases['pagination'] : [
        'page' => (int) ($sippPage ?? 1),
        'per_page' => 10,
        'total_in_batch' => count($items),
        'has_exact_total' => true,
        'from' => count($items) > 0 ? 1 : 0,
        'to' => count($items),
        'has_prev' => false,
        'has_next' => false,
        'page_numbers' => [1],
    ];
    $currentPage = (int) $pagination['page'];
    $queryStr = trim((string) ($sippQuery ?? ''));
    $badgeText = $pagination['from'] > 0
        ? ($pagination['has_exact_total']
            ? 'Penelusuran Perkara SIPP ('.$pagination['total_in_batch'].' perkara ditampilkan)'
            : 'Penelusuran Perkara SIPP (Perkara '.$pagination['from'].'-'.$pagination['to'].')')
        : 'Penelusuran Perkara SIPP (0 perkara ditampilkan)';
@endphp

<div class="space-y-4">
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1.5 rounded-md bg-primary-soft px-2.5 py-1 font-semibold text-primary-deep">
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                {{ $badgeText }}
            </span>
            @if ($isStale)
                <span class="rounded-md border border-amber-300 bg-amber-50 px-2 py-0.5 font-mono text-[10.5px] font-semibold text-amber-900">
                    Salinan Cache
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs md:justify-end">
            <a
                href="{{ $embedUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="pub-btn inline-flex min-h-10 items-center whitespace-nowrap rounded-lg bg-primary px-3 font-semibold text-white hover:bg-primary-hover"
            >
                Buka SIPP Asli &nearr;
            </a>
        </div>
    </div>

    <!-- Server-Side Case Search Form -->
    <form method="GET" action="{{ request()->url() }}" role="search" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <label for="sipp-case-search" class="sr-only">Cari nomor perkara atau klasifikasi di SIPP</label>
        <input
            id="sipp-case-search"
            type="search"
            name="sipp_q"
            value="{{ $queryStr }}"
            placeholder="Cari nomor perkara (contoh: 670/Pdt.G/2026) atau klasifikasi..."
            class="min-h-11 min-w-0 flex-1 rounded-lg border border-[#768780] bg-white px-3.5 text-sm text-ink placeholder:text-ink-muted focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"
        >
        <div class="flex items-center gap-2">
            <button
                type="submit"
                class="pub-btn inline-flex min-h-11 cursor-pointer items-center rounded-lg bg-primary px-4 text-xs font-bold text-white hover:bg-primary-hover"
            >
                Cari di SIPP
            </button>
            @if ($queryStr !== '')
                <a
                    href="{{ request()->url() }}"
                    class="pub-btn inline-flex min-h-11 items-center rounded-lg border border-hairline bg-white px-3 text-xs font-semibold text-ink hover:bg-mist"
                >
                    Reset
                </a>
            @endif
        </div>
    </form>

    @if ($items !== [])
        <!-- Desktop Table -->
        <div class="hidden overflow-x-auto rounded-xl border border-hairline bg-white shadow-2xs md:block">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="bg-primary text-white">
                    <tr>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Nomor &amp; Register</th>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Klasifikasi &amp; Pihak</th>
                        <th scope="col" class="px-3.5 py-3 text-right font-semibold">Status &amp; Durasi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-hairline">
                    @foreach ($items as $case)
                        @php
                            $statusLower = mb_strtolower($case['status_perkara']);
                            $isDone = str_contains($statusLower, 'putus') || str_contains($statusLower, 'minutasi') || str_contains($statusLower, 'selesai');
                        @endphp
                        <tr class="hover:bg-primary-soft/35">
                            <td class="px-3.5 py-3 align-top whitespace-nowrap">
                                <p class="font-mono font-bold text-ink">{{ $case['nomor_perkara'] }}</p>
                                <p class="mt-0.5 font-mono text-[11px] text-ink-muted">{{ $case['tanggal_register'] }}</p>
                            </td>
                            <td class="px-3.5 py-3 align-top">
                                <p class="font-semibold text-primary-deep">{{ $case['klasifikasi'] }}</p>
                                @if ($case['para_pihak'] !== '')
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-ink-muted">{{ $case['para_pihak'] }}</p>
                                @endif
                            </td>
                            <td class="px-3.5 py-3 text-right align-top whitespace-nowrap">
                                <span @class([
                                    'inline-block rounded-md px-2.5 py-0.5 text-[11px] font-semibold',
                                    'bg-primary-soft text-primary-deep' => $isDone,
                                    'border border-amber-200 bg-amber-50 text-amber-900' => ! $isDone,
                                ])>
                                    {{ $case['status_perkara'] ?: 'Dalam Proses' }}
                                </span>
                                @if ($case['lama_proses'] !== '')
                                    <p class="mt-1 font-mono text-[11px] text-ink-muted">{{ $case['lama_proses'] }}</p>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="space-y-2.5 md:hidden">
            @foreach ($items as $case)
                @php
                    $statusLower = mb_strtolower($case['status_perkara']);
                    $isDone = str_contains($statusLower, 'putus') || str_contains($statusLower, 'minutasi') || str_contains($statusLower, 'selesai');
                @endphp
                <article class="rounded-xl border border-hairline bg-white p-3.5 shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-sm font-bold text-ink">{{ $case['nomor_perkara'] }}</span>
                        <span class="font-mono text-[11px] text-ink-muted">{{ $case['tanggal_register'] }}</span>
                    </div>
                    <p class="mt-1 text-xs font-semibold text-primary-deep">{{ $case['klasifikasi'] }}</p>
                    @if ($case['para_pihak'] !== '')
                        <p class="mt-1 text-[11.5px] leading-relaxed text-ink-muted">{{ $case['para_pihak'] }}</p>
                    @endif
                    <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-hairline/70 pt-2">
                        <span @class([
                            'inline-block rounded-md px-2 py-0.5 text-[11px] font-semibold',
                            'bg-primary-soft text-primary-deep' => $isDone,
                            'border border-amber-200 bg-amber-50 text-amber-900' => ! $isDone,
                        ])>
                            {{ $case['status_perkara'] ?: 'Dalam Proses' }}
                        </span>
                        @if ($case['lama_proses'] !== '')
                            <span class="font-mono text-[11px] text-ink-muted">{{ $case['lama_proses'] }}</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        @if ($pagination['has_prev'] || $pagination['has_next'] || count($pagination['page_numbers']) > 1)
            <nav aria-label="Navigasi halaman daftar perkara" class="flex flex-wrap items-center justify-between gap-3 border-t border-hairline pt-3 text-xs">
                <p class="font-mono text-[11px] text-ink-muted">
                    Menampilkan perkara {{ $pagination['from'] }}-{{ $pagination['to'] }} (10 per halaman)
                </p>

                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($pagination['has_prev'])
                        <a
                            href="{{ request()->fullUrlWithQuery(['sipp_page' => $currentPage - 1, 'sipp_q' => $queryStr !== '' ? $queryStr : null]) }}"
                            class="pub-btn inline-flex min-h-9 items-center rounded-lg border border-hairline bg-white px-3 font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary"
                        >
                            &larr; Sebelumnya
                        </a>
                    @endif

                    @foreach ($pagination['page_numbers'] as $pNum)
                        <a
                            href="{{ request()->fullUrlWithQuery(['sipp_page' => $pNum, 'sipp_q' => $queryStr !== '' ? $queryStr : null]) }}"
                            @if ((int) $pNum === $currentPage) aria-current="page" @endif
                            @class([
                                'inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg px-2.5 font-mono font-bold',
                                'bg-primary text-white shadow-2xs' => (int) $pNum === $currentPage,
                                'border border-hairline bg-white text-ink hover:border-primary hover:bg-primary-soft hover:text-primary' => (int) $pNum !== $currentPage,
                            ])
                        >
                            {{ $pNum }}
                        </a>
                    @endforeach

                    @if ($pagination['has_next'])
                        <a
                            href="{{ request()->fullUrlWithQuery(['sipp_page' => $currentPage + 1, 'sipp_q' => $queryStr !== '' ? $queryStr : null]) }}"
                            class="pub-btn inline-flex min-h-9 items-center rounded-lg border border-hairline bg-white px-3 font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary"
                        >
                            Berikutnya &rarr;
                        </a>
                    @endif
                </div>
            </nav>
        @endif
    @else
        <div class="rounded-xl border border-hairline bg-white p-8 text-center">
            <p class="text-sm font-semibold text-ink">
                {{ $queryStr !== '' ? 'Tidak ditemukan perkara yang cocok dengan kata kunci "'.$queryStr.'".' : 'Belum ada data perkara yang ditampilkan dari SIPP.' }}
            </p>
            <p class="mt-1 text-xs text-ink-muted">Anda juga dapat melakukan penelusuran lanjutan langsung melalui portal SIPP resmi.</p>
        </div>
    @endif
</div>
