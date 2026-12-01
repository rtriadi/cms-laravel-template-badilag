@php
    $items = is_array($sippSchedules['items'] ?? null) ? $sippSchedules['items'] : [];
    $isStale = (bool) ($sippSchedules['stale'] ?? false);
    $pagination = is_array($sippSchedules['pagination'] ?? null) ? $sippSchedules['pagination'] : [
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
    $badgeText = $pagination['has_exact_total']
        ? 'Jadwal Sidang SIPP ('.$pagination['total_in_batch'].' agenda)'
        : 'Jadwal Sidang SIPP (Menampilkan '.$pagination['from'].'-'.$pagination['to'].')';
@endphp

<div class="space-y-4">
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1.5 rounded-md bg-primary-soft px-2.5 py-1 font-semibold text-primary-deep">
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                {{ $badgeText }}
            </span>
            @if ($pagination['from'] > 0 && $pagination['has_exact_total'] && $pagination['total_in_batch'] > $pagination['per_page'])
                <span class="font-mono text-[11px] font-medium text-ink-muted">
                    Baris {{ $pagination['from'] }}-{{ $pagination['to'] }}
                </span>
            @endif
            @if ($isStale)
                <span class="rounded-md border border-amber-300 bg-amber-50 px-2 py-0.5 font-mono text-[10.5px] font-semibold text-amber-900">
                    Salinan Cache
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs md:justify-end">
            <a
                href="{{ request()->fullUrlWithQuery(['fallback' => 1]) }}"
                class="pub-btn inline-flex min-h-10 items-center whitespace-nowrap rounded-lg border border-primary bg-white px-3 font-semibold text-primary hover:bg-primary-soft"
            >
                Data Cadangan Lokal
            </a>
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

    <!-- Search Form Across All Cached Hearings (10 per page) -->
    <form method="GET" action="{{ request()->url() }}" role="search" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <label for="sipp-jadwal-search" class="sr-only">Cari nomor perkara, ruang sidang, atau agenda</label>
        <input
            id="sipp-jadwal-search"
            type="search"
            name="sipp_q"
            value="{{ $queryStr }}"
            placeholder="Saring nomor perkara, ruang sidang, atau agenda..."
            class="min-h-11 min-w-0 flex-1 rounded-lg border border-[#768780] bg-white px-3.5 text-sm text-ink placeholder:text-ink-muted focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none"
        >
        <div class="flex items-center gap-2">
            <button
                type="submit"
                class="pub-btn inline-flex min-h-11 cursor-pointer items-center rounded-lg bg-primary px-4 text-xs font-bold text-white hover:bg-primary-hover"
            >
                Saring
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
                        <th scope="col" class="px-3.5 py-3 font-semibold">Tanggal Sidang</th>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Nomor Perkara</th>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Ruangan</th>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Agenda</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-hairline">
                    @foreach ($items as $item)
                        <tr class="hover:bg-primary-soft/35">
                            <td class="px-3.5 py-3 align-top font-mono text-[11.5px] whitespace-nowrap text-ink-body">
                                {{ $item['tanggal_sidang'] }}
                            </td>
                            <td class="px-3.5 py-3 align-top whitespace-nowrap">
                                <span class="font-mono font-bold text-ink">{{ $item['nomor_perkara'] }}</span>
                                @if (! empty($item['sidang_keliling']))
                                    <span class="ml-1.5 inline-block rounded bg-gold px-1.5 py-0.5 font-mono text-[10px] font-bold text-ink uppercase">
                                        Sidang Keliling
                                    </span>
                                @endif
                            </td>
                            <td class="px-3.5 py-3 align-top whitespace-nowrap text-ink-body">
                                <span class="inline-block rounded-md border border-hairline bg-ivory px-2.5 py-0.5 font-mono text-[11px] font-medium text-ink">
                                    {{ $item['ruang_sidang'] ?: '-' }}
                                </span>
                            </td>
                            <td class="px-3.5 py-3 align-top leading-relaxed text-ink-body">
                                {{ $item['agenda'] ?: 'Persidangan Sesuai Jadwal' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Mobile Stacked Cards -->
        <div class="space-y-2.5 md:hidden">
            @foreach ($items as $item)
                <article class="rounded-xl border border-hairline bg-white p-3.5 shadow-2xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-[11px] font-semibold text-primary">{{ $item['tanggal_sidang'] }}</span>
                        @if ($item['ruang_sidang'] !== '')
                            <span class="rounded-md border border-hairline bg-ivory px-2 py-0.5 font-mono text-[10.5px] font-medium text-ink">
                                {{ $item['ruang_sidang'] }}
                            </span>
                        @endif
                    </div>
                    <p class="mt-1.5 font-mono text-sm font-bold text-ink">{{ $item['nomor_perkara'] }}</p>
                    <p class="mt-1 text-xs leading-relaxed text-ink-body">{{ $item['agenda'] ?: 'Persidangan Sesuai Jadwal' }}</p>
                    @if (! empty($item['sidang_keliling']))
                        <div class="mt-2 border-t border-hairline/70 pt-2">
                            <span class="rounded bg-gold px-2 py-0.5 font-mono text-[10px] font-bold text-ink uppercase">
                                Sidang Keliling
                            </span>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        @if ($pagination['has_prev'] || $pagination['has_next'] || count($pagination['page_numbers']) > 1)
            <nav aria-label="Navigasi halaman jadwal sidang" class="flex flex-wrap items-center justify-between gap-3 border-t border-hairline pt-3 text-xs">
                <p class="font-mono text-[11px] text-ink-muted">
                    Menampilkan {{ $pagination['from'] }}-{{ $pagination['to'] }}@if ($pagination['has_exact_total']) dari {{ $pagination['total_in_batch'] }} agenda @endif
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
                {{ $queryStr !== '' ? 'Tidak ada jadwal persidangan yang cocok dengan kata kunci "'.$queryStr.'".' : 'Belum ada agenda persidangan yang terdaftar pada halaman SIPP ini.' }}
            </p>
            <p class="mt-1 text-xs text-ink-muted">Gunakan tombol Buka SIPP Asli atau Data Cadangan Lokal di atas bila diperlukan.</p>
        </div>
    @endif
</div>
