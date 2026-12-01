<?php

use App\Livewire\Admin\DocumentManager;
use App\Models\Document;
use App\Models\SatkerSetting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function paketAUser(string $role): User
{
    test()->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->assignRole($role);

    return $user;
}

it('streams published and private draft PDFs inline for authorized admins and enforces departmental RBAC', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    SatkerSetting::factory()->setupCompleted()->create();

    $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
    Storage::disk('local')->put('documents/lkjip/draft-lkjip.pdf', $pdfBytes);
    Storage::disk('public')->put('documents/lkjip/final-lkjip.pdf', $pdfBytes);

    $draftDoc = Document::factory()->create([
        'collection_type' => 'lkjip',
        'title' => 'Draf LKjIP 2026',
        'file_path' => 'documents/lkjip/draft-lkjip.pdf',
        'is_published' => false,
    ]);

    $publishedDoc = Document::factory()->create([
        'collection_type' => 'lkjip',
        'title' => 'Final LKjIP 2026',
        'file_path' => 'documents/lkjip/final-lkjip.pdf',
        'is_published' => true,
    ]);

    $sekre = paketAUser('operator_kesekretariatan');
    $kepaniteraan = paketAUser('operator_kepaniteraan');
    $penilai = paketAUser('penilai_internal');

    // Authorized departmental operator can preview draft PDF on private disk
    $draftResp = $this->actingAs($sekre)
        ->get(route('admin.documents.file', $draftDoc))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect((string) $draftResp->headers->get('Content-Disposition'))
        ->toContain('inline;')
        ->toContain('draf-lkjip-2026.pdf')
        ->and((string) $draftResp->headers->get('Cache-Control'))
        ->toContain('no-store');

    // Authorized operator can also preview published PDF on public disk
    $this->actingAs($sekre)
        ->get(route('admin.documents.file', $publishedDoc))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // DocumentManager lists both Lihat PDF link and Draf (Privat) badge
    Livewire::actingAs($sekre)
        ->test(DocumentManager::class)
        ->set('collectionFilter', 'lkjip')
        ->assertSee('Lihat PDF')
        ->assertSee('Draf (Privat)')
        ->assertSee(route('admin.documents.file', $draftDoc));

    // Cross-department operator and penilai_internal are forbidden with branded 403 view
    $this->actingAs($kepaniteraan)
        ->get(route('admin.documents.file', $draftDoc))
        ->assertForbidden()
        ->assertSee('Akses Ditolak')
        ->assertSee('Kembali ke Dashboard');

    $this->actingAs($penilai)
        ->get(route('admin.documents.file', $publishedDoc))
        ->assertForbidden();

    // Document without stored PDF returns 404
    $linkOnlyDoc = Document::factory()->create([
        'collection_type' => 'lkjip',
        'file_path' => null,
        'external_url' => 'https://drive.google.com/file/d/example',
        'is_published' => true,
    ]);

    $this->actingAs($sekre)
        ->get(route('admin.documents.file', $linkOnlyDoc))
        ->assertNotFound();
});

it('removes dead three/gsap files and dependencies cleanly from repository', function (): void {
    $pkg = json_decode((string) file_get_contents(base_path('package.json')), true, 512, JSON_THROW_ON_ERROR);
    $sharedCss = (string) file_get_contents(resource_path('css/shared.css'));

    expect(file_exists(resource_path('js/hero-3d.js')))->toBeFalse()
        ->and(file_exists(resource_path('js/motion-gsap.js')))->toBeFalse()
        ->and($pkg['dependencies'] ?? [])->not->toHaveKey('three')
        ->and($pkg['dependencies'] ?? [])->not->toHaveKey('gsap')
        ->and($sharedCss)->not->toContain('data-hero-3d-canvas');
});

it('provides branded 403 error template, public print stylesheet, CI workflow, and valid panduan PDF', function (): void {
    $error403 = (string) file_get_contents(resource_path('views/errors/403.blade.php'));
    $publicCss = (string) file_get_contents(resource_path('css/public.css'));
    $ciYaml = (string) file_get_contents(base_path('.github/workflows/ci.yml'));
    $pdfPath = base_path('panduan/PANDUAN-LENGKAP-SATKERCMS.pdf');

    expect($error403)
        ->toContain("@extends('errors.layout')")
        ->toContain('Akses Ditolak');

    expect($publicCss)
        ->toContain('@media print')
        ->toContain('@page')
        ->toContain('[data-mobile-bottom-bar]');

    expect($ciYaml)
        ->toContain('composer audit')
        ->toContain('vendor/bin/pint --test')
        ->toContain('CACHE_STORE: database');

    expect(is_file($pdfPath))->toBeTrue()
        ->and(str_starts_with((string) file_get_contents($pdfPath, false, null, 0, 8), '%PDF-'))->toBeTrue();
});
