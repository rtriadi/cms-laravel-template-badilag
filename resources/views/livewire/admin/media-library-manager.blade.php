<div class="space-y-6">
    @if ($statusNotice)
        <div role="status" class="rounded-xl border border-emerald-200 bg-primary-soft px-4 py-3 text-sm font-medium text-primary">
            {{ $statusNotice }}
        </div>
    @endif

    @if ($errorNotice)
        <div role="alert" class="rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
            {{ $errorNotice }}
        </div>
    @endif

    <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <div class="min-w-0 max-w-2xl">
            <h1 class="font-serif text-2xl font-bold tracking-tight text-ink sm:text-[30px]">Pustaka Media</h1>
            <p class="mt-1 text-sm text-ink-body">
                Kelola seluruh gambar WebP dan lampiran PDF yang diunggah pada editor konten, publikasi, slider, dan identitas satker.
            </p>
        </div>

        @if ($canCleanup && $stats['orphan_files'] > 0)
            <button
                type="button"
                wire:click="purgeOrphans"
                wire:confirm="Hapus permanen {{ $stats['orphan_files'] }} berkas yatim yang tidak dipakai oleh halaman, publikasi, atau slider mana pun?"
                class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center whitespace-nowrap rounded-lg border border-red-200 bg-white px-4 text-xs font-semibold text-red-700 hover:bg-red-50 sm:min-h-10"
            >
                Bersihkan {{ $stats['orphan_files'] }} Berkas Yatim
            </button>
        @endif
    </div>

    <!-- Ringkasan Kuota Media -->
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="studio-card p-4">
            <p class="text-xs font-medium text-ink-muted">Total Berkas</p>
            <p class="mt-1 font-mono text-2xl font-bold text-ink">{{ number_format($stats['total_files']) }}</p>
        </div>
        <div class="studio-card p-4">
            <p class="text-xs font-medium text-ink-muted">Pemakaian Disk Publik</p>
            <p class="mt-1 font-mono text-2xl font-bold text-primary">
                {{ $stats['total_bytes'] >= 1048576 ? number_format($stats['total_bytes'] / 1048576, 2).' MB' : number_format($stats['total_bytes'] / 1024, 1).' KB' }}
            </p>
        </div>
        <div class="studio-card p-4">
            <p class="text-xs font-medium text-ink-muted">Dipakai di Konten</p>
            <p class="mt-1 font-mono text-2xl font-bold text-emerald-800">{{ number_format($stats['used_files']) }}</p>
        </div>
        <div class="studio-card p-4">
            <p class="text-xs font-medium text-ink-muted">Berkas Yatim (Tak Terpakai)</p>
            <p class="mt-1 font-mono text-2xl font-bold {{ $stats['orphan_files'] > 0 ? 'text-amber-700' : 'text-ink-muted' }}">
                {{ number_format($stats['orphan_files']) }}
            </p>
        </div>
    </div>

    <!-- Unggah Cepat Media -->
    <section class="studio-card p-4 sm:p-5">
        <form wire:submit="uploadMedia" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <flux:field>
                    <flux:label for="media_upload_file">Unggah gambar (otomatis WebP) atau lampiran PDF (maks. 10 MB)</flux:label>
                    <input
                        id="media_upload_file"
                        type="file"
                        wire:model="uploadFile"
                        accept=".jpg,.jpeg,.png,.webp,.pdf"
                        class="block min-h-11 w-full cursor-pointer rounded-lg border border-hairline bg-mist px-3 py-2 text-xs text-ink file:mr-3 file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white"
                    />
                    <flux:error name="uploadFile" />
                </flux:field>
            </div>
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="uploadFile,uploadMedia"
                class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center rounded-lg bg-primary px-5 text-xs font-semibold text-white hover:bg-primary-hover disabled:opacity-60 sm:min-h-10"
            >
                <span wire:loading.remove wire:target="uploadMedia">Unggah ke Pustaka</span>
                <span wire:loading wire:target="uploadMedia">Mengunggah...</span>
            </button>
        </form>
    </section>

    <!-- Daftar Berkas -->
    <div class="studio-card overflow-hidden">
        <div class="studio-tabs px-4 pt-2 sm:px-6" role="tablist" aria-label="Filter status pemakaian media">
            @foreach ([
                '' => ['Semua', $stats['total_files']],
                'used' => ['Dipakai', $stats['used_files']],
                'orphan' => ['Yatim (Tak Terpakai)', $stats['orphan_files']],
            ] as $uKey => [$uLabel, $uCount])
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $usageFilter === $uKey ? 'true' : 'false' }}"
                    wire:click="$set('usageFilter', '{{ $uKey }}')"
                    @class([
                        'inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 border-b-2 px-3 text-sm transition-colors',
                        'border-primary font-bold text-primary' => $usageFilter === $uKey,
                        'border-transparent font-medium text-ink-body hover:text-ink' => $usageFilter !== $uKey,
                    ])
                >
                    <span>{{ $uLabel }}</span>
                    <span class="rounded-md bg-mist px-2 py-0.5 font-mono text-xs font-semibold text-ink-muted">{{ $uCount }}</span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-col gap-3 border-b border-hairline/70 p-4 sm:flex-row sm:items-center sm:px-6">
            <div class="flex-1 sm:max-w-sm">
                <flux:input wire:model.live.debounce.300ms="search" aria-label="Cari nama berkas media" placeholder="Cari nama berkas..." />
            </div>
            <div class="w-full sm:w-56">
                <label for="media_folder_filter" class="sr-only">Filter folder media</label>
                <x-admin.select id="media_folder_filter" wire:model.live="folderFilter" search-placeholder="Cari folder...">
                    <option value="">Semua Folder</option>
                    @foreach ($folders as $fKey => $fLabel)
                        <option value="{{ $fKey }}">{{ $fLabel }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div class="w-full sm:w-40">
                <label for="media_type_filter" class="sr-only">Filter jenis berkas</label>
                <x-admin.select id="media_type_filter" wire:model.live="typeFilter" search-placeholder="Jenis...">
                    <option value="">Semua Jenis</option>
                    <option value="image">Gambar</option>
                    <option value="pdf">Dokumen PDF</option>
                </x-admin.select>
            </div>
        </div>

        @if ($items === [])
            <div class="px-6 py-14 text-center">
                <p class="text-base font-bold text-ink">Belum ada berkas media pada filter ini</p>
                <p class="mt-1 text-sm text-ink-muted">Unggah gambar atau PDF di atas atau ubah filter pencarian.</p>
            </div>
        @else
            <div class="grid gap-4 p-4 sm:grid-cols-2 sm:p-6 lg:grid-cols-3 xl:grid-cols-4">
                @foreach ($items as $item)
                    <article
                        wire:key="media-{{ md5($item['path']) }}"
                        x-data="{ copied: false }"
                        class="flex flex-col overflow-hidden rounded-xl border border-hairline bg-white"
                    >
                        <div class="relative flex aspect-[16/10] items-center justify-center overflow-hidden bg-mist">
                            @if ($item['type'] === 'image')
                                <img
                                    src="{{ $item['url'] }}"
                                    alt="{{ $item['name'] }}"
                                    loading="lazy"
                                    class="size-full object-cover"
                                />
                            @else
                                <div class="flex flex-col items-center gap-1 text-red-700">
                                    <span class="rounded-lg bg-red-50 px-3 py-1.5 font-mono text-sm font-bold">PDF</span>
                                    <span class="text-[11px] text-ink-muted">Lampiran Dokumen</span>
                                </div>
                            @endif

                            <span @class([
                                'absolute top-2 right-2 rounded-md px-2 py-0.5 text-[11px] font-semibold shadow-2xs',
                                'bg-emerald-50 text-emerald-800' => ! $item['is_orphan'],
                                'bg-amber-50 text-amber-800' => $item['is_orphan'],
                            ])>
                                {{ $item['is_orphan'] ? 'Yatim' : 'Dipakai ('.$item['usage_count'].')' }}
                            </span>
                        </div>

                        <div class="flex flex-1 flex-col justify-between gap-3 p-3.5 text-xs">
                            <div class="min-w-0">
                                <p class="truncate font-mono font-semibold text-ink" title="{{ $item['path'] }}">{{ $item['name'] }}</p>
                                <p class="mt-0.5 text-[11px] text-ink-muted">
                                    {{ $folders[$item['folder']] ?? $item['folder'] }}
                                    &middot;
                                    {{ $item['size'] >= 1048576 ? number_format($item['size'] / 1048576, 2).' MB' : number_format($item['size'] / 1024, 1).' KB' }}
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    x-on:click="navigator.clipboard?.writeText(@js($item['url'])); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="inline-flex min-h-9 flex-1 cursor-pointer items-center justify-center rounded-lg border border-hairline bg-white px-2.5 font-semibold text-ink hover:border-primary hover:bg-primary-soft hover:text-primary"
                                >
                                    <span x-show="!copied">Salin URL</span>
                                    <span x-cloak x-show="copied" class="text-primary">Tersalin</span>
                                </button>
                                <a
                                    href="{{ $item['url'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex min-h-9 items-center justify-center rounded-lg border border-hairline bg-white px-2.5 font-semibold text-primary hover:border-primary hover:bg-primary-soft"
                                >
                                    Buka
                                </a>
                                @if ($canCleanup)
                                    <button
                                        type="button"
                                        wire:click="deleteMedia('{{ $item['path'] }}')"
                                        wire:confirm="{{ $item['is_orphan'] ? 'Hapus berkas yatim ini?' : 'PERHATIAN: Berkas ini masih dipakai di '.$item['usage_count'].' tempat. Tetap hapus permanen?' }}"
                                        class="inline-flex min-h-9 cursor-pointer items-center justify-center rounded-lg border border-red-200 bg-white px-2.5 font-semibold text-red-700 hover:bg-red-50"
                                    >
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>

