<?php

use App\Livewire\Admin\AuditAndBackupManager;
use App\Livewire\Admin\Dashboard;
use App\Models\SatkerSetting;
use App\Models\User;
use App\Services\DatabaseMaintenanceService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function maintenanceUser(string $role): User
{
    test()->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->assignRole($role);

    return $user;
}

it('allows super admin to delete individual backup archives and prune older archives while keeping the newest', function (): void {
    Storage::fake('local');
    $superAdmin = maintenanceUser('super_admin');
    $dir = trim((string) config('backup.backup.name', 'SatkerCMS'), '/');
    $disk = Storage::disk('local');

    $oldest = $dir.'/2026-11-28-02-00-00.zip';
    $middle = $dir.'/2026-11-29-02-00-00.zip';
    $newest = $dir.'/2026-11-30-02-00-00.zip';

    $disk->put($oldest, str_repeat('a', 4096));
    $disk->put($middle, str_repeat('b', 8192));
    $disk->put($newest, str_repeat('c', 2048));

    touch($disk->path($oldest), time() - 7200);
    touch($disk->path($middle), time() - 3600);
    touch($disk->path($newest), time());

    // Delete single archive
    Livewire::actingAs($superAdmin)
        ->test(AuditAndBackupManager::class)
        ->set('tab', 'backup')
        ->assertSee('3 arsip')
        ->assertSee('2026-11-28-02-00-00.zip')
        ->call('deleteBackup', '2026-11-28-02-00-00.zip')
        ->assertSee('Arsip backup 2026-11-28-02-00-00.zip berhasil dihapus')
        ->assertDontSee('wire:key="backup-2026-11-28-02-00-00.zip"', false)
        ->assertSee('2 arsip');

    expect($disk->exists($oldest))->toBeFalse()
        ->and($disk->exists($middle))->toBeTrue()
        ->and($disk->exists($newest))->toBeTrue()
        ->and(Activity::query()->where('log_name', 'backup')->where('description', 'Menghapus arsip backup: 2026-11-28-02-00-00.zip')->exists())->toBeTrue();

    // Prune older archives, keeping only newest
    Livewire::actingAs($superAdmin)
        ->test(AuditAndBackupManager::class)
        ->set('tab', 'backup')
        ->call('pruneOldBackups')
        ->assertSee('1 arsip backup lama berhasil dihapus')
        ->assertSee('2026-11-30-02-00-00.zip')
        ->assertDontSee('2026-11-29-02-00-00.zip');

    expect($disk->exists($middle))->toBeFalse()
        ->and($disk->exists($newest))->toBeTrue()
        ->and(Activity::query()->where('log_name', 'backup')->where('description', 'like', 'Membersihkan 1 arsip backup lama%')->exists())->toBeTrue();
});

it('blocks non-super-admin users and rejects unsafe archive names on backup deletion and maintenance actions', function (): void {
    Storage::fake('local');
    $superAdmin = maintenanceUser('super_admin');
    $adminKonten = maintenanceUser('admin_konten');
    $dir = trim((string) config('backup.backup.name', 'SatkerCMS'), '/');
    Storage::disk('local')->put($dir.'/2026-11-30-02-00-00.zip', 'zip-data');

    // Non-super-admin blocked from deletion, pruning, migrations, and cache clearing
    Livewire::actingAs($adminKonten)
        ->test(AuditAndBackupManager::class)
        ->set('tab', 'backup')
        ->assertDontSee('Pemeliharaan Database')
        ->assertDontSee('Bersihkan Arsip Lama')
        ->call('deleteBackup', '2026-11-30-02-00-00.zip')
        ->assertForbidden();

    Livewire::actingAs($adminKonten)
        ->test(AuditAndBackupManager::class)
        ->call('pruneOldBackups')
        ->assertForbidden();

    Livewire::actingAs($adminKonten)
        ->test(AuditAndBackupManager::class)
        ->call('runDatabaseMigrations')
        ->assertForbidden();

    Livewire::actingAs($adminKonten)
        ->test(AuditAndBackupManager::class)
        ->call('clearApplicationCache')
        ->assertForbidden();

    // Path traversal rejected with 404 even for super_admin
    Livewire::actingAs($superAdmin)
        ->test(AuditAndBackupManager::class)
        ->call('deleteBackup', '../secret.zip')
        ->assertNotFound();

    Livewire::actingAs($superAdmin)
        ->test(AuditAndBackupManager::class)
        ->call('deleteBackup', '..\\evil.zip')
        ->assertNotFound();

    expect(Storage::disk('local')->exists($dir.'/2026-11-30-02-00-00.zip'))->toBeTrue();
});

it('runs database migrations and clears caches from the admin web panel and surfaces pending migration alerts on dashboard', function (): void {
    Storage::fake('local');
    SatkerSetting::factory()->setupCompleted()->create();
    $superAdmin = maintenanceUser('super_admin');
    $adminKonten = maintenanceUser('admin_konten');

    // Real service status and execution on fully migrated test DB (exercises Cache::lock + Artisan::call)
    $realService = app(DatabaseMaintenanceService::class);
    $realStatus = $realService->status();
    expect($realStatus['error'])->toBeNull()
        ->and($realStatus['pending_count'])->toBe(0)
        ->and($realStatus['ran_count'])->toBeGreaterThan(0);

    $realRun = $realService->runPendingMigrations();
    expect($realRun['ok'])->toBeTrue()
        ->and($realRun['ran_count'])->toBe(0)
        ->and($realRun['remaining_count'])->toBe(0);

    // Mock pending migration on service to test UI banner + web execution flow safely
    $mockService = Mockery::mock(DatabaseMaintenanceService::class);
    $mockService->shouldReceive('status')->andReturn([
        'pending' => ['2026_12_01_083514_add_soft_deletes_and_content_revisions_table'],
        'pending_count' => 1,
        'ran_count' => 26,
        'total_count' => 27,
        'database_driver' => 'mysql',
        'error' => null,
    ]);
    $mockService->shouldReceive('runPendingMigrations')->once()->andReturn([
        'ok' => true,
        'ran_count' => 1,
        'remaining_count' => 0,
        'output' => '2026_12_01_083514_add_soft_deletes_and_content_revisions_table .. DONE',
        'error' => null,
    ]);
    $mockService->shouldReceive('clearApplicationCaches')->once()->andReturn([
        'ok' => true,
        'output' => 'INFO Clearing cached bootstrap files.',
        'opcache_reset' => false,
        'error' => null,
    ]);
    $this->app->instance(DatabaseMaintenanceService::class, $mockService);

    // Dashboard shows pending migration banner to super_admin, not to admin_konten
    Livewire::actingAs($superAdmin)
        ->test(Dashboard::class)
        ->assertSee('1 migrasi database tertunda.')
        ->assertSee('Buka Pemeliharaan DB');

    Livewire::actingAs($adminKonten)
        ->test(Dashboard::class)
        ->assertDontSee('migrasi database tertunda');

    // Super Admin runs pending migrations & cache refresh directly from Audit & Backup panel
    Livewire::actingAs($superAdmin)
        ->test(AuditAndBackupManager::class)
        ->set('tab', 'backup')
        ->assertSee('1 Migrasi Tertunda')
        ->assertSee('2026_12_01_083514_add_soft_deletes_and_content_revisions_table')
        ->call('runDatabaseMigrations')
        ->assertSee('Berhasil menjalankan 1 migrasi database tertunda')
        ->assertSee('DONE')
        ->call('clearApplicationCache')
        ->assertSee('Cache aplikasi, tampilan, rute, dan konfigurasi berhasil disegarkan.');

    expect(Activity::query()->where('log_name', 'system')->where('description', 'Menjalankan migrasi database melalui Panel Admin')->exists())->toBeTrue()
        ->and(Activity::query()->where('log_name', 'system')->where('description', 'like', 'Menyegarkan cache konfigurasi%')->exists())->toBeTrue();
});

it('schedules lightweight daily database-only backup and excludes graphify and temp folders from backup config', function (): void {
    expect(config('backup.backup.source.files.exclude'))
        ->toContain(base_path('graphify-out'))
        ->toContain(storage_path('app/backup-temp'))
        ->and(config('backup.cleanup.default_strategy.delete_oldest_backups_when_using_more_megabytes_than'))
        ->toBeLessThanOrEqual(500);

    $this->artisan('schedule:list')
        ->expectsOutputToContain('backup:run --only-db')
        ->expectsOutputToContain('backup:clean')
        ->assertSuccessful();
});
