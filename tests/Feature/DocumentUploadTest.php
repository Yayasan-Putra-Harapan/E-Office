<?php

namespace Tests\Feature;

use App\Models\KlasifikasiSurat;
use App\Models\Disposisi;
use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\Pengaturan;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_surat_masuk_requires_a_scanned_attachment(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin.scan-required@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($admin)->post('/surat-masuk', [
            'tanggal_surat' => '2026-11-01',
            'tanggal_diterima' => '2026-11-02',
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertSessionHasErrors('lampiran');

        $this->assertSame(0, SuratMasuk::count());
    }

    public function test_surat_masuk_dapat_mengganti_lampiran_saat_diperbarui(): void
    {
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($admin)->post('/surat-masuk', [
            'tanggal_surat' => '2026-11-01',
            'tanggal_diterima' => '2026-11-02',
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('awal.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $surat = SuratMasuk::firstOrFail();
        $lampiranLama = $surat->lampiran;

        $this->actingAs($admin)->post("/surat-masuk/{$surat->id}", [
            '_method' => 'PUT',
            'tanggal_surat' => '2026-11-01',
            'tanggal_diterima' => '2026-11-02',
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $surat->refresh();
        $this->assertNotSame($lampiranLama, $surat->lampiran);
        $this->assertSame('baru.pdf', basename($surat->lampiran));
        Storage::disk('documents')->assertExists($surat->lampiran);
        Storage::disk('documents')->assertMissing($lampiranLama);
        Storage::disk('public')->assertMissing($surat->lampiran);
    }

    public function test_surat_keluar_dapat_mengganti_lampiran_saat_diperbarui(): void
    {
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($admin)->post('/surat-keluar', [
            'tanggal_surat' => '2026-11-01',
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('awal.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $surat = SuratKeluar::firstOrFail();
        $lampiranLama = $surat->lampiran;

        $this->actingAs($admin)->post("/surat-keluar/{$surat->id}", [
            '_method' => 'PUT',
            'tanggal_surat' => '2026-11-01',
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $surat->refresh();
        $this->assertNotSame($lampiranLama, $surat->lampiran);
        $this->assertSame('baru.pdf', basename($surat->lampiran));
        Storage::disk('documents')->assertExists($surat->lampiran);
        Storage::disk('documents')->assertMissing($lampiranLama);
        Storage::disk('public')->assertMissing($surat->lampiran);
    }

    public function test_pengajuan_dapat_mengganti_lampiran_saat_diperbarui(): void
    {
        Storage::fake('documents');
        $staf = $this->makeUser(User::ROLE_STAF, 'staf@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($staf)->post('/pengajuan', [
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Dokumen Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('awal.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $pengajuan = PengajuanSurat::firstOrFail();
        $lampiranLama = $pengajuan->lampiran;

        $this->actingAs($staf)->post("/pengajuan/{$pengajuan->id}", [
            '_method' => 'PUT',
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Dokumen Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('baru.pdf', 10, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pengajuan->refresh();
        $this->assertNotSame($lampiranLama, $pengajuan->lampiran);
        $this->assertSame('baru.pdf', basename($pengajuan->lampiran));
        Storage::disk('documents')->assertExists($pengajuan->lampiran);
        Storage::disk('documents')->assertMissing($lampiranLama);
        Storage::disk('public')->assertMissing($pengajuan->lampiran);
    }

    public function test_nama_lampiran_pengajuan_dipertahankan_saat_dibuat_menjadi_surat(): void
    {
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin@test.local');
        $staf = $this->makeUser(User::ROLE_STAF, 'staf@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($staf)->post('/pengajuan', [
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Dokumen Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('dokumen-final.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $pengajuan = PengajuanSurat::firstOrFail();

        $this->actingAs($admin)->post("/pengajuan/{$pengajuan->id}/dokumen", [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => $pengajuan->tujuan,
            'perihal' => $pengajuan->perihal,
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $this->assertSame('dokumen-final.pdf', basename($pengajuan->refresh()->suratKeluar->lampiran));
    }

    public function test_logo_dan_lampiran_menggunakan_host_aplikasi_saat_ini(): void
    {
        Storage::fake('public');
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin@test.local');
        $klasifikasi = $this->makeKlasifikasi();
        $logoPath = 'logo/instansi.png';
        Storage::disk('public')->put($logoPath, 'logo');
        Pengaturan::current()->update(['logo' => $logoPath]);

        $this->actingAs($admin)
            ->get('http://apk-administrasi.test/pengaturan')
            ->assertInertia(fn ($page) => $page->where(
                'pengaturan.logo.url',
                'http://apk-administrasi.test/storage/'.$logoPath,
            ));

        $this->actingAs($admin)->post('/surat-masuk', [
            'tanggal_surat' => '2026-11-01',
            'tanggal_diterima' => '2026-11-02',
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('lampiran.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $suratMasuk = SuratMasuk::firstOrFail();
        $this->actingAs($admin)
            ->get("http://apk-administrasi.test/surat-masuk/{$suratMasuk->id}")
            ->assertInertia(fn ($page) => $page->where(
                'surat.lampiran.url',
                'http://apk-administrasi.test/documents/surat_masuk/'.$suratMasuk->id.'/attachment',
            ));

        $suratKeluar = SuratKeluar::create([
            'nomor_surat' => '001/001/2026',
            'tanggal_surat' => '2026-11-01',
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Surat Uji',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'status' => 'draft',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get("http://apk-administrasi.test/surat-keluar/{$suratKeluar->id}/cetak")
            ->assertOk()
            ->assertSee('src="http://apk-administrasi.test/storage/'.$logoPath.'"', false);
    }

    public function test_halaman_login_menampilkan_logo_yayasan(): void
    {
        $logoPath = 'logo/yayasan/logo.png';
        Pengaturan::current(OrganizationalUnit::foundationId())->update(['logo' => $logoPath]);

        $this->get('/login')
            ->assertInertia(fn ($page) => $page->where(
                'foundationLogoUrl',
                url('/storage/'.$logoPath),
            ));
    }

    public function test_private_attachment_is_only_downloadable_by_the_disposition_recipient(): void
    {
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin.attachment@test.local');
        $recipient = $this->makeUser(User::ROLE_STAF, 'recipient.attachment@test.local');
        $otherStaff = $this->makeUser(User::ROLE_STAF, 'other.attachment@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($admin)->post('/surat-masuk', [
            'tanggal_surat' => '2026-11-01',
            'tanggal_diterima' => '2026-11-02',
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Disposisi',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        $surat = SuratMasuk::firstOrFail();
        Disposisi::create([
            'surat_masuk_id' => $surat->id,
            'dari_user_id' => $admin->id,
            'kepada_user_id' => $recipient->id,
            'catatan' => 'Mohon ditindaklanjuti.',
            'sifat' => 'biasa',
            'status' => 'pending',
            'unit_id' => $surat->unit_id,
        ]);

        Storage::disk('documents')->assertExists($surat->lampiran);
        Storage::disk('public')->assertMissing($surat->lampiran);

        $url = "/documents/surat_masuk/{$surat->id}/attachment";
        $this->actingAs($otherStaff)->get($url)->assertNotFound();
        $this->actingAs($recipient)->get($url)->assertDownload('scan.pdf');
    }

    private function makeUser(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function makeKlasifikasi(): KlasifikasiSurat
    {
        return KlasifikasiSurat::create([
            'kode' => '001',
            'nama' => 'Umum',
        ]);
    }
}
