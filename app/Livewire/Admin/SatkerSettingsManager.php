<?php

namespace App\Livewire\Admin;

use App\Models\SatkerSetting;
use App\Models\User;
use App\Services\CctvEmbedProbeService;
use App\Services\ImageOptimizerService;
use App\Services\SipetaSyncService;
use App\Services\SipetaViewService;
use App\Support\Tanggal;
use Database\Seeders\SatkerDefaultContentSeeder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.admin')]
class SatkerSettingsManager extends Component
{
    use WithFileUploads;

    public string $nama_satker = '';

    public string $jenis_badan = 'PA';

    public string $tingkat = 'pertama';

    public string $kode_satker = '';

    public ?int $tahun_berdiri = null;

    public string $alamat_jalan = '';

    public string $desa_kelurahan = '';

    public string $kecamatan = '';

    public string $kabupaten_kota = '';

    public string $provinsi = '';

    public string $kode_pos = '';

    public string $telepon = '';

    public string $email = '';

    public string $website_url = '';

    public string $pta_nama = '';

    public string $pta_url = '';

    public string $sipp_url = '';

    public string $ecourt_url = '';

    public string $direktori_putusan_url = '';

    public string $siwas_url = '';

    public string $simtepa_pegawai_url = '';

    public string $simtepa_struktur_url = '';

    public string $skm_url = '';

    public string $spak_url = '';

    public string $survei_periode = '';

    public string $nilai_skm = '';

    public string $nilai_spak = '';

    public string $nilai_spkp = '';

    public string $video_profil_url = '';

    public string $video_ptsp_url = '';

    public string $video_kebijakan_ma_url = '';

    public string $cctv_aco_url = '';

    public string $cctv_aco_label = '';

    public string $cctv_stream_url = '';

    #[Locked]
    public bool $cctv_aco_embeddable = false;

    public string $sipeta_base_url = '';

    #[Locked]
    public ?string $sipeta_last_synced_label = null;

    public string $social_facebook_url = '';

    public string $social_instagram_url = '';

    public string $social_tiktok_url = '';

    public string $social_youtube_url = '';

    public string $social_x_url = '';

    /** @var array<int, array{code: string, title: string, subtitle: string, url: string, logo_path: ?string}> */
    public array $related_links = [];

    /** @var array<string, mixed> */
    public array $portalLogoUploads = [];

    /** @var array<string, string> */
    #[Locked]
    public array $existingPortalLogos = [];

    /** @var array<int, mixed> */
    public array $relatedLinkLogoUploads = [];

    public mixed $logo = null;

    public mixed $foto_gedung = null;

    #[Locked]
    public ?string $existingLogoPath = null;

    #[Locked]
    public ?string $existingFotoGedungPath = null;

    // Ubah tingkat peradilan (konfirmasi ganda Super Admin)
    public bool $showTingkatModal = false;

    public string $pendingTingkat = 'pertama';

    public string $confirmationPhrase = '';

    public ?string $statusNotice = null;

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->fillFromSetting(SatkerSetting::current());
    }

    public function addRelatedLink(): void
    {
        $this->authorizeAccess();
        if (count($this->related_links) >= 20) {
            return;
        }

        $this->related_links[] = [
            'code' => '',
            'title' => '',
            'subtitle' => '',
            'url' => '',
            'logo_path' => null,
        ];
    }

    public function removePortalLogo(string $slotKey): void
    {
        $this->authorizeAccess();
        if (! array_key_exists($slotKey, SatkerSetting::PORTAL_LOGO_SLOTS)) {
            return;
        }

        $setting = SatkerSetting::current();
        if ($setting !== null) {
            $logos = $setting->resolvedPortalLogos();
            $oldPath = $logos[$slotKey] ?? null;
            unset($logos[$slotKey]);
            $setting->portal_logos = $logos !== [] ? $logos : null;
            $setting->save();

            if (is_string($oldPath) && $oldPath !== '') {
                app(ImageOptimizerService::class)->deleteWithVariants($oldPath);
            }
        }

        unset($this->existingPortalLogos[$slotKey], $this->portalLogoUploads[$slotKey]);
        $this->statusNotice = 'Logo portal berhasil dihapus dan kembali ke emblem bawaan.';
    }

    public function removeRelatedLinkLogo(int $index): void
    {
        $this->authorizeAccess();
        if (! isset($this->related_links[$index])) {
            return;
        }

        $this->related_links[$index]['logo_path'] = null;
        unset($this->relatedLinkLogoUploads[$index]);
    }

    public function removeRelatedLink(int $index): void
    {
        $this->authorizeAccess();
        unset($this->related_links[$index], $this->relatedLinkLogoUploads[$index]);
        $this->related_links = array_values($this->related_links);
        $this->relatedLinkLogoUploads = array_values($this->relatedLinkLogoUploads);
    }

    public function moveRelatedLinkUp(int $index): void
    {
        $this->authorizeAccess();
        if ($index <= 0 || ! isset($this->related_links[$index], $this->related_links[$index - 1])) {
            return;
        }

        [$this->related_links[$index - 1], $this->related_links[$index]] = [
            $this->related_links[$index],
            $this->related_links[$index - 1],
        ];
        $this->related_links = array_values($this->related_links);
    }

    public function moveRelatedLinkDown(int $index): void
    {
        $this->authorizeAccess();
        if (! isset($this->related_links[$index], $this->related_links[$index + 1])) {
            return;
        }

        [$this->related_links[$index], $this->related_links[$index + 1]] = [
            $this->related_links[$index + 1],
            $this->related_links[$index],
        ];
        $this->related_links = array_values($this->related_links);
    }

    public function save(): void
    {
        $this->authorizeAccess();

        $trimmedPegawai = trim($this->simtepa_pegawai_url);
        if (preg_match('/^[a-f0-9]{32}$/i', $trimmedPegawai) === 1) {
            $this->simtepa_pegawai_url = 'https://simtepa.mahkamahagung.go.id/share/profil_ketua/html/'.strtolower($trimmedPegawai);
        }

        $trimmedStruktur = trim($this->simtepa_struktur_url);
        if (preg_match('/^[a-f0-9]{32}$/i', $trimmedStruktur) === 1) {
            $this->simtepa_struktur_url = 'https://simtepa.mahkamahagung.go.id/share/struktur_organisasi/'.strtolower($trimmedStruktur);
        }

        $this->validate([
            'nama_satker' => ['required', 'string', 'max:255'],
            'jenis_badan' => ['required', 'in:PA,PTA,MS,MS_ACEH'],
            'kode_satker' => ['nullable', 'string', 'max:32'],
            'tahun_berdiri' => ['nullable', 'integer', 'min:1900', 'max:'.((int) date('Y'))],
            'alamat_jalan' => ['nullable', 'string', 'max:255'],
            'desa_kelurahan' => ['nullable', 'string', 'max:120'],
            'kecamatan' => ['nullable', 'string', 'max:120'],
            'kabupaten_kota' => ['nullable', 'string', 'max:120'],
            'provinsi' => ['nullable', 'string', 'max:120'],
            'kode_pos' => ['nullable', 'string', 'max:10'],
            'telepon' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:160'],
            'website_url' => ['nullable', 'url:http,https', 'max:255'],
            'pta_nama' => ['nullable', 'string', 'max:255'],
            'pta_url' => ['nullable', 'url:http,https', 'max:500'],
            'sipp_url' => ['nullable', 'url:http,https', 'max:500'],
            'ecourt_url' => ['nullable', 'url:http,https', 'max:500'],
            'direktori_putusan_url' => ['nullable', 'url:http,https', 'max:500'],
            'siwas_url' => ['nullable', 'url:http,https', 'max:500'],
            'simtepa_pegawai_url' => ['nullable', 'url:http,https', 'max:500'],
            'simtepa_struktur_url' => ['nullable', 'url:http,https', 'max:500'],
            'skm_url' => ['nullable', 'url:http,https', 'max:500'],
            'spak_url' => ['nullable', 'url:http,https', 'max:500'],
            'survei_periode' => ['nullable', 'string', 'max:100'],
            'nilai_skm' => ['nullable', 'string', 'max:32'],
            'nilai_spak' => ['nullable', 'string', 'max:32'],
            'nilai_spkp' => ['nullable', 'string', 'max:32'],
            'video_profil_url' => ['nullable', 'url:http,https', 'max:500'],
            'video_ptsp_url' => ['nullable', 'url:http,https', 'max:500'],
            'video_kebijakan_ma_url' => ['nullable', 'url:http,https', 'max:500'],
            'cctv_aco_url' => ['nullable', 'url:http,https', 'max:500'],
            'cctv_aco_label' => ['nullable', 'string', 'max:120'],
            'cctv_stream_url' => ['nullable', 'url:http,https', 'max:500'],
            'sipeta_base_url' => ['nullable', 'url:http,https', 'max:500'],
            'social_facebook_url' => ['nullable', 'url:http,https', 'max:500'],
            'social_instagram_url' => ['nullable', 'url:http,https', 'max:500'],
            'social_tiktok_url' => ['nullable', 'url:http,https', 'max:500'],
            'social_youtube_url' => ['nullable', 'url:http,https', 'max:500'],
            'social_x_url' => ['nullable', 'url:http,https', 'max:500'],
            'related_links' => ['array', 'max:20'],
            'related_links.*.code' => ['nullable', 'string', 'max:12'],
            'related_links.*.title' => ['nullable', 'string', 'max:140'],
            'related_links.*.subtitle' => ['nullable', 'string', 'max:200'],
            'related_links.*.url' => ['nullable', 'url:http,https', 'max:500'],
            'portalLogoUploads.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'relatedLinkLogoUploads.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=8000,max_height=8000'],
            'foto_gedung' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'nama_satker.required' => 'Nama satuan kerja wajib diisi.',
            'email.email' => 'Format surel resmi satuan kerja tidak valid.',
        ]);

        $setting = SatkerSetting::current() ?? new SatkerSetting;

        if ($this->logo !== null && ImageOptimizerService::exceedsPixelLimit($this->logo)) {
            $this->addError('logo', 'Total piksel logo melebihi batas aman 25 megapiksel.');

            return;
        }

        if ($this->foto_gedung !== null && ImageOptimizerService::exceedsPixelLimit($this->foto_gedung)) {
            $this->addError('foto_gedung', 'Total piksel foto gedung melebihi batas aman 25 megapiksel.');

            return;
        }

        $optimizer = app(ImageOptimizerService::class);

        $oldLogoPath = $setting->logo_path;
        $logoPath = $oldLogoPath;
        if ($this->logo !== null) {
            $logoPath = $optimizer->storeOptimized($this->logo, 'satker', 512, 82, 'public', [96, 128]);
        }

        $oldFotoPath = $setting->foto_gedung_path;
        $fotoPath = $oldFotoPath;
        if ($this->foto_gedung !== null) {
            $fotoPath = $optimizer->storeOptimized($this->foto_gedung, 'satker', 1280, 82, 'public', [480, 800]);
        }

        $oldPortalLogos = $setting->resolvedPortalLogos();
        $portalLogos = $oldPortalLogos;
        $staleLogoPaths = [];

        foreach (array_keys(SatkerSetting::PORTAL_LOGO_SLOTS) as $slotKey) {
            $upload = $this->portalLogoUploads[$slotKey] ?? null;
            if ($upload === null) {
                continue;
            }
            if (ImageOptimizerService::exceedsPixelLimit($upload)) {
                $this->addError("portalLogoUploads.{$slotKey}", 'Total piksel logo melebihi batas aman 25 megapiksel.');

                return;
            }
            $stored = $optimizer->storeOptimized($upload, 'satker/logos', 256, 88, 'public', [96]);
            if (isset($oldPortalLogos[$slotKey]) && $oldPortalLogos[$slotKey] !== $stored) {
                $staleLogoPaths[] = $oldPortalLogos[$slotKey];
            }
            $portalLogos[$slotKey] = $stored;
        }

        $oldRelatedLogoPaths = collect($setting->resolvedRelatedLinks())
            ->pluck('logo_path')
            ->filter(fn (mixed $p): bool => is_string($p) && $p !== '')
            ->values()
            ->all();

        $normalizedRelatedLinks = [];
        foreach ($this->related_links as $idx => $row) {
            $rowTitle = trim((string) ($row['title'] ?? ''));
            $rowUrl = trim((string) ($row['url'] ?? ''));
            if ($rowTitle === '' || $rowUrl === '') {
                continue;
            }

            $rowLogoPath = isset($row['logo_path']) && is_string($row['logo_path']) && trim($row['logo_path']) !== ''
                ? trim($row['logo_path'])
                : null;

            $rowUpload = $this->relatedLinkLogoUploads[$idx] ?? null;
            if ($rowUpload !== null) {
                if (ImageOptimizerService::exceedsPixelLimit($rowUpload)) {
                    $this->addError("relatedLinkLogoUploads.{$idx}", 'Total piksel logo instansi melebihi batas aman 25 megapiksel.');

                    return;
                }
                $rowLogoPath = $optimizer->storeOptimized($rowUpload, 'satker/logos', 256, 88, 'public', [96]);
            }

            $normalizedRelatedLinks[] = [
                'code' => strtoupper(mb_substr(trim((string) ($row['code'] ?? '')), 0, 12)),
                'title' => $rowTitle,
                'subtitle' => trim((string) ($row['subtitle'] ?? '')),
                'url' => $rowUrl,
                'logo_path' => $rowLogoPath,
            ];
        }

        $keptRelatedLogoPaths = collect($normalizedRelatedLinks)
            ->pluck('logo_path')
            ->filter(fn (mixed $p): bool => is_string($p) && $p !== '')
            ->values()
            ->all();
        foreach ($oldRelatedLogoPaths as $oldRelPath) {
            if (! in_array($oldRelPath, $keptRelatedLogoPaths, true)) {
                $staleLogoPaths[] = $oldRelPath;
            }
        }

        $cleanCctvAcoUrl = trim($this->cctv_aco_url) ?: null;
        $cleanCctvStreamUrl = trim($this->cctv_stream_url) ?: null;
        $isCctvEmbeddable = $cleanCctvAcoUrl !== null
            ? app(CctvEmbedProbeService::class)->isEmbeddable($cleanCctvAcoUrl)
            : false;

        $normalizedSipetaBase = trim($this->sipeta_base_url) !== ''
            ? (app(SipetaViewService::class)->normalizeBaseUrl($this->sipeta_base_url) ?? rtrim(trim($this->sipeta_base_url), '/'))
            : null;

        $setting->fill([
            'nama_satker' => trim($this->nama_satker),
            'jenis_badan' => $this->jenis_badan,
            'kode_satker' => trim($this->kode_satker) ?: null,
            'tahun_berdiri' => $this->tahun_berdiri ?: null,
            'alamat_jalan' => trim($this->alamat_jalan) ?: null,
            'desa_kelurahan' => trim($this->desa_kelurahan) ?: null,
            'kecamatan' => trim($this->kecamatan) ?: null,
            'kabupaten_kota' => trim($this->kabupaten_kota) ?: null,
            'provinsi' => trim($this->provinsi) ?: null,
            'kode_pos' => trim($this->kode_pos) ?: null,
            'telepon' => trim($this->telepon) ?: null,
            'email' => trim($this->email) ?: null,
            'website_url' => trim($this->website_url) ?: null,
            'pta_nama' => trim($this->pta_nama) ?: null,
            'pta_url' => trim($this->pta_url) ?: null,
            'logo_path' => $logoPath,
            'foto_gedung_path' => $fotoPath,
            'sipp_url' => trim($this->sipp_url) ?: null,
            'ecourt_url' => trim($this->ecourt_url) ?: null,
            'direktori_putusan_url' => trim($this->direktori_putusan_url) ?: null,
            'siwas_url' => trim($this->siwas_url) ?: null,
            'simtepa_pegawai_url' => trim($this->simtepa_pegawai_url) ?: null,
            'simtepa_struktur_url' => trim($this->simtepa_struktur_url) ?: null,
            'skm_url' => trim($this->skm_url) ?: null,
            'spak_url' => trim($this->spak_url) ?: null,
            'survei_periode' => trim($this->survei_periode) ?: null,
            'nilai_skm' => trim($this->nilai_skm) ?: null,
            'nilai_spak' => trim($this->nilai_spak) ?: null,
            'nilai_spkp' => trim($this->nilai_spkp) ?: null,
            'video_profil_url' => trim($this->video_profil_url) ?: null,
            'video_ptsp_url' => trim($this->video_ptsp_url) ?: null,
            'video_kebijakan_ma_url' => trim($this->video_kebijakan_ma_url) ?: null,
            'cctv_aco_url' => $cleanCctvAcoUrl,
            'cctv_aco_label' => trim($this->cctv_aco_label) ?: null,
            'cctv_stream_url' => $cleanCctvStreamUrl,
            'cctv_aco_embeddable' => $isCctvEmbeddable,
            'sipeta_base_url' => $normalizedSipetaBase,
            'social_facebook_url' => trim($this->social_facebook_url) ?: null,
            'social_instagram_url' => trim($this->social_instagram_url) ?: null,
            'social_tiktok_url' => trim($this->social_tiktok_url) ?: null,
            'social_youtube_url' => trim($this->social_youtube_url) ?: null,
            'social_x_url' => trim($this->social_x_url) ?: null,
            'related_links' => $normalizedRelatedLinks !== [] ? $normalizedRelatedLinks : null,
            'portal_logos' => $portalLogos !== [] ? $portalLogos : null,
        ]);

        if (! $setting->exists) {
            $setting->tingkat = $this->tingkat;
            $setting->is_tingkat_locked = true;
            $setting->is_setup_completed = true;
        }

        $setting->save();

        if ($this->logo !== null && is_string($oldLogoPath) && $oldLogoPath !== '' && $oldLogoPath !== $logoPath) {
            $optimizer->deleteWithVariants($oldLogoPath);
        }

        if ($this->foto_gedung !== null && is_string($oldFotoPath) && $oldFotoPath !== '' && $oldFotoPath !== $fotoPath) {
            $optimizer->deleteWithVariants($oldFotoPath);
        }

        foreach (array_unique($staleLogoPaths) as $stalePath) {
            $optimizer->deleteWithVariants($stalePath);
        }

        $this->logo = null;
        $this->foto_gedung = null;
        $this->portalLogoUploads = [];
        $this->relatedLinkLogoUploads = [];
        $this->existingLogoPath = $setting->logo_path;
        $this->existingFotoGedungPath = $setting->foto_gedung_path;
        $this->existingPortalLogos = $setting->resolvedPortalLogos();
        $this->related_links = $setting->resolvedRelatedLinks();
        $this->cctv_aco_embeddable = (bool) $setting->cctv_aco_embeddable;
        $this->sipeta_base_url = (string) ($setting->sipeta_base_url ?? '');
        $this->statusNotice = 'Identitas satuan kerja dan tautan integrasi berhasil diperbarui.';
    }

    public function syncSipetaNow(): void
    {
        $this->authorizeAccess();

        $this->validate([
            'sipeta_base_url' => ['required', 'url:http,https', 'max:500'],
        ], [
            'sipeta_base_url.required' => 'Masukkan URL dasar portal SIPETA terlebih dahulu (contoh: https://sipeta.pa-gorontalo.go.id).',
            'sipeta_base_url.url' => 'Format URL dasar SIPETA harus diawali https://.',
        ]);

        $normalized = app(SipetaViewService::class)->normalizeBaseUrl($this->sipeta_base_url);
        if ($normalized === null) {
            $this->addError('sipeta_base_url', 'URL SIPETA wajib menggunakan HTTPS publik yang valid.');

            return;
        }

        $setting = SatkerSetting::current();
        if ($setting === null) {
            $this->addError('sipeta_base_url', 'Pengaturan satuan kerja belum tersedia.');

            return;
        }

        $setting->sipeta_base_url = $normalized;
        $setting->save();

        $summary = app(SipetaSyncService::class)->sync($setting, 5, auth()->id());
        $setting->refresh();

        $this->sipeta_base_url = (string) ($setting->sipeta_base_url ?? '');
        $this->sipeta_last_synced_label = $setting->sipeta_last_synced_at
            ? Tanggal::format($setting->sipeta_last_synced_at, 'd M Y, H:i')
            : null;

        $this->statusNotice = "Sinkronisasi SIPETA selesai: {$summary['created']} dokumen baru, {$summary['updated']} diperbarui ({$summary['scanned_endpoints']} endpoint diperiksa).";
    }

    public function openTingkatModal(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasRole('super_admin'), 403);

        $this->pendingTingkat = $this->tingkat === 'pertama' ? 'banding' : 'pertama';
        $this->confirmationPhrase = '';
        $this->showTingkatModal = true;
    }

    public function closeTingkatModal(): void
    {
        $this->showTingkatModal = false;
        $this->confirmationPhrase = '';
        $this->resetValidation('confirmationPhrase');
    }

    public function confirmChangeTingkat(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasRole('super_admin'), 403);

        $this->validate([
            'pendingTingkat' => ['required', 'in:pertama,banding'],
            'confirmationPhrase' => ['required', 'string'],
        ]);

        $expected = strtoupper($this->pendingTingkat);
        if (strtoupper(trim($this->confirmationPhrase)) !== $expected) {
            $this->addError('confirmationPhrase', "Ketik '{$expected}' untuk mengonfirmasi perubahan tingkat peradilan.");

            return;
        }

        $setting = SatkerSetting::current();
        if ($setting === null) {
            $this->addError('confirmationPhrase', 'Pengaturan satker belum tersedia.');

            return;
        }

        DB::transaction(function () use ($setting, $user): void {
            $setting->changeTingkat($this->pendingTingkat, $user);
            app(SatkerDefaultContentSeeder::class)->run($this->pendingTingkat);
        });

        $this->tingkat = $this->pendingTingkat;
        $this->showTingkatModal = false;
        $this->confirmationPhrase = '';
        $this->statusNotice = 'Tingkat peradilan berhasil diperbarui menjadi '.config("satker.tingkat.{$this->tingkat}", $this->tingkat).' dan struktur menu bawaan disesuaikan.';
    }

    private function fillFromSetting(?SatkerSetting $setting): void
    {
        if ($setting === null) {
            return;
        }

        $this->nama_satker = $setting->nama_satker;
        $this->jenis_badan = $setting->jenis_badan;
        $this->tingkat = $setting->tingkat;
        $this->kode_satker = (string) ($setting->kode_satker ?? '');
        $this->tahun_berdiri = $setting->tahun_berdiri;
        $this->alamat_jalan = (string) ($setting->alamat_jalan ?? '');
        $this->desa_kelurahan = (string) ($setting->desa_kelurahan ?? '');
        $this->kecamatan = (string) ($setting->kecamatan ?? '');
        $this->kabupaten_kota = (string) ($setting->kabupaten_kota ?? '');
        $this->provinsi = (string) ($setting->provinsi ?? '');
        $this->kode_pos = (string) ($setting->kode_pos ?? '');
        $this->telepon = (string) ($setting->telepon ?? '');
        $this->email = (string) ($setting->email ?? '');
        $this->website_url = (string) ($setting->website_url ?? '');
        $this->pta_nama = (string) ($setting->pta_nama ?? '');
        $this->pta_url = (string) ($setting->pta_url ?? '');
        $this->sipp_url = (string) ($setting->sipp_url ?? '');
        $this->ecourt_url = (string) ($setting->ecourt_url ?? '');
        $this->direktori_putusan_url = (string) ($setting->direktori_putusan_url ?? '');
        $this->siwas_url = (string) ($setting->siwas_url ?? '');
        $this->simtepa_pegawai_url = (string) ($setting->simtepa_pegawai_url ?? '');
        $this->simtepa_struktur_url = (string) ($setting->simtepa_struktur_url ?? '');
        $this->skm_url = (string) ($setting->skm_url ?? '');
        $this->spak_url = (string) ($setting->spak_url ?? '');
        $this->survei_periode = (string) ($setting->survei_periode ?? '');
        $this->nilai_skm = (string) ($setting->nilai_skm ?? '');
        $this->nilai_spak = (string) ($setting->nilai_spak ?? '');
        $this->nilai_spkp = (string) ($setting->nilai_spkp ?? '');
        $this->video_profil_url = (string) ($setting->video_profil_url ?? '');
        $this->video_ptsp_url = (string) ($setting->video_ptsp_url ?? '');
        $this->video_kebijakan_ma_url = (string) ($setting->video_kebijakan_ma_url ?? '');
        $this->cctv_aco_url = (string) ($setting->cctv_aco_url ?? '');
        $this->cctv_aco_label = (string) ($setting->cctv_aco_label ?? '');
        $this->cctv_stream_url = (string) ($setting->cctv_stream_url ?? '');
        $this->cctv_aco_embeddable = (bool) $setting->cctv_aco_embeddable;
        $this->sipeta_base_url = (string) ($setting->sipeta_base_url ?? '');
        $this->sipeta_last_synced_label = $setting->sipeta_last_synced_at
            ? Tanggal::format($setting->sipeta_last_synced_at, 'd M Y, H:i')
            : null;
        $this->social_facebook_url = (string) ($setting->social_facebook_url ?? '');
        $this->social_instagram_url = (string) ($setting->social_instagram_url ?? '');
        $this->social_tiktok_url = (string) ($setting->social_tiktok_url ?? '');
        $this->social_youtube_url = (string) ($setting->social_youtube_url ?? '');
        $this->social_x_url = (string) ($setting->social_x_url ?? '');
        $this->related_links = $setting->resolvedRelatedLinks();
        $this->existingLogoPath = $setting->logo_path;
        $this->existingFotoGedungPath = $setting->foto_gedung_path;
        $this->existingPortalLogos = $setting->resolvedPortalLogos();
    }

    private function authorizeAccess(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null && ($user->can('manage-satker-settings') || $user->hasRole('super_admin')),
            403
        );
    }

    public function render(): View
    {
        $this->authorizeAccess();

        return view('livewire.admin.satker-settings-manager', [
            'satker' => SatkerSetting::current(),
            'isSuperAdmin' => auth()->user()?->hasRole('super_admin') ?? false,
            'jenisBadanOptions' => config('satker.jenis_badan', []),
            'tingkatOptions' => config('satker.tingkat', []),
            'portalLogoSlots' => SatkerSetting::PORTAL_LOGO_SLOTS,
        ])->title('Identitas Satker & Integrasi');
    }
}
