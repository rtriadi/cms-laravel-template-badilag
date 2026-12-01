@php
    $sipetaView = is_array($block['sipeta_native_view'] ?? null) ? $block['sipeta_native_view'] : null;
    $sippCases = is_array($block['sipp_native_cases'] ?? null) ? $block['sipp_native_cases'] : null;
@endphp

@if ($sippCases !== null)
    <div class="space-y-4 rounded-xl border border-hairline bg-mist p-3.5 sm:p-5">
        @if (! empty($block['description']))
            <div class="prose max-w-none text-sm leading-relaxed text-ink-body">
                {!! \App\Support\SafeHtml::cleanBody($block['description']) !!}
            </div>
        @endif

        @include('public.blocks.partials.sipp-perkara', [
            'block' => $block,
            'sippCases' => $sippCases,
            'embedUrl' => $block['resolved_portal_url'] ?? '',
            'sippPage' => $block['sipp_page'] ?? 1,
            'sippQuery' => $block['sipp_q'] ?? '',
        ])
    </div>
@elseif ($sipetaView !== null)
    @php
        $def = $sipetaView['definition'];
        $report = $sipetaView['report'];
        $items = is_array($report['items'] ?? null) ? $report['items'] : [];
        $selectedYear = (int) $sipetaView['year'];
        $selectedMonth = $sipetaView['month'];
        $selectedSemester = $sipetaView['semester'];
        $availableYears = is_array($sipetaView['available_years'] ?? null) ? $sipetaView['available_years'] : [$selectedYear];
        $isStale = (bool) ($report['stale'] ?? false);
    @endphp

    <div class="space-y-4 rounded-xl border border-hairline bg-mist p-4 sm:p-5">
        @if (! empty($block['description']))
            <div class="prose max-w-none text-sm leading-relaxed text-ink-body">
                {!! \App\Support\SafeHtml::cleanBody($block['description']) !!}
            </div>
        @endif

        <!-- Top Status & Direct Portal Button -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-md bg-primary-soft px-2.5 py-1 font-semibold text-primary-deep">
                    <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                    {{ $def['tag'] }} ({{ count($items) }} dokumen)
                </span>
                @if ($isStale)
                    <span class="rounded-md border border-amber-300 bg-amber-50 px-2 py-0.5 font-mono text-[10.5px] font-semibold text-amber-900">
                        Salinan Cache
                    </span>
                @endif
            </div>

            @if (! empty($block['resolved_portal_url']))
                <a
                    href="{{ $block['resolved_portal_url'] }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="pub-btn inline-flex min-h-10 shrink-0 items-center justify-center rounded-lg border border-primary bg-white px-3.5 text-xs font-semibold text-primary hover:bg-primary-soft"
                >
                    Buka Portal SIPETA &nearr;
                </a>
            @endif
        </div>

        <!-- Period Filter Form -->
        <form method="GET" action="{{ request()->url() }}" class="flex flex-wrap items-end gap-2.5 rounded-xl border border-hairline bg-white p-3.5 text-xs">
            <div class="min-w-[110px] flex-1 sm:flex-none">
                <label for="sipeta-tahun-{{ $def['info_id'] }}" class="block font-semibold text-ink">Tahun</label>
                <select
                    id="sipeta-tahun-{{ $def['info_id'] }}"
                    name="sipeta_tahun"
                    class="mt-1 min-h-10 w-full rounded-lg border border-[#768780] bg-white px-3 font-mono text-xs text-ink focus:border-primary focus:outline-none"
                >
                    @foreach ($availableYears as $yr)
                        <option value="{{ $yr }}" @selected((int) $yr === $selectedYear)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>

            @if ($def['filter'] === 'month')
                <div class="min-w-[140px] flex-1 sm:flex-none">
                    <label for="sipeta-bulan-{{ $def['info_id'] }}" class="block font-semibold text-ink">Bulan</label>
                    <select
                        id="sipeta-bulan-{{ $def['info_id'] }}"
                        name="sipeta_bulan"
                        class="mt-1 min-h-10 w-full rounded-lg border border-[#768780] bg-white px-3 text-xs text-ink focus:border-primary focus:outline-none"
                    >
                        @foreach (\App\Services\SipetaViewService::MONTHS as $mLabel)
                            <option value="{{ $mLabel }}" @selected($mLabel === $selectedMonth)>{{ $mLabel }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif ($def['filter'] === 'semester')
                <div class="min-w-[130px] flex-1 sm:flex-none">
                    <label for="sipeta-semester-{{ $def['info_id'] }}" class="block font-semibold text-ink">Semester</label>
                    <select
                        id="sipeta-semester-{{ $def['info_id'] }}"
                        name="sipeta_semester"
                        class="mt-1 min-h-10 w-full rounded-lg border border-[#768780] bg-white px-3 text-xs text-ink focus:border-primary focus:outline-none"
                    >
                        <option value="I" @selected($selectedSemester === 'I')>Semester I</option>
                        <option value="II" @selected($selectedSemester === 'II')>Semester II</option>
                    </select>
                </div>
            @endif

            <button
                type="submit"
                class="pub-btn inline-flex min-h-10 cursor-pointer items-center rounded-lg bg-primary px-4 font-semibold text-white hover:bg-primary-hover"
            >
                Tampilkan Dokumen
            </button>
        </form>

        @if (! empty($report['heading']))
            <h3 class="font-serif text-base font-bold text-primary-deep">
                {{ $report['heading'] }}
            </h3>
        @endif

        @if ($items !== [])
            <ul class="divide-y divide-hairline overflow-hidden rounded-xl border border-hairline bg-white shadow-2xs">
                @foreach ($items as $docItem)
                    <li class="flex flex-col gap-3 p-4 transition-colors hover:bg-primary-soft/30 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <span class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-soft font-mono text-[10px] font-bold text-primary" aria-hidden="true">
                                DOC
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink">{{ $docItem['title'] }}</p>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                                    <span class="rounded bg-primary-soft px-2 py-0.5 font-mono text-[11px] font-semibold text-primary">
                                        {{ $selectedYear }}
                                        @if ($selectedMonth)
                                            &middot; {{ $selectedMonth }}
                                        @elseif ($selectedSemester)
                                            &middot; Semester {{ $selectedSemester }}
                                        @endif
                                    </span>
                                    @if (! empty($docItem['subtitle']))
                                        <span class="text-xs text-ink-muted">{{ $docItem['subtitle'] }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <a
                            href="{{ $docItem['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="pub-btn inline-flex min-h-10 shrink-0 items-center justify-center rounded-lg bg-primary px-4 text-xs font-semibold text-white hover:bg-primary-hover"
                        >
                            Buka Dokumen &nearr;
                        </a>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="rounded-xl border border-hairline bg-white p-6 text-center">
                <p class="text-sm font-semibold text-ink">
                    {{ $report['empty_message'] ?: 'Belum ada dokumen '.$def['label'].' yang tersedia untuk periode ini.' }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">
                    Silakan pilih tahun atau periode lain melalui filter di atas, atau periksa langsung melalui tombol Buka Portal SIPETA.
                </p>
            </div>
        @endif
    </div>
@else
    <div class="rounded-lg border border-hairline bg-mist p-5">
        @if (! empty($block['description']))
            <div class="prose max-w-none text-sm leading-relaxed text-ink-body">
                {!! \App\Support\SafeHtml::cleanBody($block['description']) !!}
            </div>
        @endif

        @if (! empty($block['resolved_portal_url']))
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <span class="truncate font-mono text-xs text-ink-muted">{{ $block['resolved_portal_url'] }}</span>
                <a
                    href="{{ $block['resolved_portal_url'] }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-11 items-center rounded-md bg-primary px-5 py-2.5 text-xs font-semibold text-white hover:bg-primary-hover"
                >
                    Buka Portal Layanan
                </a>
            </div>
        @else
            <p class="mt-3 text-xs text-amber-800">Tautan portal eksternal belum dikonfigurasi oleh admin satuan kerja.</p>
        @endif
    </div>
@endif
