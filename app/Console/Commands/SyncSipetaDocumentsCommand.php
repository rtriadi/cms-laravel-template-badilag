<?php

namespace App\Console\Commands;

use App\Models\SatkerSetting;
use App\Services\SipetaSyncService;
use Illuminate\Console\Command;

class SyncSipetaDocumentsCommand extends Command
{
    protected $signature = 'cms:sync-sipeta {--years=5 : Jumlah tahun terakhir yang disinkronkan dari SIPETA}';

    protected $description = 'Sinkronkan 14 kategori laporan publik SIPETA ke arsip dokumen SatkerCMS.';

    public function handle(SipetaSyncService $syncService): int
    {
        $satker = SatkerSetting::current();
        if ($satker === null || blank($satker->sipeta_base_url)) {
            $this->warn('URL aplikasi SIPETA belum diatur pada Pengaturan Satker. Melewati sinkronisasi.');

            return self::SUCCESS;
        }

        $years = max(1, min(10, (int) $this->option('years')));
        $this->info("Menyinkronkan laporan SIPETA ({$satker->sipeta_base_url}) untuk {$years} tahun terakhir...");

        $result = $syncService->sync($satker, $years);

        $this->info("Selesai: {$result['created']} baru, {$result['updated']} diperbarui, {$result['failed']} gagal ({$result['scanned_endpoints']} endpoint diperiksa).");

        return self::SUCCESS;
    }
}
