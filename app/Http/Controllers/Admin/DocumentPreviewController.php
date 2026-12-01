<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentPreviewController extends Controller
{
    public function __invoke(Request $request, Document $document): StreamedResponse
    {
        $user = $request->user();

        abort_unless(
            $user !== null && $user->hasAnyRole([
                'super_admin',
                'admin_konten',
                'operator_kesekretariatan',
                'operator_kepaniteraan',
                'operator_ppid_humas',
            ]),
            403
        );

        if (! $user->hasAnyRole(['super_admin', 'admin_konten'])) {
            $permMap = Document::collectionPermissions();
            $requiredPermission = $permMap[$document->collection_type] ?? null;

            abort_unless($requiredPermission !== null && $user->can($requiredPermission), 403);
        }

        $path = ltrim((string) ($document->file_path ?? ''), '/');
        abort_unless($path !== '' && ! str_contains($path, '..'), 404);

        $primaryDiskName = $document->is_published ? 'public' : 'local';
        $fallbackDiskName = $document->is_published ? 'local' : 'public';

        $disk = Storage::disk($primaryDiskName);
        if (! $disk->exists($path)) {
            $disk = Storage::disk($fallbackDiskName);
        }

        abort_unless($disk->exists($path), 404);

        $safeSlug = Str::slug($document->title !== '' ? $document->title : 'dokumen-satker');
        $filename = ($safeSlug !== '' ? $safeSlug : 'dokumen-satker').'.pdf';

        $cacheControl = $document->is_published
            ? 'private, max-age=300'
            : 'private, no-store, no-cache, must-revalidate, max-age=0';

        return $disk->response($path, $filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cacheControl,
        ]);
    }
}
