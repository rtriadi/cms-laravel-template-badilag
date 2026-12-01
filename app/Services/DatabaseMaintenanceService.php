<?php

namespace App\Services;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseMaintenanceService
{
    private const MIGRATION_LOCK_KEY = 'cms:web-database-migrate';

    /**
     * @return list<string>
     */
    public function pendingMigrations(): array
    {
        $migrator = $this->migrator();
        $files = $migrator->getMigrationFiles($this->migrationPaths($migrator));
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }

    /**
     * @return array{
     *     pending: list<string>,
     *     pending_count: int,
     *     ran_count: int,
     *     total_count: int,
     *     database_driver: string,
     *     error: ?string
     * }
     */
    public function status(): array
    {
        try {
            $migrator = $this->migrator();
            $files = $migrator->getMigrationFiles($this->migrationPaths($migrator));
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = array_values(array_diff(array_keys($files), $ran));

            return [
                'pending' => $pending,
                'pending_count' => count($pending),
                'ran_count' => count($ran),
                'total_count' => count($files),
                'database_driver' => DB::getDriverName(),
                'error' => null,
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'pending' => [],
                'pending_count' => 0,
                'ran_count' => 0,
                'total_count' => 0,
                'database_driver' => (string) config('database.default', 'mysql'),
                'error' => 'Tidak dapat membaca status migrasi database: '.$e->getMessage(),
            ];
        }
    }

    /**
     * @return array{
     *     ok: bool,
     *     ran_count: int,
     *     remaining_count: int,
     *     output: string,
     *     error: ?string
     * }
     */
    public function runPendingMigrations(): array
    {
        $lock = Cache::lock(self::MIGRATION_LOCK_KEY, 120);

        if (! $lock->get()) {
            return [
                'ok' => false,
                'ran_count' => 0,
                'remaining_count' => count($this->pendingMigrations()),
                'output' => '',
                'error' => 'Proses migrasi database lain sedang berjalan. Tunggu beberapa detik lalu muat ulang status.',
            ];
        }

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }

            $pendingBefore = $this->pendingMigrations();
            $exitCode = Artisan::call('migrate', [
                '--force' => true,
                '--no-interaction' => true,
            ]);
            $output = $this->cleanOutput(Artisan::output());
            $pendingAfter = $this->pendingMigrations();

            if ($exitCode !== 0) {
                return [
                    'ok' => false,
                    'ran_count' => max(0, count($pendingBefore) - count($pendingAfter)),
                    'remaining_count' => count($pendingAfter),
                    'output' => $output,
                    'error' => 'Migrasi database selesai dengan kode galat ('.$exitCode.'). Periksa rincian log di bawah.',
                ];
            }

            try {
                Artisan::call('cache:clear', ['--no-interaction' => true]);
                Artisan::call('view:clear', ['--no-interaction' => true]);
            } catch (Throwable $cacheError) {
                report($cacheError);
            }

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            return [
                'ok' => true,
                'ran_count' => max(0, count($pendingBefore) - count($pendingAfter)),
                'remaining_count' => count($pendingAfter),
                'output' => $output,
                'error' => null,
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'ran_count' => 0,
                'remaining_count' => count($this->pendingMigrations()),
                'output' => '',
                'error' => 'Migrasi database gagal: '.$e->getMessage(),
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{
     *     ok: bool,
     *     output: string,
     *     opcache_reset: bool,
     *     error: ?string
     * }
     */
    public function clearApplicationCaches(): array
    {
        try {
            $exitCode = Artisan::call('optimize:clear', ['--no-interaction' => true]);
            $output = $this->cleanOutput(Artisan::output());
            $opcacheReset = false;

            if (function_exists('opcache_reset')) {
                $opcacheReset = @opcache_reset();
            }

            if ($exitCode !== 0) {
                return [
                    'ok' => false,
                    'output' => $output,
                    'opcache_reset' => $opcacheReset,
                    'error' => 'Pembersihan cache selesai dengan kode galat ('.$exitCode.').',
                ];
            }

            return [
                'ok' => true,
                'output' => $output,
                'opcache_reset' => $opcacheReset,
                'error' => null,
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'output' => '',
                'opcache_reset' => false,
                'error' => 'Gagal menyegarkan cache aplikasi: '.$e->getMessage(),
            ];
        }
    }

    private function migrator(): Migrator
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');

        return $migrator;
    }

    /**
     * @return list<string>
     */
    private function migrationPaths(Migrator $migrator): array
    {
        return array_values(array_unique(array_merge(
            [database_path('migrations')],
            $migrator->paths(),
        )));
    }

    private function cleanOutput(string $raw): string
    {
        $stripped = preg_replace('/\x1B\[[0-9;]*[A-Za-z]/', '', $raw);
        $normalized = trim(is_string($stripped) ? $stripped : $raw);

        if (mb_strlen($normalized) > 4000) {
            return mb_substr($normalized, 0, 4000)."\n...(dipotong)";
        }

        return $normalized;
    }
}
