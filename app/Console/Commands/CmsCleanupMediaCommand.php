<?php

namespace App\Console\Commands;

use App\Services\MediaLibraryService;
use Illuminate\Console\Command;

class CmsCleanupMediaCommand extends Command
{
    protected $signature = 'cms:cleanup-media {--dry-run : Tampilkan jumlah berkas yatim tanpa menghapus}';

    protected $description = 'Bersihkan berkas gambar dan PDF yatim di storage publik yang tidak lagi dipakai di database.';

    public function handle(MediaLibraryService $library): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $library->purgeOrphans($dryRun);

        $sizeKb = number_format($result['freed_bytes'] / 1024, 1);

        if ($result['deleted'] === 0) {
            $this->info('Tidak ditemukan berkas media yatim.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("[Dry Run] Ditemukan {$result['deleted']} berkas yatim ({$sizeKb} KB) siap dihapus.");

            return self::SUCCESS;
        }

        $this->info("Berhasil menghapus {$result['deleted']} berkas yatim dan menghemat {$sizeKb} KB.");

        return self::SUCCESS;
    }
}
