@php
    $makeInitials = static function (string $name): string {
        $clean = trim((string) preg_replace('/[^A-Za-z\s]/', '', $name));
        $parts = array_values(array_filter(preg_split('/\s+/', $clean) ?: []));
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $letters .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $letters !== '' ? $letters : 'PA';
    };

    $ketua = $orgChart['ketua'] ?? null;
    $wakil = $orgChart['wakil'] ?? null;
    $hakimList = is_array($orgChart['hakim'] ?? null) ? $orgChart['hakim'] : [];
    $panitera = $orgChart['panitera'] ?? null;
    $panmudList = is_array($orgChart['panmud'] ?? null) ? $orgChart['panmud'] : [];
    $kepGroups = is_array($orgChart['kepaniteraan_groups'] ?? null) ? $orgChart['kepaniteraan_groups'] : [];
    $sekretaris = $orgChart['sekretaris'] ?? null;
    $kasubbagList = is_array($orgChart['kasubbag'] ?? null) ? $orgChart['kasubbag'] : [];
    $kesekFungsional = is_array($orgChart['kesekretariatan_fungsional'] ?? null) ? $orgChart['kesekretariatan_fungsional'] : [];
    $kesekPelaksana = is_array($orgChart['kesekretariatan_pelaksana'] ?? null) ? $orgChart['kesekretariatan_pelaksana'] : [];
    if ($kesekFungsional === [] && $kesekPelaksana === [] && is_array($orgChart['kesekretariatan_members'] ?? null)) {
        $kesekPelaksana = $orgChart['kesekretariatan_members'];
    }
    $dasarHukum = (string) ($orgChart['dasar_hukum'] ?? 'Peraturan Mahkamah Agung RI Nomor 7 Tahun 2015');

    // Split Hakim symmetrically left & right flanking Ketua/Wakil Ketua (per Perma 7/2015 chart)
    $hakimHalf = (int) ceil(count($hakimList) / 2);
    $hakimLeft = array_slice($hakimList, 0, $hakimHalf);
    $hakimRight = array_slice($hakimList, $hakimHalf);
    $hasPillars = $panitera !== null || $panmudList !== [] || $kepGroups !== [] || $sekretaris !== null || $kasubbagList !== [] || $kesekFungsional !== [] || $kesekPelaksana !== [];
@endphp

<div data-org-chart-stage class="space-y-4">
    <!-- Top Toolbar -->
    <div class="flex flex-col gap-3 rounded-xl border border-hairline bg-white p-3.5 text-xs md:flex-row md:items-center md:justify-between">
        <div class="min-w-0 space-y-0.5">
            <span class="inline-flex items-center gap-1.5 font-semibold text-primary-deep">
                <span class="size-2 rounded-full bg-primary" aria-hidden="true"></span>
                Bagan Struktur Organisasi (SIMTEPA)
            </span>
            <p class="text-[11.5px] text-ink-muted">{{ $dasarHukum }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2 md:justify-end">
            <button
                type="button"
                data-org-fullscreen-btn
                aria-pressed="false"
                class="pub-btn inline-flex min-h-10 cursor-pointer items-center gap-1.5 whitespace-nowrap rounded-lg border border-hairline bg-white px-3 font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary"
            >
                <svg class="size-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.5 8V3.5H8M16.5 8V3.5H12M3.5 12v4.5H8M16.5 12v4.5H12" />
                </svg>
                <span data-org-fullscreen-label>Layar Penuh</span>
            </button>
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
                Buka Sumber &nearr;
            </a>
        </div>
    </div>

    <!-- Connected Perma 7/2015 Judicial Organization Tree -->
    <div data-org-chart-canvas class="overflow-y-auto rounded-xl border border-hairline bg-ivory p-4 sm:p-6">
        <!-- LEVEL 1 & 2: KETUA + WAKIL KETUA (Center Vertical Spine) flanked by HAKIM-HAKIM (Horizontal Dashed Coordination Line) -->
        <div class="grid items-center md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
            <!-- Left Flanking Hakim Box (Desktop) -->
            <div class="hidden items-center justify-end md:flex">
                @if ($hakimLeft !== [])
                    <div class="w-full max-w-[215px] overflow-hidden rounded-xl border border-primary/30 bg-white shadow-2xs">
                        <div class="bg-primary px-3 py-1.5 text-center font-mono text-[10px] font-bold tracking-wider text-white uppercase">
                            Hakim-Hakim
                        </div>
                        <ul class="divide-y divide-hairline/70 p-2">
                            @foreach ($hakimLeft as $hakim)
                                <li class="flex items-center gap-2 py-1.5 first:pt-0.5 last:pb-0.5">
                                    <div class="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-primary-soft font-serif text-[10px] font-bold text-primary">
                                        <span>{{ $makeInitials($hakim['name']) }}</span>
                                        @if (! empty($hakim['photo_url']))
                                            <img src="{{ $hakim['photo_url'] }}" alt="Foto {{ $hakim['name'] }}" width="36" height="36" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                        @endif
                                    </div>
                                    <span class="min-w-0 flex-1 text-[11px] leading-snug font-semibold text-ink">{{ $hakim['name'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <!-- Dashed Coordination Arm touching center spine -->
                    <div aria-hidden="true" class="h-0 w-5 shrink-0 border-t-2 border-dashed border-primary/70"></div>
                @endif
            </div>

            <!-- Center Spine: KETUA -> Solid Stem -> WAKIL KETUA -->
            <div class="flex flex-col items-center">
                @if ($ketua !== null)
                    <div class="w-full max-w-[270px] overflow-hidden rounded-xl border-2 border-primary-deep bg-obsidian text-white shadow-sm">
                        <div class="bg-gold px-3 py-1 text-center font-mono text-[10px] font-bold tracking-wider text-ink uppercase">
                            {{ $ketua['role'] }}
                        </div>
                        <div class="flex min-h-[70px] items-center gap-3 px-3.5 py-2.5">
                            <div class="relative flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gold/60 bg-primary-deep font-serif text-sm font-bold text-amber-300">
                                <span>{{ $makeInitials($ketua['name']) }}</span>
                                @if (! empty($ketua['photo_url']))
                                    <img src="{{ $ketua['photo_url'] }}" alt="Foto {{ $ketua['name'] }}" width="48" height="48" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                @endif
                            </div>
                            <h3 class="min-w-0 flex-1 font-serif text-sm leading-snug font-bold text-white">
                                {{ $ketua['name'] }}
                            </h3>
                        </div>
                    </div>
                @endif

                @if ($ketua !== null && ($wakil !== null || $hakimList !== []))
                    <!-- Vertical Solid Command Connector + Horizontal Dashed Coordination Junction -->
                    <div aria-hidden="true" class="relative flex h-7 w-full items-center justify-center">
                        <span class="h-full w-0.5 bg-primary"></span>
                        @if ($hakimLeft !== [])
                            <span class="absolute top-1/2 right-1/2 left-0 hidden -translate-y-1/2 border-t-2 border-dashed border-primary/70 md:block"></span>
                        @endif
                        @if ($hakimRight !== [])
                            <span class="absolute top-1/2 right-0 left-1/2 hidden -translate-y-1/2 border-t-2 border-dashed border-primary/70 md:block"></span>
                        @endif
                    </div>
                @endif

                @if ($wakil !== null)
                    <div class="w-full max-w-[270px] overflow-hidden rounded-xl border-2 border-primary bg-white shadow-2xs">
                        <div class="bg-primary px-3 py-1 text-center font-mono text-[10px] font-bold tracking-wider text-white uppercase">
                            {{ $wakil['role'] }}
                        </div>
                        <div class="flex min-h-[70px] items-center gap-3 px-3.5 py-2.5">
                            <div class="relative flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-primary-soft font-serif text-sm font-bold text-primary">
                                <span>{{ $makeInitials($wakil['name']) }}</span>
                                @if (! empty($wakil['photo_url']))
                                    <img src="{{ $wakil['photo_url'] }}" alt="Foto {{ $wakil['name'] }}" width="48" height="48" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                @endif
                            </div>
                            <h3 class="min-w-0 flex-1 font-serif text-sm leading-snug font-bold text-ink">
                                {{ $wakil['name'] }}
                            </h3>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Right Flanking Hakim Box (Desktop) -->
            <div class="hidden items-center justify-start md:flex">
                @if ($hakimRight !== [])
                    <!-- Dashed Coordination Arm touching center spine -->
                    <div aria-hidden="true" class="h-0 w-5 shrink-0 border-t-2 border-dashed border-primary/70"></div>
                    <div class="w-full max-w-[215px] overflow-hidden rounded-xl border border-primary/30 bg-white shadow-2xs">
                        <div class="bg-primary px-3 py-1.5 text-center font-mono text-[10px] font-bold tracking-wider text-white uppercase">
                            Hakim-Hakim
                        </div>
                        <ul class="divide-y divide-hairline/70 p-2">
                            @foreach ($hakimRight as $hakim)
                                <li class="flex items-center gap-2 py-1.5 first:pt-0.5 last:pb-0.5">
                                    <div class="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-primary-soft font-serif text-[10px] font-bold text-primary">
                                        <span>{{ $makeInitials($hakim['name']) }}</span>
                                        @if (! empty($hakim['photo_url']))
                                            <img src="{{ $hakim['photo_url'] }}" alt="Foto {{ $hakim['name'] }}" width="36" height="36" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                        @endif
                                    </div>
                                    <span class="min-w-0 flex-1 text-[11px] leading-snug font-semibold text-ink">{{ $hakim['name'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>

        <!-- Mobile Hakim Card (Connected with Dashed Vertical Line on < md) -->
        @if ($hakimList !== [])
            <div class="flex flex-col items-center md:hidden">
                <div aria-hidden="true" class="h-5 w-0 border-l-2 border-dashed border-primary/70"></div>
                <div class="w-full overflow-hidden rounded-xl border border-primary/30 bg-white shadow-2xs">
                    <div class="flex items-center justify-between bg-primary px-3.5 py-1.5 font-mono text-[10px] font-bold tracking-wider text-white uppercase">
                        <span>Hakim-Hakim (Koordinasi)</span>
                        <span>{{ count($hakimList) }} Hakim</span>
                    </div>
                    <ul class="divide-y divide-hairline/70 p-2.5">
                        @foreach ($hakimList as $hakim)
                            <li class="flex items-center gap-2.5 py-1.5 first:pt-0 last:pb-0">
                                <div class="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-primary-soft font-serif text-[10px] font-bold text-primary">
                                    <span>{{ $makeInitials($hakim['name']) }}</span>
                                    @if (! empty($hakim['photo_url']))
                                        <img src="{{ $hakim['photo_url'] }}" alt="Foto {{ $hakim['name'] }}" width="36" height="36" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                    @endif
                                </div>
                                <span class="text-xs font-semibold text-ink">{{ $hakim['name'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <!-- MAIN SOLID T-BRIDGE: Center Spine -> Left 25% (Panitera) & Right 75% (Sekretaris) -->
        @if ($hasPillars)
            <div aria-hidden="true" class="mx-auto h-6 w-0.5 bg-primary"></div>
            <div aria-hidden="true" class="hidden md:grid md:grid-cols-2">
                <div class="ml-[50%] h-5 border-t-2 border-l-2 border-primary"></div>
                <div class="mr-[50%] h-5 border-t-2 border-r-2 border-primary"></div>
            </div>

            <!-- LEVEL 3 & 4: TWO SYMMETRICAL CONNECTED PILLARS (Kepaniteraan & Kesekretariatan) -->
            <div class="grid items-start gap-6 md:grid-cols-2 md:gap-0">
                <!-- LEFT PILLAR: PANITERA -> PANITERA MUDA -> KELOMPOK JABATAN FUNGSIONAL -->
                <div class="min-w-0 md:px-2.5">
                    @if ($panitera !== null)
                        <div class="overflow-hidden rounded-xl border-2 border-primary bg-white shadow-2xs">
                            <div class="bg-primary px-3.5 py-1.5 text-center font-mono text-[10.5px] font-bold tracking-wider text-white uppercase">
                                {{ $panitera['role'] }}
                            </div>
                            <div class="flex items-center gap-3 p-3">
                                <div class="relative flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-primary/25 bg-primary-soft font-serif text-xs font-bold text-primary">
                                    <span>{{ $makeInitials($panitera['name']) }}</span>
                                    @if (! empty($panitera['photo_url']))
                                        <img src="{{ $panitera['photo_url'] }}" alt="Foto {{ $panitera['name'] }}" width="48" height="48" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="font-mono text-[10px] font-semibold text-primary uppercase">Bidang Teknis Peradilan</p>
                                    <p class="mt-0.5 font-serif text-sm leading-snug font-bold text-ink">{{ $panitera['name'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Connected Solid Spine-and-Branch Tree: Panitera Muda -->
                    @if ($panmudList !== [])
                        <div aria-hidden="true" class="mx-auto h-4 w-0.5 bg-primary"></div>
                        <div aria-hidden="true" class="ml-4 h-3 w-[calc(50%-1rem+1px)] border-t-2 border-l-2 border-primary"></div>
                        <div class="ml-4">
                            @foreach ($panmudList as $panmud)
                                <div class="relative py-1.5 pl-5">
                                    <span aria-hidden="true" @class([
                                        'absolute top-0 left-0 w-0.5 bg-primary',
                                        'bottom-0' => ! $loop->last,
                                        'h-1/2' => $loop->last,
                                    ])></span>
                                    <span aria-hidden="true" class="absolute top-1/2 left-0 h-0.5 w-5 -translate-y-1/2 bg-primary"></span>

                                    <div class="overflow-hidden rounded-lg border border-primary/30 bg-white shadow-2xs">
                                        <div class="bg-primary-soft px-3 py-1 font-mono text-[10px] font-bold text-primary-deep">
                                            {{ $panmud['role'] }}
                                        </div>
                                        <div class="flex items-center gap-2.5 px-3 py-2">
                                            <div class="relative flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-mist font-serif text-[11px] font-bold text-primary">
                                                <span>{{ $makeInitials($panmud['name']) }}</span>
                                                @if (! empty($panmud['photo_url']))
                                                    <img src="{{ $panmud['photo_url'] }}" alt="Foto {{ $panmud['name'] }}" width="40" height="40" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                                @endif
                                            </div>
                                            <p class="min-w-0 flex-1 text-xs leading-snug font-bold text-ink">{{ $panmud['name'] }}</p>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Dashed Coordination Connector -> Kelompok Jabatan Fungsional Kepaniteraan -->
                    @if ($kepGroups !== [])
                        <div aria-hidden="true" class="mx-auto h-5 w-0 border-l-2 border-dashed border-primary/70"></div>
                        <div class="overflow-hidden rounded-xl border border-primary/35 bg-white shadow-2xs">
                            <div class="bg-primary-deep px-3.5 py-2 text-center font-mono text-[10px] font-bold tracking-wider text-amber-300 uppercase">
                                Kelompok Jabatan Fungsional Kepaniteraan
                            </div>
                            <div class="divide-y divide-hairline p-3">
                                @foreach ($kepGroups as $kGroup)
                                    <details open class="py-2 first:pt-0 last:pb-0 text-xs">
                                        <summary class="flex min-h-8 cursor-pointer items-center justify-between gap-2 rounded-md bg-primary-soft/75 px-2.5 py-1.5 font-bold text-primary-deep hover:bg-primary-soft">
                                            <span>{{ $kGroup['label'] }}</span>
                                            <span class="rounded-full bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-primary">
                                                {{ count($kGroup['members']) }}
                                            </span>
                                        </summary>
                                        <ul class="mt-2 ml-2.5 space-y-1.5 border-l-2 border-dashed border-primary/35 pl-3">
                                            @foreach ($kGroup['members'] as $member)
                                                <li class="flex items-center gap-2 rounded-md border border-hairline/70 bg-ivory/70 px-2 py-1.5">
                                                    <div class="relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md border border-hairline bg-white font-serif text-[10px] font-bold text-primary">
                                                        <span>{{ $makeInitials($member['name']) }}</span>
                                                        @if (! empty($member['photo_url']))
                                                            <img src="{{ $member['photo_url'] }}" alt="Foto {{ $member['name'] }}" width="32" height="32" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                                        @endif
                                                    </div>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-[11.5px] leading-snug font-semibold text-ink">{{ $member['name'] }}</p>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <!-- RIGHT PILLAR: SEKRETARIS -> KASUBBAG -> JABATAN FUNGSIONAL & PELAKSANA -->
                <div class="min-w-0 md:px-2.5">
                    @if ($sekretaris !== null)
                        <div class="overflow-hidden rounded-xl border-2 border-primary bg-white shadow-2xs">
                            <div class="bg-primary px-3.5 py-1.5 text-center font-mono text-[10.5px] font-bold tracking-wider text-white uppercase">
                                {{ $sekretaris['role'] }}
                            </div>
                            <div class="flex items-center gap-3 p-3">
                                <div class="relative flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-primary/25 bg-primary-soft font-serif text-xs font-bold text-primary">
                                    <span>{{ $makeInitials($sekretaris['name']) }}</span>
                                    @if (! empty($sekretaris['photo_url']))
                                        <img src="{{ $sekretaris['photo_url'] }}" alt="Foto {{ $sekretaris['name'] }}" width="48" height="48" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="font-mono text-[10px] font-semibold text-primary uppercase">Bidang Administrasi &amp; Dukungan</p>
                                    <p class="mt-0.5 font-serif text-sm leading-snug font-bold text-ink">{{ $sekretaris['name'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Connected Solid Spine-and-Branch Tree: Kepala Sub Bagian -->
                    @if ($kasubbagList !== [])
                        <div aria-hidden="true" class="mx-auto h-4 w-0.5 bg-primary"></div>
                        <div aria-hidden="true" class="ml-4 h-3 w-[calc(50%-1rem+1px)] border-t-2 border-l-2 border-primary"></div>
                        <div class="ml-4">
                            @foreach ($kasubbagList as $kasubbag)
                                <div class="relative py-1.5 pl-5">
                                    <span aria-hidden="true" @class([
                                        'absolute top-0 left-0 w-0.5 bg-primary',
                                        'bottom-0' => ! $loop->last,
                                        'h-1/2' => $loop->last,
                                    ])></span>
                                    <span aria-hidden="true" class="absolute top-1/2 left-0 h-0.5 w-5 -translate-y-1/2 bg-primary"></span>

                                    <div class="overflow-hidden rounded-lg border border-primary/30 bg-white shadow-2xs">
                                        <div class="bg-primary-soft px-3 py-1 font-mono text-[10px] leading-snug font-bold text-primary-deep">
                                            {{ $kasubbag['role'] }}
                                        </div>
                                        <div class="flex items-center gap-2.5 px-3 py-2">
                                            <div class="relative flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-mist font-serif text-[11px] font-bold text-primary">
                                                <span>{{ $makeInitials($kasubbag['name']) }}</span>
                                                @if (! empty($kasubbag['photo_url']))
                                                    <img src="{{ $kasubbag['photo_url'] }}" alt="Foto {{ $kasubbag['name'] }}" width="40" height="40" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                                @endif
                                            </div>
                                            <p class="min-w-0 flex-1 text-xs leading-snug font-bold text-ink">{{ $kasubbag['name'] }}</p>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Dashed Coordination Connector -> Kelompok Jabatan Fungsional Kesekretariatan -->
                    @if ($kesekFungsional !== [])
                        <div aria-hidden="true" class="mx-auto h-5 w-0 border-l-2 border-dashed border-primary/70"></div>
                        <div class="overflow-hidden rounded-xl border border-primary/35 bg-white shadow-2xs">
                            <div class="bg-primary-deep px-3.5 py-2 text-center font-mono text-[10px] font-bold tracking-wider text-amber-300 uppercase">
                                Kelompok Jabatan Fungsional Kesekretariatan
                            </div>
                            <ul class="divide-y divide-hairline/70 p-3">
                                @foreach ($kesekFungsional as $fung)
                                    <li class="flex items-center gap-2.5 py-2 first:pt-0 last:pb-0">
                                        <div class="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-hairline bg-primary-soft font-serif text-[10px] font-bold text-primary">
                                            <span>{{ $makeInitials($fung['name']) }}</span>
                                            @if (! empty($fung['photo_url']))
                                                <img src="{{ $fung['photo_url'] }}" alt="Foto {{ $fung['name'] }}" width="36" height="36" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                            @endif
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            @if (! empty($fung['jabatan']))
                                                <p class="font-mono text-[10px] font-bold text-primary uppercase">{{ $fung['jabatan'] }}</p>
                                            @endif
                                            <p class="text-xs leading-snug font-bold text-ink">{{ $fung['name'] }}</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <!-- Solid/Dashed Drop -> Staf Pelaksana -->
                    @if ($kesekPelaksana !== [])
                        <div aria-hidden="true" class="mx-auto h-5 w-0 border-l-2 border-dashed border-primary/70"></div>
                        <div class="overflow-hidden rounded-xl border border-hairline bg-white shadow-2xs">
                            <details open class="p-3 text-xs">
                                <summary class="flex min-h-8 cursor-pointer items-center justify-between gap-2 rounded-md bg-primary-soft/75 px-2.5 py-1.5 font-bold text-primary-deep hover:bg-primary-soft">
                                    <span>Staf Pelaksana</span>
                                    <span class="rounded-full bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-primary">
                                        {{ count($kesekPelaksana) }}
                                    </span>
                                </summary>
                                <ul class="mt-2 ml-2.5 space-y-1.5 border-l-2 border-dashed border-primary/35 pl-3">
                                    @foreach ($kesekPelaksana as $member)
                                        <li class="flex items-center gap-2 rounded-md border border-hairline/70 bg-ivory/70 px-2 py-1.5">
                                            <div class="relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md border border-hairline bg-white font-serif text-[10px] font-bold text-primary">
                                                <span>{{ $makeInitials($member['name']) }}</span>
                                                @if (! empty($member['photo_url']))
                                                    <img src="{{ $member['photo_url'] }}" alt="Foto {{ $member['name'] }}" width="32" height="32" loading="lazy" data-hide-on-error class="absolute inset-0 size-full object-cover object-top">
                                                @endif
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <p class="text-[11.5px] leading-snug font-semibold text-ink">{{ $member['name'] }}</p>
                                                @if (! empty($member['jabatan']))
                                                    <p class="text-[10.5px] text-ink-muted">{{ $member['jabatan'] }}</p>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- Official Perma 7/2015 Line Legend -->
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-hairline pt-3.5 text-[11px] text-ink-body">
            <div class="flex flex-wrap items-center gap-4">
                <span class="inline-flex items-center gap-2 font-semibold">
                    <span aria-hidden="true" class="inline-block w-7 border-t-2 border-primary"></span>
                    Garis Tanggung Jawab
                </span>
                <span class="inline-flex items-center gap-2 font-semibold">
                    <span aria-hidden="true" class="inline-block w-7 border-t-2 border-dashed border-primary/70"></span>
                    Garis Koordinasi
                </span>
            </div>
            <span class="font-mono text-[10.5px] text-ink-muted">{{ $dasarHukum }}</span>
        </div>
    </div>
</div>
