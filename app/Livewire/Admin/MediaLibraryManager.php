<?php

namespace App\Livewire\Admin;

use App\Services\ImageOptimizerService;
use App\Services\MediaLibraryService;
use App\Support\SafeUpload;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.admin')]
class MediaLibraryManager extends Component
{
    use WithFileUploads;

    public string $folderFilter = '';

    public string $typeFilter = '';

    public string $usageFilter = '';

    public string $search = '';

    public mixed $uploadFile = null;

    public ?string $statusNotice = null;

    public ?string $errorNotice = null;

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function uploadMedia(ImageOptimizerService $optimizer): void
    {
        $this->authorizeView();
        $this->statusNotice = null;
        $this->errorNotice = null;

        $this->validate([
            'uploadFile' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ], [
            'uploadFile.required' => 'Pilih berkas gambar atau PDF terlebih dahulu.',
            'uploadFile.mimes' => 'Format berkas harus JPG, PNG, WEBP, atau PDF.',
            'uploadFile.max' => 'Ukuran berkas maksimal 10 MB.',
        ]);

        $ext = strtolower($this->uploadFile->getClientOriginalExtension());
        $isPdf = $ext === 'pdf' || $this->uploadFile->getMimeType() === 'application/pdf';

        if ($isPdf) {
            $pdfError = SafeUpload::validatePdf($this->uploadFile);
            if ($pdfError !== null) {
                $this->addError('uploadFile', $pdfError);

                return;
            }

            $storedPath = (string) $this->uploadFile->store('editor-media', 'public');
        } else {
            if (ImageOptimizerService::exceedsPixelLimit($this->uploadFile)) {
                $this->addError('uploadFile', 'Dimensi gambar melebihi batas aman maksimal 25 megapiksel.');

                return;
            }

            $storedPath = $optimizer->storeOptimized($this->uploadFile, 'editor-media', 1280, 82, 'public');
        }

        activity('document')
            ->causedBy(auth()->user())
            ->withProperties(['path' => $storedPath, 'is_pdf' => $isPdf])
            ->log('Mengunggah berkas baru melalui Pustaka Media');

        $this->uploadFile = null;
        $this->statusNotice = 'Berkas berhasil diunggah ke Pustaka Media (/storage/'.ltrim($storedPath, '/').').';
    }

    public function deleteMedia(string $path, MediaLibraryService $library): void
    {
        $this->authorizeCleanup();
        $this->statusNotice = null;
        $this->errorNotice = null;

        if (! $library->deleteFile($path)) {
            $this->errorNotice = 'Berkas tidak ditemukan atau jalur tidak valid.';

            return;
        }

        activity('document')
            ->causedBy(auth()->user())
            ->withProperties(['path' => $path])
            ->log('Menghapus berkas dari Pustaka Media');

        $this->statusNotice = 'Berkas berhasil dihapus dari penyimpanan publik.';
    }

    public function purgeOrphans(MediaLibraryService $library): void
    {
        $this->authorizeCleanup();
        $this->statusNotice = null;
        $this->errorNotice = null;

        $result = $library->purgeOrphans(dryRun: false);

        if ($result['deleted'] === 0) {
            $this->statusNotice = 'Tidak ada berkas yatim yang perlu dibersihkan.';

            return;
        }

        $freedLabel = $result['freed_bytes'] >= 1048576
            ? number_format($result['freed_bytes'] / 1048576, 2).' MB'
            : number_format($result['freed_bytes'] / 1024, 1).' KB';

        activity('document')
            ->causedBy(auth()->user())
            ->withProperties($result)
            ->log('Membersihkan berkas yatim di Pustaka Media');

        $this->statusNotice = "Berhasil menghapus {$result['deleted']} berkas yatim dan menghemat {$freedLabel} ruang penyimpanan.";
    }

    private function authorizeView(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && $user->hasAnyRole([
                'super_admin',
                'admin_konten',
                'operator_ppid_humas',
                'operator_kesekretariatan',
                'operator_kepaniteraan',
            ]),
            403
        );
    }

    private function authorizeCleanup(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && $user->hasAnyRole(['super_admin', 'admin_konten']),
            403
        );
    }

    public function render(MediaLibraryService $library): View
    {
        $this->authorizeView();

        $listing = $library->listMedia(
            folder: $this->folderFilter,
            type: $this->typeFilter,
            usage: $this->usageFilter,
            search: $this->search,
        );

        return view('livewire.admin.media-library-manager', [
            'items' => $listing['items'],
            'stats' => $listing['stats'],
            'folders' => MediaLibraryService::FOLDER_LABELS,
            'canCleanup' => auth()->user()?->hasAnyRole(['super_admin', 'admin_konten']) ?? false,
        ])->title('Pustaka Media');
    }
}
