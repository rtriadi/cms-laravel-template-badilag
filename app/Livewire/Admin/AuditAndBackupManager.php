<?php

namespace App\Livewire\Admin;

use App\Jobs\RunDatabaseBackupJob;
use App\Models\LinkCheckLog;
use App\Models\Redirect;
use App\Services\DatabaseMaintenanceService;
use App\Services\SinovaHealthCheckService;
use App\Support\SafeHtml;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[Layout('components.layouts.admin')]
class AuditAndBackupManager extends Component
{
    use WithPagination;

    #[Url(except: 'links')]
    public string $tab = 'links';

    public string $linkFilter = 'all';

    public string $redirectSearch = '';

    public string $from_path = '';

    public string $to_path = '';

    public int $status_code = 301;

    public ?string $statusNotice = null;

    public ?string $errorNotice = null;

    public ?string $maintenanceOutput = null;

    /** @var array<int, array{name: string, size: int, modified: int}> */
    public array $backups = [];

    public int $backupTotalCount = 0;

    public int $backupTotalBytes = 0;

    public function mount(): void
    {
        $this->authorizeView();

        if (! in_array($this->tab, ['links', 'redirects', 'activity', 'backup'], true)) {
            $this->tab = 'links';
        }

        $this->loadBackups();
    }

    public function runBackup(): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        if ((bool) config('satker.backup.async_manual', false) && config('queue.default', 'sync') !== 'sync') {
            $this->queueBackup();

            return;
        }

        $this->statusNotice = null;
        $this->errorNotice = null;

        RunDatabaseBackupJob::ensureDumpBinaryConfigured();

        try {
            $exitCode = Artisan::call('backup:run', [
                '--only-db' => true,
                '--disable-notifications' => true,
            ]);
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            report($e);
            $this->loadBackups();
            $this->errorNotice = 'Backup database gagal dijalankan: '.RunDatabaseBackupJob::summarizeFailure($e->getMessage());

            return;
        }

        $this->loadBackups();

        if ($exitCode !== 0) {
            $reason = RunDatabaseBackupJob::summarizeFailure($output);

            activity('backup')
                ->causedBy(auth()->id())
                ->withProperties([
                    'exit_code' => $exitCode,
                    'reason' => $reason,
                ])
                ->log('Backup database manual gagal dijalankan');

            $this->errorNotice = 'Backup database gagal dijalankan. '.$reason;

            return;
        }

        activity('backup')->causedBy(auth()->id())->log('Menjalankan backup database manual dari panel admin');

        $this->statusNotice = 'Backup database berhasil dibuat. Unduh arsip terbaru pada daftar di bawah.';
    }

    public function queueBackup(): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $this->statusNotice = null;
        $this->errorNotice = null;

        $actorName = (string) (auth()->user()?->name ?? 'Super Admin');
        RunDatabaseBackupJob::storeStatus(
            'queued',
            'Permintaan backup database telah masuk antrean latar belakang.',
            $actorName,
        );

        RunDatabaseBackupJob::dispatch(auth()->id(), $actorName);

        activity('backup')
            ->causedBy(auth()->id())
            ->withProperties(['queued' => true])
            ->log('Menjadwalkan backup database melalui antrean latar belakang');

        $this->loadBackups();
        $this->statusNotice = 'Backup database dimasukkan ke antrean latar belakang. Muat ulang daftar arsip setelah proses selesai.';
    }

    public function refreshBackups(): void
    {
        $this->authorizeView();
        $this->loadBackups();
    }

    public function downloadBackup(string $name): StreamedResponse
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);
        abort_unless($this->isSafeArchiveName($name), 404);

        $path = $this->backupDirectory().'/'.$name;
        $disk = Storage::disk($this->backupDiskName());
        abort_unless($disk->exists($path), 404);

        activity('backup')->causedBy(auth()->id())->log('Mengunduh arsip backup: '.$name);

        return $disk->download($path);
    }

    public function deleteBackup(string $name): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);
        abort_unless($this->isSafeArchiveName($name), 404);

        $this->statusNotice = null;
        $this->errorNotice = null;

        $path = $this->backupDirectory().'/'.$name;
        $disk = Storage::disk($this->backupDiskName());
        abort_unless($disk->exists($path), 404);

        $size = (int) $disk->size($path);

        if (! $disk->delete($path)) {
            $this->errorNotice = "Gagal menghapus arsip backup {$name}. Periksa izin tulis direktori penyimpanan.";

            return;
        }

        activity('backup')
            ->causedBy(auth()->id())
            ->withProperties([
                'archive' => $name,
                'size_bytes' => $size,
            ])
            ->log('Menghapus arsip backup: '.$name);

        $this->loadBackups();
        $this->statusNotice = "Arsip backup {$name} berhasil dihapus (".$this->formatBytes($size).' ruang dibebaskan).';
    }

    public function pruneOldBackups(): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $this->statusNotice = null;
        $this->errorNotice = null;

        $disk = Storage::disk($this->backupDiskName());
        $directory = $this->backupDirectory();

        $allArchives = collect($disk->files($directory))
            ->filter(fn (string $file): bool => str_ends_with($file, '.zip') && $this->isSafeArchiveName(basename($file)))
            ->map(fn (string $file): array => [
                'path' => $file,
                'name' => basename($file),
                'size' => (int) $disk->size($file),
                'modified' => (int) $disk->lastModified($file),
            ])
            ->sortByDesc('modified')
            ->values();

        if ($allArchives->count() <= 1) {
            $this->loadBackups();
            $this->statusNotice = 'Tidak ada arsip lama untuk dibersihkan. Minimal 1 arsip terbaru selalu dipertahankan.';

            return;
        }

        $kept = $allArchives->first();
        $toDelete = $allArchives->slice(1);
        $deletedCount = 0;
        $freedBytes = 0;
        $failedCount = 0;

        foreach ($toDelete as $archive) {
            if ($disk->delete($archive['path'])) {
                $deletedCount++;
                $freedBytes += $archive['size'];
            } else {
                $failedCount++;
            }
        }

        activity('backup')
            ->causedBy(auth()->id())
            ->withProperties([
                'deleted_count' => $deletedCount,
                'failed_count' => $failedCount,
                'freed_bytes' => $freedBytes,
                'kept_archive' => $kept['name'] ?? null,
            ])
            ->log("Membersihkan {$deletedCount} arsip backup lama dan mempertahankan arsip terbaru");

        $this->loadBackups();

        if ($failedCount > 0) {
            $this->errorNotice = "{$deletedCount} arsip lama dihapus, namun {$failedCount} arsip gagal dihapus karena izin berkas.";

            return;
        }

        $keptName = (string) ($kept['name'] ?? '-');
        $this->statusNotice = "{$deletedCount} arsip backup lama berhasil dihapus (".$this->formatBytes($freedBytes)." ruang dibebaskan). Arsip terbaru ({$keptName}) tetap dipertahankan.";
    }

    public function runDatabaseMigrations(DatabaseMaintenanceService $maintenance): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $this->statusNotice = null;
        $this->errorNotice = null;
        $this->maintenanceOutput = null;

        $result = $maintenance->runPendingMigrations();
        $this->maintenanceOutput = $result['output'] !== '' ? $result['output'] : null;

        if (! $result['ok']) {
            activity('system')
                ->causedBy(auth()->id())
                ->withProperties([
                    'action' => 'web_migrate',
                    'error' => $result['error'],
                ])
                ->log('Migrasi database via Panel Admin gagal dijalankan');

            $this->errorNotice = $result['error'] ?? 'Migrasi database gagal dijalankan.';

            return;
        }

        activity('system')
            ->causedBy(auth()->id())
            ->withProperties([
                'action' => 'web_migrate',
                'ran_count' => $result['ran_count'],
                'remaining_count' => $result['remaining_count'],
            ])
            ->log('Menjalankan migrasi database melalui Panel Admin');

        $this->statusNotice = $result['ran_count'] > 0
            ? "Berhasil menjalankan {$result['ran_count']} migrasi database tertunda dan menyegarkan cache aplikasi."
            : 'Seluruh migrasi database sudah mutakhir. Tidak ada perubahan skema yang tertunda.';
    }

    public function clearApplicationCache(DatabaseMaintenanceService $maintenance): void
    {
        abort_unless(auth()->user()?->hasRole('super_admin'), 403);

        $this->statusNotice = null;
        $this->errorNotice = null;
        $this->maintenanceOutput = null;

        $result = $maintenance->clearApplicationCaches();
        $this->maintenanceOutput = $result['output'] !== '' ? $result['output'] : null;

        if (! $result['ok']) {
            $this->errorNotice = $result['error'] ?? 'Gagal menyegarkan cache aplikasi.';

            return;
        }

        activity('system')
            ->causedBy(auth()->id())
            ->withProperties([
                'action' => 'optimize_clear',
                'opcache_reset' => $result['opcache_reset'],
            ])
            ->log('Menyegarkan cache konfigurasi, rute, tampilan, dan aplikasi melalui Panel Admin');

        $this->statusNotice = $result['opcache_reset']
            ? 'Cache aplikasi, tampilan, rute, konfigurasi, dan OPcache berhasil disegarkan.'
            : 'Cache aplikasi, tampilan, rute, dan konfigurasi berhasil disegarkan.';
    }

    private function loadBackups(): void
    {
        $disk = Storage::disk($this->backupDiskName());
        $directory = $this->backupDirectory();

        $all = collect($disk->files($directory))
            ->filter(fn (string $file): bool => str_ends_with($file, '.zip') && $this->isSafeArchiveName(basename($file)))
            ->map(fn (string $file): array => [
                'name' => basename($file),
                'size' => (int) $disk->size($file),
                'modified' => (int) $disk->lastModified($file),
            ])
            ->sortByDesc('modified')
            ->values();

        $this->backupTotalCount = $all->count();
        $this->backupTotalBytes = (int) $all->sum('size');
        $this->backups = $all->take(25)->all();
    }

    private function isSafeArchiveName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9._-]+\.zip$/', $name) === 1 && ! str_contains($name, '..');
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2).' GB';
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return number_format(max(0, $bytes) / 1024, 1).' KB';
    }

    private function backupDiskName(): string
    {
        $disks = config('backup.backup.destination.disks', ['local']);

        return is_array($disks) && isset($disks[0]) && is_string($disks[0]) && $disks[0] !== ''
            ? $disks[0]
            : 'local';
    }

    private function backupDirectory(): string
    {
        return trim((string) config('backup.backup.name', 'SatkerCMS'), '/');
    }

    public function updatingRedirectSearch(): void
    {
        $this->resetPage('redirectsPage');
    }

    public function updatingTab(): void
    {
        $this->resetPage('redirectsPage');
    }

    public function runLinkAudit(SinovaHealthCheckService $healthCheck): void
    {
        $this->authorizeModify();
        $this->statusNotice = null;
        $this->errorNotice = null;

        $counts = $healthCheck->checkAll(probeExternal: false);
        $this->statusNotice = "Pemeriksaan selesai: {$counts['checked']} kriteria SINOVA ({$counts['healthy']} siap, {$counts['warning']} peringatan, {$counts['broken']} bermasalah) dan {$counts['menu_checked']} tautan menu ({$counts['menu_broken']} bermasalah).";
    }

    public function saveRedirect(): void
    {
        $this->authorizeModify();
        $this->statusNotice = null;
        $this->errorNotice = null;

        $normalizedFrom = '/'.ltrim(trim($this->from_path), '/');
        $this->from_path = $normalizedFrom;

        $this->validate([
            'from_path' => ['required', 'string', 'max:255', Rule::unique('redirects', 'from_path')],
            'to_path' => ['required', 'string', 'max:500'],
            'status_code' => ['required', 'in:301,302'],
        ], [
            'from_path.required' => 'Path asal wajib diisi.',
            'from_path.unique' => 'Path asal sudah memiliki aturan pengalihan.',
            'to_path.required' => 'Tujuan pengalihan wajib diisi.',
        ]);

        if ($this->isReservedRedirectSource($normalizedFrom)) {
            $this->addError('from_path', 'Path asal tidak boleh menimpa rute sistem, setup, autentikasi, atau panel admin.');

            return;
        }

        $cleanTo = SafeHtml::cleanUrl($this->to_path);
        if ($cleanTo === null) {
            $this->addError('to_path', 'Tujuan pengalihan harus berupa path internal (/...) atau URL http(s) yang valid.');

            return;
        }

        if (! str_starts_with($cleanTo, '/') && ! auth()->user()?->hasRole('super_admin')) {
            $targetHost = strtolower((string) parse_url($cleanTo, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            if ($targetHost === '' || $targetHost !== $appHost) {
                $this->addError('to_path', 'Hanya Super Admin yang dapat membuat pengalihan ke domain eksternal.');

                return;
            }
        }

        if ($cleanTo === $normalizedFrom) {
            $this->addError('to_path', 'Path asal dan tujuan pengalihan tidak boleh sama.');

            return;
        }

        if ($this->wouldCreateRedirectLoop($normalizedFrom, $cleanTo)) {
            $this->addError('to_path', 'Aturan ini akan menciptakan loop pengalihan berbalik dengan aturan yang sudah ada.');

            return;
        }

        Redirect::query()->create([
            'from_path' => $normalizedFrom,
            'to_path' => $cleanTo,
            'status_code' => $this->status_code,
        ]);

        $this->reset(['from_path', 'to_path']);
        $this->status_code = 301;
        $this->statusNotice = 'Aturan Redirect 301 berhasil ditambahkan.';
    }

    public function deleteRedirect(int $id): void
    {
        $this->authorizeModify();
        $this->statusNotice = null;
        $this->errorNotice = null;
        Redirect::query()->findOrFail($id)->delete();
        $this->statusNotice = 'Aturan pengalihan berhasil dihapus.';
    }

    private function isReservedRedirectSource(string $normalizedPath): bool
    {
        $lower = strtolower($normalizedPath);
        $adminPath = strtolower(trim((string) config('satker.admin_path', 'panel-admin'), '/'));

        $reservedExact = [
            '/',
            '/'.$adminPath,
            '/setup',
            '/up',
            '/captcha-image',
            '/captcha-text',
            '/robots.txt',
            '/sitemap.xml',
            '/login',
            '/two-factor-challenge',
            '/_system',
        ];

        if (in_array($lower, $reservedExact, true)) {
            return true;
        }

        $reservedPrefixes = [
            '/'.$adminPath.'/',
            '/setup/',
            '/livewire/',
            '/livewire-',
            '/flux/',
            '/storage/',
            '/_system/',
        ];

        foreach ($reservedPrefixes as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function wouldCreateRedirectLoop(string $fromPath, string $toPath): bool
    {
        if (! str_starts_with($toPath, '/')) {
            return false;
        }

        $map = Redirect::query()->pluck('to_path', 'from_path')->all();
        $cursor = $toPath;
        $visited = [$fromPath => true];

        for ($hop = 0; $hop < 20; $hop++) {
            if (isset($visited[$cursor])) {
                return true;
            }

            if (! isset($map[$cursor])) {
                return false;
            }

            $visited[$cursor] = true;
            $cursor = (string) $map[$cursor];

            if (! str_starts_with($cursor, '/')) {
                return false;
            }
        }

        return true;
    }

    private function authorizeView(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && $user->hasAnyRole(['super_admin', 'admin_konten', 'penilai_internal']),
            403
        );
    }

    private function authorizeModify(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && $user->hasAnyRole(['super_admin', 'admin_konten']),
            403
        );
    }

    public function render(DatabaseMaintenanceService $maintenance): View
    {
        $this->authorizeView();

        $isSuperAdmin = auth()->user()?->hasRole('super_admin') ?? false;
        $migrationStatus = $isSuperAdmin ? $maintenance->status() : null;

        $linkStats = [
            'broken' => 0,
            'healthy' => 0,
            'last_checked_at' => null,
        ];

        $linkLogs = collect();
        if ($this->tab === 'links') {
            $linkStats['broken'] = LinkCheckLog::query()->where('is_broken', true)->count();
            $linkStats['healthy'] = LinkCheckLog::query()->where('is_broken', false)->count();
            $linkStats['last_checked_at'] = LinkCheckLog::query()->max('checked_at');

            $linkLogs = LinkCheckLog::query()
                ->when($this->linkFilter === 'broken', fn ($q) => $q->where('is_broken', true))
                ->orderByDesc('is_broken')
                ->orderByDesc('checked_at')
                ->limit(100)
                ->get();
        }

        $redirects = $this->tab === 'redirects'
            ? Redirect::query()
                ->when(trim($this->redirectSearch) !== '', function ($q): void {
                    $term = '%'.trim($this->redirectSearch).'%';
                    $q->where(fn ($sub) => $sub->where('from_path', 'like', $term)->orWhere('to_path', 'like', $term));
                })
                ->orderByDesc('id')
                ->paginate(25, ['*'], 'redirectsPage')
            : null;

        $activities = $this->tab === 'activity'
            ? Activity::query()->with('causer')->latest()->limit(50)->get()
            : collect();

        return view('livewire.admin.audit-and-backup-manager', [
            'linkLogs' => $linkLogs,
            'linkStats' => $linkStats,
            'redirects' => $redirects,
            'activities' => $activities,
            'backupJobStatus' => Cache::get(RunDatabaseBackupJob::STATUS_CACHE_KEY),
            'canModify' => auth()->user()?->hasAnyRole(['super_admin', 'admin_konten']) ?? false,
            'isSuperAdmin' => $isSuperAdmin,
            'migrationStatus' => $migrationStatus,
            'backupMaxStorageMb' => max(100, (int) config('backup.cleanup.default_strategy.delete_oldest_backups_when_using_more_megabytes_than', 500)),
            'formattedBackupTotal' => $this->formatBytes($this->backupTotalBytes),
        ])->title('Tautan Rusak, Audit Log & Backup');
    }
}
