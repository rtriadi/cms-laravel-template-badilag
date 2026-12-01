<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Models\Page;
use App\Models\Post;
use App\Services\ImageOptimizerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CmsPruneTrashCommand extends Command
{
    protected $signature = 'cms:prune-trash {--days=30 : Usia minimum item di tempat sampah (hari)} {--dry-run : Simulasi tanpa menghapus permanen}';

    protected $description = 'Hapus permanen publikasi, halaman, dan dokumen PDF di Tempat Sampah yang lebih tua dari batas retensi.';

    public function handle(ImageOptimizerService $optimizer): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $posts = Post::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();
        $pages = Page::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();
        $docs = Document::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();

        if ($dryRun) {
            $this->info("[Dry Run] Siap hapus permanen (> {$days} hari): {$posts->count()} publikasi, {$pages->count()} halaman, {$docs->count()} dokumen.");

            return self::SUCCESS;
        }

        foreach ($posts as $post) {
            $img = $post->featured_image_path;
            $post->revisions()->delete();
            $post->forceDelete();
            if (is_string($img) && $img !== '') {
                $optimizer->deleteWithVariants($img);
            }
        }

        foreach ($pages as $page) {
            $page->revisions()->delete();
            $page->forceDelete();
        }

        foreach ($docs as $doc) {
            $filePath = $doc->file_path;
            $doc->forceDelete();
            if (is_string($filePath) && $filePath !== '') {
                Storage::disk('public')->delete($filePath);
                Storage::disk('local')->delete($filePath);
                Storage::disk('local')->delete('trash/'.ltrim($filePath, '/'));
            }
        }

        $this->info("Berhasil mengosongkan tempat sampah (> {$days} hari): {$posts->count()} publikasi, {$pages->count()} halaman, {$docs->count()} dokumen.");

        return self::SUCCESS;
    }
}
