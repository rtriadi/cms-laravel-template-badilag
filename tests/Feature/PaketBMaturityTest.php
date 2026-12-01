<?php

use App\Livewire\Admin\DocumentManager;
use App\Livewire\Admin\MediaLibraryManager;
use App\Livewire\Admin\PageManager;
use App\Livewire\Admin\PostManager;
use App\Livewire\Admin\ProfileSettings;
use App\Models\ContentRevision;
use App\Models\Document;
use App\Models\Page;
use App\Models\Post;
use App\Models\SatkerSetting;
use App\Models\User;
use App\Services\MediaLibraryService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function paketBUser(string $role, string $password = 'SandiLama#2026'): User
{
    test()->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create([
        'password' => bcrypt($password),
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->assignRole($role);

    return $user;
}

it('allows any authenticated operator to update own profile name, change password, and invalidate other sessions', function (): void {
    SatkerSetting::factory()->setupCompleted()->create();
    $operator = paketBUser('operator_ppid_humas', 'SandiLama#2026');
    $oldVersion = (int) $operator->session_version;

    $this->actingAs($operator)
        ->get(route('admin.profile'))
        ->assertOk()
        ->assertSee('Profil &amp; Kata Sandi', false);

    // Update name
    Livewire::actingAs($operator)
        ->test(ProfileSettings::class)
        ->set('name', 'Operator Humas Baru')
        ->call('updateProfile')
        ->assertHasNoErrors()
        ->assertSee('Nama profil berhasil diperbarui.');

    expect($operator->fresh()->name)->toBe('Operator Humas Baru');

    // Wrong current password rejected
    Livewire::actingAs($operator)
        ->test(ProfileSettings::class)
        ->set('current_password', 'SalahBanget#1')
        ->set('new_password', 'SandiBaruKuat#2026')
        ->set('new_password_confirmation', 'SandiBaruKuat#2026')
        ->call('updatePassword')
        ->assertHasErrors(['current_password']);

    // Valid password change updates hash & rotates session_version
    Livewire::actingAs($operator)
        ->test(ProfileSettings::class)
        ->set('current_password', 'SandiLama#2026')
        ->set('new_password', 'SandiBaruKuat#2026')
        ->set('new_password_confirmation', 'SandiBaruKuat#2026')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertSee('Kata sandi berhasil diperbarui.');

    $fresh = $operator->fresh();
    expect(Hash::check('SandiBaruKuat#2026', (string) $fresh->password))->toBeTrue()
        ->and((int) $fresh->session_version)->toBeGreaterThan($oldVersion);

    // Logout other sessions rotates version again
    $afterPwVersion = (int) $fresh->session_version;
    Livewire::actingAs($fresh)
        ->test(ProfileSettings::class)
        ->call('logoutOtherSessions')
        ->assertSee('Seluruh sesi pada perangkat lain telah dikeluarkan.');

    expect((int) $fresh->fresh()->session_version)->toBeGreaterThan($afterPwVersion);
});

it('supports SoftDeletes trash, restore, forceDelete RBAC, and content revisions on posts, pages, and documents', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    SatkerSetting::factory()->setupCompleted()->create();

    $superAdmin = paketBUser('super_admin');
    $humas = paketBUser('operator_ppid_humas');

    // 1. Post revisions + soft delete + restore + forceDelete RBAC
    Storage::disk('public')->put('posts/thumb.webp', 'webp-bytes');
    $post = Post::factory()->create([
        'title' => 'Judul Berita Versi 1',
        'slug' => 'berita-revisi-uji',
        'body' => '<p>Isi versi pertama</p>',
        'featured_image_path' => 'posts/thumb.webp',
        'is_published' => true,
        'published_at' => now(),
    ]);

    Livewire::actingAs($humas)
        ->test(PostManager::class)
        ->call('edit', $post->id)
        ->set('title', 'Judul Berita Versi 2')
        ->set('body', '<p>Isi versi kedua</p>')
        ->call('save')
        ->assertHasNoErrors();

    expect($post->fresh()->title)->toBe('Judul Berita Versi 2')
        ->and($post->revisions()->count())->toBe(1);

    $revId = $post->revisions()->first()->id;

    Livewire::actingAs($humas)
        ->test(PostManager::class)
        ->call('edit', $post->id)
        ->call('restoreRevision', $revId)
        ->assertHasNoErrors();

    expect($post->fresh()->title)->toBe('Judul Berita Versi 1')
        ->and($post->revisions()->count())->toBe(2);

    // Soft-delete moves to Trash while keeping thumbnail recoverable
    Livewire::actingAs($humas)->test(PostManager::class)->call('delete', $post->id);
    expect(Post::query()->find($post->id))->toBeNull()
        ->and(Post::onlyTrashed()->find($post->id))->not->toBeNull();
    Storage::disk('public')->assertExists('posts/thumb.webp');

    // Operator cannot forceDelete
    Livewire::actingAs($humas)->test(PostManager::class)->call('forceDelete', $post->id)->assertForbidden();

    // Restore works
    Livewire::actingAs($humas)->test(PostManager::class)->call('restore', $post->id);
    expect(Post::query()->find($post->id))->not->toBeNull();

    // Super admin forceDelete deletes permanently + cleans image
    Livewire::actingAs($superAdmin)->test(PostManager::class)->call('delete', $post->id);
    Livewire::actingAs($superAdmin)->test(PostManager::class)->call('forceDelete', $post->id);
    expect(Post::withTrashed()->find($post->id))->toBeNull()
        ->and(ContentRevision::query()->where('revisionable_id', $post->id)->where('revisionable_type', Post::class)->count())->toBe(0);
    Storage::disk('public')->assertMissing('posts/thumb.webp');

    // 2. Page revisions + soft delete + restore
    $page = Page::factory()->create([
        'title' => 'Profil Awal',
        'slug' => 'profil/uji-revisi',
        'is_published' => true,
        'blocks' => [['type' => 'richtext', 'heading' => 'H1', 'content' => '<p>Awal</p>']],
    ]);

    Livewire::actingAs($superAdmin)
        ->test(PageManager::class)
        ->call('edit', $page->id)
        ->set('title', 'Profil Diubah')
        ->call('save')
        ->assertHasNoErrors();

    $pageRev = $page->revisions()->firstOrFail();
    Livewire::actingAs($superAdmin)
        ->test(PageManager::class)
        ->call('edit', $page->id)
        ->call('restoreRevision', $pageRev->id);
    expect($page->fresh()->title)->toBe('Profil Awal');

    Livewire::actingAs($superAdmin)->test(PageManager::class)->call('delete', $page->id);
    expect(Page::onlyTrashed()->find($page->id))->not->toBeNull();
    Livewire::actingAs($superAdmin)->test(PageManager::class)->call('restore', $page->id);
    expect(Page::query()->find($page->id))->not->toBeNull();

    // 3. Document soft-delete quarantines PDF off public disk, restore brings it back, forceDelete deletes permanently
    Storage::disk('public')->put('documents/lkjip/uji-trash.pdf', "%PDF-1.4\n%%EOF");
    $doc = Document::factory()->create([
        'collection_type' => 'lkjip',
        'file_path' => 'documents/lkjip/uji-trash.pdf',
        'is_published' => true,
    ]);

    Livewire::actingAs($superAdmin)->test(DocumentManager::class)->call('delete', $doc->id);
    expect(Document::onlyTrashed()->find($doc->id))->not->toBeNull();
    Storage::disk('public')->assertMissing('documents/lkjip/uji-trash.pdf');
    Storage::disk('local')->assertExists('trash/documents/lkjip/uji-trash.pdf');

    Livewire::actingAs($superAdmin)->test(DocumentManager::class)->call('restore', $doc->id);
    expect(Document::query()->find($doc->id))->not->toBeNull();
    Storage::disk('public')->assertExists('documents/lkjip/uji-trash.pdf');
    Storage::disk('local')->assertMissing('trash/documents/lkjip/uji-trash.pdf');

    // Prune trash command removes old (>30d) items while preserving recent ones
    $oldPost = Post::factory()->create();
    $oldPost->delete();
    Post::withTrashed()->whereKey($oldPost->id)->update(['deleted_at' => now()->subDays(40)]);

    $recentPost = Post::factory()->create();
    $recentPost->delete();

    $this->artisan('cms:prune-trash', ['--days' => 30])->assertExitCode(0);
    expect(Post::withTrashed()->find($oldPost->id))->toBeNull()
        ->and(Post::onlyTrashed()->find($recentPost->id))->not->toBeNull();
});

it('supports future scheduled publishing and authorized draft previews without inflating view counts', function (): void {
    SatkerSetting::factory()->setupCompleted()->create();
    $humas = paketBUser('operator_ppid_humas');
    $superAdmin = paketBUser('super_admin');

    $futurePost = Post::factory()->create([
        'title' => 'Pengumuman Cuti Bersama Besok',
        'slug' => 'pengumuman-terjadwal-besok',
        'is_published' => true,
        'published_at' => now()->addDay(),
        'views_count' => 0,
    ]);

    $draftPage = Page::factory()->create([
        'title' => 'Halaman Draf Pratinjau',
        'slug' => 'profil/draf-pratinjau',
        'is_published' => false,
        'tingkat_scope' => 'all',
        'blocks' => [['type' => 'richtext', 'heading' => 'Draf', 'content' => '<p>Konten rahasia draf</p>']],
    ]);

    // Guests get 404 on scheduled post & draft page even with ?preview=1
    $this->get(route('public.posts.show', ['slug' => $futurePost->slug]))->assertNotFound();
    $this->get(route('public.posts.show', ['slug' => $futurePost->slug]).'?preview=1')->assertNotFound();
    $this->get(route('public.page', ['slug' => $draftPage->slug]).'?preview=1')->assertNotFound();

    // Authorized editor can preview scheduled post with noindex header & 0 view increment
    $this->actingAs($humas)
        ->get(route('public.posts.show', ['slug' => $futurePost->slug]).'?preview=1')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Mode Pratinjau Pengelola:')
        ->assertSee('Pengumuman Cuti Bersama Besok');

    expect((int) $futurePost->fresh()->views_count)->toBe(0);

    // Authorized editor can preview draft page
    $this->actingAs($superAdmin)
        ->get(route('public.page', ['slug' => $draftPage->slug]).'?preview=1')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Mode Pratinjau Pengelola:')
        ->assertSee('Halaman Draf Pratinjau');

    // Once scheduled published_at arrives, post becomes publicly live automatically
    $futurePost->update(['published_at' => now()->subMinute()]);
    $this->get(route('public.posts.show', ['slug' => $futurePost->slug]))
        ->assertOk()
        ->assertSee('Pengumuman Cuti Bersama Besok');
});

it('lists used vs orphan media, uploads safely, enforces cleanup RBAC, and purges orphans via UI and CLI', function (): void {
    Storage::fake('public');
    SatkerSetting::factory()->setupCompleted()->create();

    $superAdmin = paketBUser('super_admin');
    $humas = paketBUser('operator_ppid_humas');

    Storage::disk('public')->put('editor-media/used-doc.pdf', "%PDF-1.4\n%%EOF");
    Storage::disk('public')->put('editor-media/orphan-old.webp', 'orphan-bytes');
    Storage::disk('public')->put('posts/trashed-post-img.webp', 'trashed-bytes');

    Post::factory()->create([
        'body' => '<p><a href="/storage/editor-media/used-doc.pdf">Lampiran</a></p>',
        'is_published' => true,
        'published_at' => now(),
    ]);

    $trashedPost = Post::factory()->create([
        'featured_image_path' => 'posts/trashed-post-img.webp',
    ]);
    $trashedPost->delete();

    $listing = app(MediaLibraryService::class)->listMedia();
    expect($listing['stats']['total_files'])->toBe(3)
        ->and($listing['stats']['used_files'])->toBe(2)
        ->and($listing['stats']['orphan_files'])->toBe(1);

    // Operator can view & upload safe WebP image, but cannot delete or purge orphans
    Livewire::actingAs($humas)
        ->test(MediaLibraryManager::class)
        ->assertSee('used-doc.pdf')
        ->assertSee('orphan-old.webp')
        ->set('uploadFile', UploadedFile::fake()->image('infografis.png', 800, 600))
        ->call('uploadMedia')
        ->assertHasNoErrors();

    Livewire::actingAs($humas)
        ->test(MediaLibraryManager::class)
        ->call('purgeOrphans')
        ->assertForbidden();

    // Super admin can purge orphans cleanly via CLI dry-run then real cleanup
    $this->artisan('cms:cleanup-media', ['--dry-run' => true])->assertExitCode(0);
    Storage::disk('public')->assertExists('editor-media/orphan-old.webp');

    Livewire::actingAs($superAdmin)
        ->test(MediaLibraryManager::class)
        ->call('purgeOrphans')
        ->assertHasNoErrors();

    Storage::disk('public')->assertMissing('editor-media/orphan-old.webp');
    Storage::disk('public')->assertExists('editor-media/used-doc.pdf');
    Storage::disk('public')->assertExists('posts/trashed-post-img.webp');
});
