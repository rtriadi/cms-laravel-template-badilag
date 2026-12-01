@php
    $monthNames = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $year = (int) ($sippStats['year'] ?? date('Y'));
    $month = (int) ($sippStats['month'] ?? date('n'));
    $availableYears = is_array($sippStats['available_years'] ?? null) ? $sippStats['available_years'] : [$year];
    $totals = is_array($sippStats['totals'] ?? null) ? $sippStats['totals'] : [
        'sisa_lalu' => 0, 'masuk' => 0, 'putus' => 0, 'minutasi' => 0, 'belum_minutasi' => 0, 'sisa' => 0, 'rasio_putus' => 0.0,
    ];
    $rows = is_array($sippStats['rows'] ?? null) ? $sippStats['rows'] : [];
    $isStale = (bool) ($sippStats['stale'] ?? false);

    $activeRows = array_values(array_filter(
        $rows,
        static fn (array $r): bool => ($r['sisa_lalu'] + $r['masuk'] + $r['putus'] + $r['sisa']) > 0
    ));
    $zeroRows = array_values(array_filter(
        $rows,
        static fn (array $r): bool => ($r['sisa_lalu'] + $r['masuk'] + $r['putus'] + $r['sisa']) === 0
    ));

    $topChartRows = $activeRows;
    usort($topChartRows, static fn (array $a, array $b): int => ($b['sisa_lalu'] + $b['masuk']) <=> ($a['sisa_lalu'] + $a['masuk']));
    $topChartRows = array_slice($topChartRows, 0, 6);
    $maxBeban = max(1, ...array_map(static fn (array $r): int => max(1, $r['sisa_lalu'] + $r['masuk']), $topChartRows ?: [['sisa_lalu' => 1, 'masuk' => 0]]));
@endphp

<div class="space-y-4">
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1.5 rounded-md bg-primary-soft px-2.5 py-1 font-semibold text-primary-deep">
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                Statistik SIPP: {{ $monthNames[$month] ?? $month }} {{ $year }}
            </span>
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

    <!-- Period Filter Form -->
    <form method="GET" action="{{ request()->url() }}" class="flex flex-wrap items-end gap-2.5 rounded-xl border border-hairline bg-white p-3.5 text-xs">
        <div class="min-w-[140px] flex-1 sm:flex-none">
            <label for="sipp-stat-bulan" class="block font-semibold text-ink">Bulan</label>
            <select
                id="sipp-stat-bulan"
                name="sipp_bulan"
                class="mt-1 min-h-10 w-full rounded-lg border border-[#768780] bg-white px-3 text-xs text-ink focus:border-primary focus:outline-none"
            >
                @foreach ($monthNames as $mNum => $mLabel)
                    <option value="{{ $mNum }}" @selected($mNum === $month)>{{ $mLabel }}</option>
                @endforeach
            </select>
        </div>

        <div class="min-w-[110px] flex-1 sm:flex-none">
            <label for="sipp-stat-tahun" class="block font-semibold text-ink">Tahun</label>
            <select
                id="sipp-stat-tahun"
                name="sipp_tahun"
                class="mt-1 min-h-10 w-full rounded-lg border border-[#768780] bg-white px-3 font-mono text-xs text-ink focus:border-primary focus:outline-none"
            >
                @foreach ($availableYears as $yr)
                    <option value="{{ $yr }}" @selected((int) $yr === $year)>{{ $yr }}</option>
                @endforeach
            </select>
        </div>

        <button
            type="submit"
            class="pub-btn inline-flex min-h-10 cursor-pointer items-center rounded-lg bg-primary px-4 font-semibold text-white hover:bg-primary-hover"
        >
            Tampilkan Periode
        </button>
    </form>

    <!-- 4 KPI Cards -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="rounded-xl border border-hairline bg-white p-3.5 shadow-2xs">
            <p class="font-mono text-[10px] font-bold tracking-wider text-ink-muted uppercase">Sisa Bulan Lalu</p>
            <p class="mt-1 font-serif text-2xl font-bold text-ink tabular-nums">{{ number_format($totals['sisa_lalu']) }}</p>
            <p class="mt-0.5 text-[11px] text-ink-muted">Beban awal bulan</p>
        </div>
        <div class="rounded-xl border border-hairline bg-white p-3.5 shadow-2xs">
            <p class="font-mono text-[10px] font-bold tracking-wider text-primary uppercase">Perkara Masuk</p>
            <p class="mt-1 font-serif text-2xl font-bold text-primary tabular-nums">{{ number_format($totals['masuk']) }}</p>
            <p class="mt-0.5 text-[11px] text-ink-muted">Registrasi bulan ini</p>
        </div>
        <div class="rounded-xl border border-hairline bg-white p-3.5 shadow-2xs">
            <p class="font-mono text-[10px] font-bold tracking-wider text-primary-deep uppercase">Perkara Putus</p>
            <p class="mt-1 font-serif text-2xl font-bold text-primary-deep tabular-nums">{{ number_format($totals['putus']) }}</p>
            <p class="mt-0.5 text-[11px] text-ink-muted">Minutasi: {{ number_format($totals['minutasi']) }}</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-primary-soft p-3.5 shadow-2xs">
            <p class="font-mono text-[10px] font-bold tracking-wider text-primary-deep uppercase">Rasio Putus</p>
            <p class="mt-1 font-serif text-2xl font-bold text-primary-deep tabular-nums">{{ number_format($totals['rasio_putus'], 1) }}%</p>
            <p class="mt-0.5 text-[11px] font-medium text-primary">Sisa perkara: {{ number_format($totals['sisa']) }}</p>
        </div>
    </div>

    <!-- Lightweight Proportional Bar Visual (Top Active Classifications) -->
    @if ($topChartRows !== [])
        <div class="rounded-xl border border-hairline bg-white p-4 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-hairline/70 pb-2.5">
                <h3 class="font-serif text-sm font-bold text-ink">Sebaran Klasifikasi Perkara Terbanyak</h3>
                <span class="font-mono text-[11px] text-ink-muted">Beban (Sisa Lalu + Masuk) vs Putus</span>
            </div>
            <div class="mt-3 space-y-2.5">
                @foreach ($topChartRows as $barRow)
                    @php
                        $beban = $barRow['sisa_lalu'] + $barRow['masuk'];
                        $bebanPct = min(100, max(3, (int) round(($beban / $maxBeban) * 100)));
                        $putusPct = $beban > 0 ? min(100, (int) round(($barRow['putus'] / $beban) * 100)) : 0;
                    @endphp
                    <div class="space-y-1 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-semibold text-ink">{{ $barRow['klasifikasi'] }}</span>
                            <span class="shrink-0 font-mono text-[11px] text-ink-muted tabular-nums">
                                Beban {{ number_format($beban) }} &middot; Putus <strong class="text-primary">{{ number_format($barRow['putus']) }}</strong>
                            </span>
                        </div>
                        <div class="h-2.5 w-full overflow-hidden rounded-full bg-mist" role="img" aria-label="{{ $barRow['klasifikasi'] }}: beban {{ $beban }}, putus {{ $barRow['putus'] }}">
                            <div class="h-full overflow-hidden rounded-full bg-emerald-200" style="width: {{ $bebanPct }}%">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $putusPct }}%"></div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Classification Detail Table -->
    @if ($activeRows === [] && $zeroRows === [])
        <div class="rounded-xl border border-hairline bg-white p-8 text-center text-sm text-ink-muted">
            Belum ada rincian klasifikasi perkara pada periode {{ $monthNames[$month] ?? $month }} {{ $year }}.
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-hairline bg-white shadow-2xs">
            <table class="w-full border-collapse text-left text-xs">
                <thead class="bg-primary text-white">
                    <tr>
                        <th scope="col" class="px-3.5 py-3 font-semibold">Klasifikasi Perkara</th>
                        <th scope="col" class="px-2.5 py-3 text-right font-semibold">Sisa Lalu</th>
                        <th scope="col" class="px-2.5 py-3 text-right font-semibold">Masuk</th>
                        <th scope="col" class="px-2.5 py-3 text-right font-semibold">Putus</th>
                        <th scope="col" class="px-2.5 py-3 text-right font-semibold">Minutasi</th>
                        <th scope="col" class="px-2.5 py-3 text-right font-semibold">Sisa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-hairline">
                    @foreach ($activeRows as $row)
                        <tr class="hover:bg-primary-soft/30">
                            <td class="px-3.5 py-2.5 font-medium text-ink">{{ $row['klasifikasi'] }}</td>
                            <td class="px-2.5 py-2.5 text-right font-mono tabular-nums text-ink-body">{{ number_format($row['sisa_lalu']) }}</td>
                            <td class="px-2.5 py-2.5 text-right font-mono tabular-nums text-ink">{{ number_format($row['masuk']) }}</td>
                            <td class="px-2.5 py-2.5 text-right font-mono font-semibold tabular-nums text-primary">{{ number_format($row['putus']) }}</td>
                            <td class="px-2.5 py-2.5 text-right font-mono tabular-nums text-ink-body">{{ number_format($row['minutasi']) }}</td>
                            <td class="px-2.5 py-2.5 text-right font-mono font-semibold tabular-nums text-ink">{{ number_format($row['sisa']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-primary/25 bg-primary-soft/70 font-bold text-primary-deep">
                    <tr>
                        <td class="px-3.5 py-3">Total Periode {{ $monthNames[$month] ?? $month }} {{ $year }}</td>
                        <td class="px-2.5 py-3 text-right font-mono tabular-nums">{{ number_format($totals['sisa_lalu']) }}</td>
                        <td class="px-2.5 py-3 text-right font-mono tabular-nums">{{ number_format($totals['masuk']) }}</td>
                        <td class="px-2.5 py-3 text-right font-mono tabular-nums">{{ number_format($totals['putus']) }}</td>
                        <td class="px-2.5 py-3 text-right font-mono tabular-nums">{{ number_format($totals['minutasi']) }}</td>
                        <td class="px-2.5 py-3 text-right font-mono tabular-nums">{{ number_format($totals['sisa']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($zeroRows !== [])
            <details class="rounded-xl border border-hairline bg-white px-4 py-3 text-xs">
                <summary class="cursor-pointer font-semibold text-primary hover:underline">
                    Lihat {{ count($zeroRows) }} klasifikasi perkara lainnya tanpa catatan pada periode ini (0)
                </summary>
                <ul class="mt-2.5 flex flex-wrap gap-1.5 border-t border-hairline/70 pt-2.5">
                    @foreach ($zeroRows as $zRow)
                        <li class="rounded-md border border-hairline bg-mist px-2.5 py-1 text-[11px] text-ink-muted">
                            {{ $zRow['klasifikasi'] }}
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</div>

