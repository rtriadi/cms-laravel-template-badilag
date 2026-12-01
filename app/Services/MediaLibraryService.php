<?php

namespace App\Services;

use App\Models\HomeSlider;
use App\Models\Official;
use App\Models\Page;
use App\Models\Post;
use App\Models\SatkerSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class MediaLibraryService
{
    /**
     * Public storage directories managed by SatkerCMS Media Library.
     *
     * @var array<int, string>
     */
    public const array MANAGED_DIRS = [
        'editor-media',
        'posts',
        'sliders',
        'satker',
    ];

    public const array FOLDER_LABELS = [
        'editor-media' => 'Editor Konten (TinyMCE)',
        'posts' => 'Gambar Unggulan Publikasi',
        'sliders' => 'Banner Slider Beranda',
        'satker' => 'Logo & Foto Gedung Satker',
    ];

    /**
     * List primary media files across managed directories along with usage counts and disk totals.
     *
     * @return array{
     *     items: array<int, array{
     *         path: string,
     *         url: string,
     *         name: string,
     *         folder: string,
     *         type: string,
     *         size: int,
     *         modified: int,
     *         usage_count: int,
     *         is_orphan: bool,
     *     }>,
     *     stats: array{
     *         total_files: int,
     *         total_bytes: int,
     *         used_files: int,
     *         orphan_files: int,
     *         orphan_bytes: int,
     *     }
     * }
     */
    public function listMedia(
        string $folder = '',
        string $type = '',
        string $usage = '',
        string $search = '',
    ): array {
        $disk = Storage::disk('public');
        $references = $this->buildReferencedPaths();

        $allItems = [];
        $stats = [
            'total_files' => 0,
            'total_bytes' => 0,
            'used_files' => 0,
            'orphan_files' => 0,
            'orphan_bytes' => 0,
        ];

        $variantSizesByBase = [];
        $rawFilesByDir = [];

        foreach (self::MANAGED_DIRS as $dir) {
            if (! $disk->exists($dir)) {
                continue;
            }

            $files = $disk->allFiles($dir);
            $rawFilesByDir[$dir] = $files;

            foreach ($files as $file) {
                $normalized = ltrim(str_replace('\\', '/', $file), '/');
                $parentPath = $this->resolveVariantParent($normalized);
                if ($parentPath !== null) {
                    $variantSizesByBase[$parentPath] = ($variantSizesByBase[$parentPath] ?? 0) + (int) $disk->size($normalized);
                }
            }
        }

        foreach ($rawFilesByDir as $dir => $files) {
            foreach ($files as $file) {
                $normalized = ltrim(str_replace('\\', '/', $file), '/');
                if ($this->resolveVariantParent($normalized) !== null) {
                    continue;
                }

                $ext = strtolower((string) pathinfo($normalized, PATHINFO_EXTENSION));
                $itemType = $ext === 'pdf' ? 'pdf' : 'image';
                $size = (int) $disk->size($normalized) + (int) ($variantSizesByBase[$normalized] ?? 0);
                $modified = (int) $disk->lastModified($normalized);
                $usageCount = (int) ($references[$normalized] ?? 0);
                $isOrphan = $usageCount === 0;

                $stats['total_files']++;
                $stats['total_bytes'] += $size;
                if ($isOrphan) {
                    $stats['orphan_files']++;
                    $stats['orphan_bytes'] += $size;
                } else {
                    $stats['used_files']++;
                }

                $allItems[] = [
                    'path' => $normalized,
                    'url' => '/storage/'.$normalized,
                    'name' => basename($normalized),
                    'folder' => $dir,
                    'type' => $itemType,
                    'size' => $size,
                    'modified' => $modified,
                    'usage_count' => $usageCount,
                    'is_orphan' => $isOrphan,
                ];
            }
        }

        $needle = mb_strtolower(trim($search));

        $filtered = array_values(array_filter(
            $allItems,
            static function (array $item) use ($folder, $type, $usage, $needle): bool {
                if ($folder !== '' && $item['folder'] !== $folder) {
                    return false;
                }
                if ($type !== '' && $item['type'] !== $type) {
                    return false;
                }
                if ($usage === 'orphan' && ! $item['is_orphan']) {
                    return false;
                }
                if ($usage === 'used' && $item['is_orphan']) {
                    return false;
                }
                if ($needle !== '' && ! str_contains(mb_strtolower($item['name'].' '.$item['path']), $needle)) {
                    return false;
                }

                return true;
            }
        ));

        usort($filtered, static fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return [
            'items' => $filtered,
            'stats' => $stats,
        ];
    }

    public function deleteFile(string $relativePath): bool
    {
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return false;
        }

        $isManaged = false;
        foreach (self::MANAGED_DIRS as $dir) {
            if (str_starts_with($clean, $dir.'/')) {
                $isManaged = true;
                break;
            }
        }

        if (! $isManaged) {
            return false;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($clean)) {
            return false;
        }

        app(ImageOptimizerService::class)->deleteWithVariants($clean, 'public');
        if ($disk->exists($clean)) {
            $disk->delete($clean);
        }

        return true;
    }

    /**
     * Delete all unreferenced media files (and their WebP responsive variants) from public storage.
     *
     * @return array{deleted: int, freed_bytes: int}
     */
    public function purgeOrphans(bool $dryRun = false): array
    {
        $listing = $this->listMedia(usage: 'orphan');
        $deleted = 0;
        $freedBytes = 0;

        foreach ($listing['items'] as $item) {
            if ($dryRun) {
                $deleted++;
                $freedBytes += $item['size'];

                continue;
            }

            if ($this->deleteFile($item['path'])) {
                $deleted++;
                $freedBytes += $item['size'];
            }
        }

        return [
            'deleted' => $deleted,
            'freed_bytes' => $freedBytes,
        ];
    }

    /**
     * Build a map of relative public storage paths to their database reference counts.
     * Includes soft-deleted posts and pages so trashed items remain safely restorable.
     *
     * @return array<string, int>
     */
    public function buildReferencedPaths(): array
    {
        $refs = [];
        $register = static function (?string $path) use (&$refs): void {
            if (! is_string($path) || trim($path) === '') {
                return;
            }
            $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
            if (str_starts_with($normalized, 'storage/')) {
                $normalized = substr($normalized, strlen('storage/'));
            }
            $refs[$normalized] = ($refs[$normalized] ?? 0) + 1;
        };

        $extractFromContent = static function (?string $content) use ($register): void {
            if (! is_string($content) || $content === '') {
                return;
            }
            $dirPattern = implode('|', array_map(static fn (string $d): string => preg_quote($d, '#'), self::MANAGED_DIRS));
            if (preg_match_all('#(?:/storage/)?((?:'.$dirPattern.')/[A-Za-z0-9._/\-]+)#', $content, $matches)) {
                foreach ($matches[1] as $found) {
                    $register($found);
                }
            }
        };

        Post::withTrashed()->select(['featured_image_path', 'body'])->chunk(100, static function ($posts) use ($register, $extractFromContent): void {
            foreach ($posts as $post) {
                $register($post->featured_image_path);
                $extractFromContent($post->body);
            }
        });

        Page::withTrashed()->select(['blocks'])->chunk(100, static function ($pages) use ($extractFromContent): void {
            foreach ($pages as $page) {
                if (is_array($page->blocks)) {
                    $encoded = json_encode($page->blocks);
                    if (is_string($encoded)) {
                        $extractFromContent($encoded);
                    }
                }
            }
        });

        HomeSlider::query()->pluck('image_path')->each(static fn (?string $p) => $register($p));

        $satker = SatkerSetting::query()->first(['logo_path', 'favicon_path', 'foto_gedung_path']);
        if ($satker !== null) {
            $register($satker->logo_path);
            $register($satker->favicon_path);
            $register($satker->foto_gedung_path);
        }

        if (Schema::hasTable('officials') && Schema::hasColumn('officials', 'photo_path')) {
            Official::query()->whereNotNull('photo_path')->pluck('photo_path')->each(static fn (?string $p) => $register($p));
        }

        return $refs;
    }

    private function resolveVariantParent(string $relativePath): ?string
    {
        if (preg_match('/^(.+)-(?:128|400|480|720|800|1280)w\.webp$/i', $relativePath, $matches) === 1) {
            return $matches[1].'.webp';
        }

        return null;
    }
}
