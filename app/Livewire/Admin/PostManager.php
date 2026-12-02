<?php

namespace App\Livewire\Admin;

use App\Models\ContentRevision;
use App\Models\Post;
use App\Services\ImageOptimizerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('components.layouts.admin')]
class PostManager extends Component
{
    use WithFileUploads, WithPagination;

    public string $categoryFilter = '';

    public string $statusFilter = '';

    public string $search = '';

    /** @var array<int, int|string> */
    public array $selectedIds = [];

    public string $bulkAction = '';

    public bool $editorOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $title = '';

    public string $slug = '';

    public string $category = 'berita';

    public string $excerpt = '';

    public string $body = '';

    public mixed $featured_image = null;

    #[Locked]
    public ?string $existingFeaturedImagePath = null;

    public string $featured_image_alt = '';

    public bool $is_pinned = false;

    public bool $is_published = true;

    public bool $comments_enabled = true;

    public string $publishedAt = '';

    public string $expiresAt = '';

    public ?string $statusNotice = null;

    public function mount(): void
    {
        $this->authorizeAccess();

        $reqCategory = (string) request()->query('kategori', '');
        if ($reqCategory !== '' && array_key_exists($reqCategory, Post::categoryLabels())) {
            $this->category = $reqCategory;
            $this->editorOpen = true;
        }

        $editId = request()->integer('edit');
        if ($editId > 0 && Post::query()->whereKey($editId)->exists()) {
            $this->edit($editId);
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingCategoryFilter(): void
    {
        $this->selectedIds = [];
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->selectedIds = [];
        $this->resetPage();
    }

    public function updatedTitle(string $value): void
    {
        if ($this->editingId === null && $this->slug === '') {
            $this->slug = Str::slug($value);
        }
    }

    public function createNew(): void
    {
        $this->authorizeAccess();
        $this->resetForm();
        $this->editorOpen = true;
    }

    public function closeEditor(): void
    {
        $this->editorOpen = false;
    }

    public function edit(int $id): void
    {
        $this->authorizeAccess();
        $post = Post::query()->findOrFail($id);

        $this->editingId = $post->id;
        $this->title = $post->title;
        $this->slug = $post->slug;
        $this->category = $post->category;
        $this->excerpt = (string) ($post->excerpt ?? '');
        $this->body = $post->body;
        $this->featured_image_alt = (string) ($post->featured_image_alt ?? '');
        $this->existingFeaturedImagePath = $post->featured_image_path;
        $this->is_pinned = (bool) $post->is_pinned;
        $this->is_published = (bool) $post->is_published;
        $this->comments_enabled = (bool) ($post->comments_enabled ?? true);
        $this->publishedAt = $post->published_at?->format('Y-m-d\TH:i') ?? '';
        $this->expiresAt = $post->expires_at?->format('Y-m-d\TH:i') ?? '';
        $this->featured_image = null;
        $this->editorOpen = true;
    }

    public function save(): void
    {
        $this->authorizeAccess();

        $this->slug = Str::slug($this->slug ?: $this->title);

        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('posts', 'slug')->ignore($this->editingId)],
            'category' => ['required', Rule::in(array_keys(Post::categoryLabels()))],
            'body' => ['required', 'string'],
            'featured_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=8000,max_height=8000'],
            'featured_image_alt' => ['required_with:featured_image', 'nullable', 'string', 'max:255'],
            'publishedAt' => ['nullable', 'date'],
            'expiresAt' => ['nullable', 'date'],
        ], [
            'title.required' => 'Judul publikasi wajib diisi.',
            'body.required' => 'Isi konten publikasi wajib diisi.',
            'featured_image_alt.required_with' => 'Teks alternatif (alt text) gambar wajib diisi demi aksesibilitas WCAG.',
        ]);

        $existing = $this->editingId !== null ? Post::query()->findOrFail($this->editingId) : null;
        $oldImagePath = $existing?->featured_image_path;
        $imagePath = $oldImagePath;

        if ($this->featured_image !== null) {
            if (ImageOptimizerService::exceedsPixelLimit($this->featured_image)) {
                $this->addError('featured_image', 'Total piksel gambar melebihi batas aman 25 megapiksel.');

                return;
            }

            $imagePath = app(ImageOptimizerService::class)->storeOptimized($this->featured_image, 'posts', 1000, 82, 'public', [240, 400, 720]);
        }

        $resolvedPublishedAt = $this->publishedAt !== ''
            ? Carbon::parse($this->publishedAt)
            : ($this->is_published ? ($existing?->published_at ?? now()) : null);

        $data = [
            'title' => trim($this->title),
            'slug' => $this->slug,
            'category' => $this->category,
            'excerpt' => trim($this->excerpt) ?: null,
            'body' => $this->body,
            'featured_image_path' => $imagePath,
            'featured_image_alt' => trim($this->featured_image_alt) ?: null,
            'is_pinned' => $this->is_pinned,
            'is_published' => $this->is_published,
            'comments_enabled' => $this->comments_enabled,
            'expires_at' => $this->expiresAt !== '' ? Carbon::parse($this->expiresAt) : null,
            'published_at' => $resolvedPublishedAt,
            'author_id' => auth()->id(),
        ];

        if ($existing !== null) {
            ContentRevision::capture($existing, auth()->id(), 'Sebelum pembaruan publikasi');
            $existing->update($data);
            if ($this->featured_image !== null && is_string($oldImagePath) && $oldImagePath !== '' && $oldImagePath !== $imagePath) {
                app(ImageOptimizerService::class)->deleteWithVariants($oldImagePath);
            }
            $this->statusNotice = 'Publikasi berhasil diperbarui.';
        } else {
            Post::query()->create($data);
            $this->statusNotice = ($this->is_published && $resolvedPublishedAt !== null && $resolvedPublishedAt->isFuture())
                ? 'Publikasi berhasil dijadwalkan tayang pada '.$resolvedPublishedAt->format('d M Y, H:i').'.'
                : 'Publikasi baru berhasil ditambahkan.';
        }

        $this->resetForm();
        $this->editorOpen = false;
    }

    public function delete(int $id): void
    {
        $this->authorizeAccess();
        $post = Post::query()->findOrFail($id);
        $post->delete();
        $this->statusNotice = 'Publikasi dipindahkan ke Tempat Sampah.';
    }

    public function restore(int $id): void
    {
        $this->authorizeAccess();
        $post = Post::onlyTrashed()->findOrFail($id);
        $post->restore();

        activity('post')
            ->causedBy(auth()->user())
            ->performedOn($post)
            ->log('Memulihkan publikasi dari Tempat Sampah');

        $this->statusNotice = 'Publikasi berhasil dipulihkan dari Tempat Sampah.';
    }

    public function forceDelete(int $id): void
    {
        $this->authorizeForceDelete();
        $post = Post::onlyTrashed()->findOrFail($id);
        $oldImagePath = $post->featured_image_path;
        $post->revisions()->delete();
        $post->forceDelete();

        if (is_string($oldImagePath) && $oldImagePath !== '') {
            app(ImageOptimizerService::class)->deleteWithVariants($oldImagePath);
        }

        $this->statusNotice = 'Publikasi dihapus secara permanen.';
    }

    public function restoreRevision(int $revisionId): void
    {
        $this->authorizeAccess();
        abort_unless($this->editingId !== null, 404);

        $post = Post::query()->findOrFail($this->editingId);
        $revision = $post->revisions()->whereKey($revisionId)->firstOrFail();
        $snap = is_array($revision->snapshot) ? $revision->snapshot : [];

        ContentRevision::capture($post, auth()->id(), 'Sebelum pemulihan revisi #'.$revision->id);

        $post->update([
            'title' => (string) ($snap['title'] ?? $post->title),
            'category' => (string) ($snap['category'] ?? $post->category),
            'excerpt' => $snap['excerpt'] ?? $post->excerpt,
            'body' => (string) ($snap['body'] ?? $post->body),
            'featured_image_alt' => $snap['featured_image_alt'] ?? $post->featured_image_alt,
            'is_pinned' => (bool) ($snap['is_pinned'] ?? $post->is_pinned),
            'comments_enabled' => (bool) ($snap['comments_enabled'] ?? $post->comments_enabled),
        ]);

        $this->edit($post->id);
        $this->statusNotice = 'Versi revisi #'.$revision->id.' berhasil dipulihkan.';
    }

    public function applyBulkAction(): void
    {
        $this->authorizeAccess();

        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selectedIds), static fn (int $id): bool => $id > 0)));
        if ($ids === [] || $this->bulkAction === '') {
            return;
        }

        $this->validate([
            'bulkAction' => ['required', Rule::in(['publish', 'draft', 'pin', 'unpin', 'delete', 'restore', 'force_delete'])],
        ]);

        if ($this->bulkAction === 'restore') {
            $trashed = Post::onlyTrashed()->whereIn('id', $ids)->get();
            foreach ($trashed as $post) {
                $post->restore();
            }
            $count = $trashed->count();
            $this->selectedIds = [];
            $this->bulkAction = '';
            $this->statusNotice = "{$count} publikasi berhasil dipulihkan dari Tempat Sampah.";

            return;
        }

        if ($this->bulkAction === 'force_delete') {
            $this->authorizeForceDelete();
            $optimizer = app(ImageOptimizerService::class);
            $trashed = Post::onlyTrashed()->whereIn('id', $ids)->get();
            foreach ($trashed as $post) {
                $img = $post->featured_image_path;
                $post->revisions()->delete();
                $post->forceDelete();
                if (is_string($img) && $img !== '') {
                    $optimizer->deleteWithVariants($img);
                }
            }
            $count = $trashed->count();
            $this->selectedIds = [];
            $this->bulkAction = '';
            $this->statusNotice = "{$count} publikasi dihapus secara permanen.";

            return;
        }

        $posts = Post::query()->whereIn('id', $ids)->get();

        foreach ($posts as $post) {
            match ($this->bulkAction) {
                'publish' => $post->update([
                    'is_published' => true,
                    'published_at' => $post->published_at ?? now(),
                ]),
                'draft' => $post->update(['is_published' => false]),
                'pin' => $post->update(['is_pinned' => true]),
                'unpin' => $post->update(['is_pinned' => false]),
                'delete' => $post->delete(),
            };
        }

        $count = $posts->count();
        $this->selectedIds = [];
        $this->bulkAction = '';
        $this->statusNotice = "Aksi massal berhasil diterapkan pada {$count} publikasi.";
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->title = '';
        $this->slug = '';
        $this->category = 'berita';
        $this->excerpt = '';
        $this->body = '';
        $this->featured_image = null;
        $this->existingFeaturedImagePath = null;
        $this->featured_image_alt = '';
        $this->is_pinned = false;
        $this->is_published = true;
        $this->comments_enabled = true;
        $this->publishedAt = '';
        $this->expiresAt = '';
        $this->resetValidation();
    }

    private function authorizeAccess(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && ($user->can('manage-ppid-humas') || $user->hasAnyRole(['super_admin', 'admin_konten'])),
            403
        );
    }

    private function authorizeForceDelete(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && $user->hasAnyRole(['super_admin', 'admin_konten']),
            403
        );
    }

    public function render(): View
    {
        $this->authorizeAccess();

        $now = now();
        $agg = Post::query()
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN is_published = 1 THEN 1 ELSE 0 END), 0) as published, COALESCE(SUM(CASE WHEN is_published = 0 THEN 1 ELSE 0 END), 0) as draft, COALESCE(SUM(CASE WHEN is_pinned = 1 THEN 1 ELSE 0 END), 0) as pinned')
            ->first();

        $scheduledCount = Post::query()
            ->where('is_published', true)
            ->where('published_at', '>', $now)
            ->count();

        $trashedCount = Post::onlyTrashed()->count();

        $statusCounts = [
            'all' => (int) ($agg?->total ?? 0),
            'published' => (int) ($agg?->published ?? 0),
            'scheduled' => $scheduledCount,
            'draft' => (int) ($agg?->draft ?? 0),
            'pinned' => (int) ($agg?->pinned ?? 0),
            'trashed' => $trashedCount,
        ];

        $isTrashedView = $this->statusFilter === 'trashed';

        $baseQuery = $isTrashedView ? Post::onlyTrashed() : Post::query();

        $posts = $this->editorOpen
            ? null
            : $baseQuery
                ->select(['id', 'title', 'slug', 'category', 'featured_image_path', 'featured_image_alt', 'is_pinned', 'is_published', 'views_count', 'comments_enabled', 'published_at', 'expires_at', 'created_at', 'deleted_at'])
                ->withCount(['approvedComments', 'pendingComments'])
                ->when($this->categoryFilter !== '', fn ($q) => $q->where('category', $this->categoryFilter))
                ->when($this->statusFilter === 'published', fn ($q) => $q->where('is_published', true)->where(fn ($sub) => $sub->whereNull('published_at')->orWhere('published_at', '<=', $now)))
                ->when($this->statusFilter === 'scheduled', fn ($q) => $q->where('is_published', true)->where('published_at', '>', $now))
                ->when($this->statusFilter === 'draft', fn ($q) => $q->where('is_published', false))
                ->when($this->statusFilter === 'pinned', fn ($q) => $q->where('is_pinned', true))
                ->when(trim($this->search) !== '', function ($q): void {
                    $term = '%'.trim($this->search).'%';
                    $q->where(fn ($sub) => $sub->where('title', 'like', $term)->orWhere('slug', 'like', $term));
                })
                ->when($isTrashedView, fn ($q) => $q->orderByDesc('deleted_at'), fn ($q) => $q->orderByDesc('is_pinned')->orderByDesc('published_at')->orderByDesc('created_at'))
                ->paginate(20);

        $revisions = ($this->editorOpen && $this->editingId !== null)
            ? ContentRevision::query()
                ->with('creator:id,name')
                ->where('revisionable_type', Post::class)
                ->where('revisionable_id', $this->editingId)
                ->orderByDesc('id')
                ->limit(10)
                ->get()
            : collect();

        return view('livewire.admin.post-manager', [
            'posts' => $posts,
            'statusCounts' => $statusCounts,
            'categories' => Post::categoryLabels(),
            'isTrashedView' => $isTrashedView,
            'canForceDelete' => auth()->user()?->hasAnyRole(['super_admin', 'admin_konten']) ?? false,
            'revisions' => $revisions,
        ])->title('Berita & Publikasi');
    }
}
