<?php

use App\Models\Document;
use App\Models\Page;
use App\Models\SatkerSetting;
use App\Services\CctvEmbedProbeService;
use App\Services\SimtepaJsonService;
use App\Services\SipetaSyncService;
use App\Services\SipetaViewService;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SatkerDefaultContentSeeder;
use Database\Seeders\SinovaCriteriaSeeder;
use Illuminate\Support\Facades\Http;

function seedNativeIntegrationPortal(array $overrides = []): SatkerSetting
{
    app(RoleAndPermissionSeeder::class)->run();
    $satker = SatkerSetting::factory()->setupCompleted()->create(array_merge([
        'nama_satker' => 'Pengadilan Agama Gorontalo',
        'jenis_badan' => 'PA',
        'tingkat' => 'pertama',
        'is_tingkat_locked' => true,
        'sipp_url' => 'https://sipp.pa-gorontalo.go.id',
        'simtepa_pegawai_url' => 'https://simtepa.mahkamahagung.go.id/share/profil_ketua/html/a87bd82962cda7f528247a68ee4ac2a5',
        'simtepa_struktur_url' => 'https://simtepa.mahkamahagung.go.id/share/struktur_organisasi/a87bd82962cda7f528247a68ee4ac2a5',
        'cctv_aco_url' => 'https://cctv.badilag.net/display/satker/cc7008afd87c3973a92f2b8c73effdb2',
        'cctv_aco_embeddable' => false,
        'sipeta_base_url' => 'https://sipeta.pa-gorontalo.go.id',
    ], $overrides));
    app(SinovaCriteriaSeeder::class)->run();
    app(SatkerDefaultContentSeeder::class)->run('pertama');

    return $satker;
}

it('probes cctv embeddability safely and avoids broken iframes on non-embeddable hosts', function (): void {
    config()->set('satker.cctv_probe_in_tests', true);

    Http::fake([
        'https://stream-blocked.example.test/*' => Http::response('', 200, ['X-Frame-Options' => 'SAMEORIGIN']),
        'https://stream-csp.example.test/*' => Http::response('', 200, ['Content-Security-Policy' => "frame-ancestors 'none'"]),
        'https://stream-ok.example.test/*' => Http::response('', 200),
    ]);

    $probe = app(CctvEmbedProbeService::class);

    expect($probe->isEmbeddable('https://cctv.badilag.net/display/satker/abc'))->toBeFalse()
        ->and($probe->isEmbeddable('https://stream-blocked.example.test/cam'))->toBeFalse()
        ->and($probe->isEmbeddable('https://stream-csp.example.test/cam'))->toBeFalse()
        ->and($probe->isEmbeddable('https://stream-ok.example.test/cam'))->toBeTrue()
        ->and($probe->isEmbeddable('http://127.0.0.1/cam'))->toBeFalse()
        ->and($probe->isEmbeddable('https://www.youtube.com/watch?v=dQw4w9WgXcQ'))->toBeTrue()
        ->and($probe->normalizeEmbedUrl('https://youtu.be/dQw4w9WgXcQ'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&mute=1&rel=0');

    $satker = seedNativeIntegrationPortal();

    // Default cctv.badilag.net: zero iframe rendered, smart popup launcher ready
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-cctv-embeddable="0"', false)
        ->assertSee('data-cctv-popup', false)
        ->assertDontSee('data-cctv-iframe', false);

    // Optional satker YouTube Live stream: inline embed player enabled
    $satker->update(['cctv_stream_url' => 'https://www.youtube.com/live/dQw4w9WgXcQ']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-cctv-embeddable="1"', false)
        ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&amp;mute=1&amp;rel=0', false)
        ->assertSee('data-cctv-iframe', false);
});

it('renders native SIPP jadwal, statistik, perkara in consistent 2-column layout and homepage live schedules', function (): void {
    config()->set('satker.sipp_fetch_in_tests', true);

    $jadwalHtml = <<<'HTML'
    <table id="tablePerkaraAll">
        <tr><th>No</th><th>Tanggal</th><th>Nomor Perkara</th><th>Sidang Keliling</th><th>Ruangan</th><th>Agenda</th><th>Detil</th></tr>
        <tr>
            <td>1</td>
            <td>Selasa, 01 Des. 2026</td>
            <td>670/Pdt.G/2026/PA.Gtlo</td>
            <td>TIDAK</td>
            <td>Ruang Sidang 1</td>
            <td>Sidang Pertama</td>
            <td><a href="#" onclick="detilSidang('abc123')">[detil]</a></td>
        </tr>
        <tr>
            <td>2</td>
            <td>Selasa, 01 Des. 2026</td>
            <td>369/Pdt.P/2026/PA.Gtlo</td>
            <td>YA</td>
            <td>Balai Kecamatan</td>
            <td>Pembuktian</td>
            <td><a href="#" onclick="detilSidang('def456')">[detil]</a></td>
        </tr>
    </table>
    HTML;

    $statsHtml = <<<'HTML'
    <form>
        <select name="bulan"><option value="12" selected>Desember</option></select>
        <select name="tahun"><option value="2026" selected>2026</option><option value="2025">2025</option></select>
    </form>
    <table id="tablePerkaraAll">
        <tr><th>No</th><th>Klasifikasi</th><th>Sisa Lalu</th><th>Masuk</th><th>Putus</th><th>Minutasi</th><th>Belum Min</th><th>Sisa</th></tr>
        <tr><td>1</td><td>Cerai Gugat</td><td>12</td><td>28</td><td>30</td><td>27</td><td>3</td><td>10</td></tr>
        <tr><td>2</td><td>Dispensasi Kawin</td><td>2</td><td>6</td><td>5</td><td>5</td><td>0</td><td>3</td></tr>
        <tr><td>3</td><td>Wakaf</td><td>0</td><td>0</td><td>0</td><td>0</td><td>0</td><td>0</td></tr>
    </table>
    HTML;

    $casesHtml = <<<'HTML'
    <table id="tablePerkaraAll">
        <tr><th>No</th><th>Nomor</th><th>Register</th><th>Klasifikasi</th><th>Para Pihak</th><th>Status</th><th>Lama</th><th>Link</th></tr>
        <tr>
            <td>1</td>
            <td>670/Pdt.G/2026/PA.Gtlo</td>
            <td>26 Nov 2026</td>
            <td>Cerai Gugat</td>
            <td>Penggugat: Disamarkan Tergugat: Disamarkan</td>
            <td>Sidang pertama</td>
            <td>5 Hari</td>
            <td><a href="https://sipp.pa-gorontalo.go.id/show_detil/xyz999">[detil]</a></td>
        </tr>
    </table>
    HTML;

    Http::fake([
        'https://sipp.pa-gorontalo.go.id/list_jadwal_sidang*' => Http::response($jadwalHtml, 200),
        'https://sipp.pa-gorontalo.go.id/statistik_perkara*' => Http::response($statsHtml, 200),
        'https://sipp.pa-gorontalo.go.id/list_perkara*' => Http::response($casesHtml, 200),
    ]);

    seedNativeIntegrationPortal();

    // Homepage live SIPP schedules tab
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('670/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Ruang Sidang 1')
        ->assertSee('Semua Jadwal SIPP');

    // Jadwal Sidang native view + consistent 2-column layout (8/4) + zero raw iframe + no per-row Detil link
    $this->get('/halaman/layanan-hukum/jadwal-sidang')
        ->assertOk()
        ->assertSee('Jadwal Sidang SIPP (2 agenda)')
        ->assertSee('670/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Sidang Keliling')
        ->assertDontSee('detil_jadwal_sidang')
        ->assertSee('lg:col-span-8', false)
        ->assertSee('lg:col-span-4', false)
        ->assertSee('Layanan PTSP &amp; Bantuan Hukum', false)
        ->assertDontSee('<iframe', false);

    // Statistik Perkara native KPI + chart + table in 2-column layout
    $this->get('/halaman/layanan-hukum/statistik-perkara')
        ->assertOk()
        ->assertSee('Statistik SIPP: Desember 2026')
        ->assertSee('Cerai Gugat')
        ->assertSee('Dispensasi Kawin')
        ->assertSee('72.9%')
        ->assertSee('lg:col-span-8', false)
        ->assertSee('lg:col-span-4', false)
        ->assertDontSee('<iframe', false);

    // Daftar Perkara SIPP native view + search in 2-column layout + no per-row Detil link
    $this->get('/halaman/layanan-hukum/sipp?sipp_q=670')
        ->assertOk()
        ->assertSee('Penelusuran Perkara SIPP (1 perkara ditampilkan)')
        ->assertSee('670/Pdt.G/2026/PA.Gtlo')
        ->assertDontSee('show_detil')
        ->assertSee('lg:col-span-8', false)
        ->assertSee('lg:col-span-4', false)
        ->assertDontSee('<iframe', false);
});

it('parses SIMTEPA Perma 7/2015 organization chart natively without hidden duplicates or raw iframe', function (): void {
    config()->set('satker.simtepa_fetch_in_tests', true);

    $strukturHtml = <<<'HTML'
    <div class="legend-sub">Berdasarkan Perma Nomor 7 Tahun 2015</div>
    <div class="tree">
        <ul>
            <li>
                <a href="#">
                    <span>Ketua</span>
                    <img src="https://img.badilag.net/cache/foto_formal/300/ketua.jpg" />
                    <font class="detail">Dr. Ahmad Ketua, S.H., M.H.</font>
                </a>
                <ul>
                    <li class="hidden-hakim">
                        <a href="#">
                            <span>Hakim</span>
                            <table><tr><td><img src="h1.jpg" /></td><td>Duplikat Tersembunyi</td></tr></table>
                        </a>
                    </li>
                    <li>
                        <a href="#">
                            <span>Wakil Ketua</span>
                            <font class="detail">Dra. Siti Wakil, M.H.</font>
                        </a>
                    </li>
                    <li>
                        <a href="#">
                            <span>Hakim</span>
                            <table>
                                <tr><td><img src="h1.jpg" /></td><td>Drs. Hakim Pertama, M.H.</td></tr>
                                <tr><td><img src="h2.jpg" /></td><td>Hj. Hakim Kedua, S.Ag.</td></tr>
                            </table>
                        </a>
                    </li>
                    <li>
                        <a href="#">
                            <span>Panitera</span>
                            <font class="detail">H. Panitera Utama, S.H.</font>
                        </a>
                        <ul>
                            <li>
                                <a href="#">
                                    <span>Panitera Muda Gugatan</span>
                                    <font class="detail">Panmud Gugatan, S.H.</font>
                                </a>
                            </li>
                            <li>
                                <a href="#">
                                    <span>Kelompok Jabatan Fungsional</span>
                                    <div class="list-scroll">
                                        <div>
                                            <div class="group-label">Panitera Pengganti 1</div>
                                            <table><tr><td></td><td>PP Satu, S.H.</td></tr></table>
                                        </div>
                                    </div>
                                </a>
                            </li>
                        </ul>
                    </li>
                    <li>
                        <a href="#">
                            <span>Sekretaris</span>
                            <font class="detail">Sekretaris Satker, S.E.</font>
                        </a>
                        <ul>
                            <li>
                                <a href="#">
                                    <span>Kepala Sub Bagian Umum dan Keuangan</span>
                                    <font class="detail">Kasubbag Umum, S.Kom.</font>
                                </a>
                            </li>
                            <li>
                                <a href="#">
                                    <span>Fungsional &amp; Pelaksana</span>
                                    <table><tr><td></td><td>Pranata Komputer, S.Kom.</td></tr></table>
                                </a>
                            </li>
                        </ul>
                    </li>
                </ul>
            </li>
        </ul>
    </div>
    HTML;

    $service = app(SimtepaJsonService::class);
    $parsed = $service->parseOrganizationTreeHtml($strukturHtml, 'https://simtepa.mahkamahagung.go.id/share/struktur_organisasi/test');

    expect($parsed['ketua']['name'])->toBe('Dr. Ahmad Ketua, S.H., M.H.')
        ->and($parsed['wakil']['name'])->toBe('Dra. Siti Wakil, M.H.')
        ->and($parsed['hakim'])->toHaveCount(2)
        ->and(collect($parsed['hakim'])->pluck('name')->all())->not->toContain('Duplikat Tersembunyi')
        ->and($parsed['panitera']['name'])->toBe('H. Panitera Utama, S.H.')
        ->and($parsed['panmud'])->toHaveCount(1)
        ->and($parsed['kepaniteraan_groups'][0]['label'])->toBe('Panitera Pengganti')
        ->and($parsed['sekretaris']['name'])->toBe('Sekretaris Satker, S.E.')
        ->and($parsed['kasubbag'])->toHaveCount(1)
        ->and($parsed['kesekretariatan_members'])->toHaveCount(1);

    Http::fake([
        'https://simtepa.mahkamahagung.go.id/share/struktur_organisasi/*' => Http::response($strukturHtml, 200),
    ]);

    seedNativeIntegrationPortal();

    $this->get('/halaman/profil/struktur-organisasi')
        ->assertOk()
        ->assertSee('Bagan Struktur Organisasi (SIMTEPA)')
        ->assertSee('Dr. Ahmad Ketua, S.H., M.H.')
        ->assertSee('Dra. Siti Wakil, M.H.')
        ->assertSee('Drs. Hakim Pertama, M.H.')
        ->assertSee('H. Panitera Utama, S.H.')
        ->assertSee('Sekretaris Satker, S.E.')
        ->assertSee('Garis Tanggung Jawab')
        ->assertSee('Garis Koordinasi')
        ->assertDontSee('Duplikat Tersembunyi')
        ->assertSee('lg:col-span-8', false)
        ->assertSee('lg:col-span-4', false)
        ->assertDontSee('<iframe', false);
});

it('paginates SIPP schedules and cases strictly 10 items per page with page navigation', function (): void {
    config()->set('satker.sipp_fetch_in_tests', true);

    $scheduleRows = '';
    for ($i = 1; $i <= 14; $i++) {
        $num = 100 + $i;
        $scheduleRows .= "<tr><td>{$i}</td><td>Selasa, 01 Des. 2026</td><td>{$num}/Pdt.G/2026/PA.Gtlo</td><td>TIDAK</td><td>Ruang Sidang 1</td><td>Sidang ke-{$i}</td><td></td></tr>";
    }

    $caseRows = '';
    for ($i = 1; $i <= 12; $i++) {
        $num = 500 + $i;
        $caseRows .= "<tr><td>{$i}</td><td>{$num}/Pdt.G/2026/PA.Gtlo</td><td>26 Nov 2026</td><td>Cerai Gugat</td><td>Penggugat: Disamarkan</td><td>Sidang pertama</td><td>5 Hari</td><td></td></tr>";
    }

    Http::fake([
        'https://sipp.pa-gorontalo.go.id/list_jadwal_sidang*' => Http::response("<table id=\"tablePerkaraAll\"><tr><th>No</th><th>Tgl</th><th>Nomor</th><th>Keliling</th><th>Ruang</th><th>Agenda</th><th>Detil</th></tr>{$scheduleRows}</table>", 200),
        'https://sipp.pa-gorontalo.go.id/list_perkara*' => Http::response("<table id=\"tablePerkaraAll\"><tr><th>No</th><th>Nomor</th><th>Reg</th><th>Klas</th><th>Pihak</th><th>Status</th><th>Lama</th><th>Link</th></tr>{$caseRows}</table>", 200),
    ]);

    seedNativeIntegrationPortal();

    // Jadwal page 1 -> rows 1-10, excludes row 11
    $this->get('/halaman/layanan-hukum/jadwal-sidang')
        ->assertOk()
        ->assertSee('101/Pdt.G/2026/PA.Gtlo')
        ->assertSee('110/Pdt.G/2026/PA.Gtlo')
        ->assertDontSee('111/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Menampilkan 1-10 dari 14 agenda');

    // Jadwal page 2 -> rows 11-14, excludes row 10
    $this->get('/halaman/layanan-hukum/jadwal-sidang?sipp_page=2')
        ->assertOk()
        ->assertSee('111/Pdt.G/2026/PA.Gtlo')
        ->assertSee('114/Pdt.G/2026/PA.Gtlo')
        ->assertDontSee('110/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Menampilkan 11-14 dari 14 agenda');

    // Perkara page 1 -> rows 1-10, page 2 -> rows 11-12
    $this->get('/halaman/layanan-hukum/sipp')
        ->assertOk()
        ->assertSee('501/Pdt.G/2026/PA.Gtlo')
        ->assertSee('510/Pdt.G/2026/PA.Gtlo')
        ->assertDontSee('511/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Menampilkan perkara 1-10 (10 per halaman)');

    $this->get('/halaman/layanan-hukum/sipp?sipp_page=2')
        ->assertOk()
        ->assertSee('511/Pdt.G/2026/PA.Gtlo')
        ->assertSee('512/Pdt.G/2026/PA.Gtlo')
        ->assertDontSee('510/Pdt.G/2026/PA.Gtlo')
        ->assertSee('Menampilkan perkara 11-12 (10 per halaman)');
});

it('detects and renders native SIPETA views on external_portal blocks and syncs documents idempotently', function (): void {
    config()->set('satker.sipeta_fetch_in_tests', true);

    $sipetaService = app(SipetaViewService::class);
    $detected = $sipetaService->detectFromUrl('https://sipeta.pa-gorontalo.go.id/informasi/5');

    expect($detected)->not->toBeNull()
        ->and($detected['code'])->toBe('rkakl')
        ->and($detected['collection'])->toBe('dipa')
        ->and($sipetaService->detectFromUrl('https://example.com/informasi/5'))->toBeNull();

    $rkaklHtml = <<<'HTML'
    <h4 class="text-center"><b>Laporan RKAK-L Tahun 2026</b></h4>
    <table class="table table-bordered">
        <tbody>
            <tr>
                <td>1</td>
                <td>RKAK-L DIPA 01 Badan Urusan Administrasi</td>
                <td>Revisi ke-2</td>
                <td><a href="https://drive.google.com/file/d/rkakl-2026-01/view">Lihat</a></td>
            </tr>
        </tbody>
    </table>
    HTML;

    $emptyHtml = '<div class="callout callout-danger"><p>Laporan RKAK-L tahun 2024 belum tersedia.</p></div>';

    Http::fake([
        'https://sipeta.pa-gorontalo.go.id/home/cariData*laporan=rkakl*tahun=2026*' => Http::response($rkaklHtml, 200),
        'https://sipeta.pa-gorontalo.go.id/home/cariData*laporan=rkakl*tahun=2024*' => Http::response($emptyHtml, 200),
        'https://sipeta.pa-gorontalo.go.id/home/cariData*' => Http::response($emptyHtml, 200),
    ]);

    $satker = seedNativeIntegrationPortal();

    Page::factory()->create([
        'title' => 'RKAK-L dan DIPA SIPETA',
        'slug' => 'transparansi/sipeta-rkakl',
        'is_published' => true,
        'blocks' => [
            [
                'type' => 'external_portal',
                'heading' => 'Portal SIPETA - RKAK-L & DIPA',
                'description' => '<p>Akses RKAK-L terbaru dari SIPETA.</p>',
                'default_url' => 'https://sipeta.pa-gorontalo.go.id/informasi/5',
            ],
        ],
    ]);

    // Renders native SIPETA documents for 2026
    $this->get('/halaman/transparansi/sipeta-rkakl?sipeta_tahun=2026')
        ->assertOk()
        ->assertSee('SIPETA · RKAK-L (1 dokumen)')
        ->assertSee('RKAK-L DIPA 01 Badan Urusan Administrasi')
        ->assertSee('https://drive.google.com/file/d/rkakl-2026-01/view')
        ->assertSee('Buka Dokumen');

    // Renders honest empty state for 2024
    $this->get('/halaman/transparansi/sipeta-rkakl?sipeta_tahun=2024')
        ->assertOk()
        ->assertSee('Laporan RKAK-L tahun 2024 belum tersedia.');

    // Manual admin document must remain untouched during SIPETA sync
    $manualDoc = Document::factory()->create([
        'collection_type' => 'dipa',
        'title' => 'DIPA Manual Admin Satker',
        'year' => 2026,
        'external_source' => null,
        'external_id' => null,
        'is_published' => true,
    ]);

    $firstRun = app(SipetaSyncService::class)->sync($satker, 1);
    expect($firstRun['created'])->toBe(1)
        ->and($firstRun['updated'])->toBe(0);

    // Second run updates idempotently without creating duplicate rows
    $secondRun = app(SipetaSyncService::class)->sync($satker, 1);
    expect($secondRun['created'])->toBe(0)
        ->and($secondRun['updated'])->toBe(1);

    expect(Document::query()->where('external_source', 'sipeta')->count())->toBe(1)
        ->and(Document::query()->whereKey($manualDoc->id)->exists())->toBeTrue();

    // Artisan command executes cleanly
    $this->artisan('cms:sync-sipeta --years=1')->assertSuccessful();
});
