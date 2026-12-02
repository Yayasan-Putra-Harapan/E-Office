<?php

namespace Tests\Feature;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmploymentDocumentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, ?int $unitId = null): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'unit_id' => $unitId,
        ]);
    }

    public function test_sk_is_created_by_foundation_admin_approved_and_forwarded_by_destination_admin(): void
    {
        config()->set('services.gevano.url', 'https://karyawan.test');
        config()->set('services.gevano.token', 'test-token');
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.yayasan@test.local');
        $foundationLeader = $this->makeUser(User::ROLE_PIMPINAN, 'pimpinan.yayasan@test.local');
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.paud@test.local', $paud->id);
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'staf.paud@test.local', $paud->id);
        $foundationClassification = KlasifikasiSurat::create([
            'kode' => 'EMP',
            'nama' => 'Kepegawaian',
            'unit_id' => $foundationAdmin->unit_id,
        ]);
        $destinationClassification = KlasifikasiSurat::create([
            'kode' => 'EMP',
            'nama' => 'Kepegawaian',
            'unit_id' => $paud->id,
        ]);
        Http::fake([
            'https://karyawan.test/karyawan' => Http::response([
                'data' => [[
                    'id' => 42,
                    'nip' => 'NIP-42',
                    'nik' => 'MUST-NOT-BE-STORED',
                    'nama' => 'Guru Contoh',
                    'unit_id' => $paud->id,
                    'role' => 'guru',
                    'is_aktif' => true,
                ]],
            ]),
        ]);

        $this->actingAs($paudStaff)->get('/sk')->assertForbidden();
        $this->actingAs($paudStaff)->get('/kontrak-guru')->assertForbidden();

        $this->actingAs($foundationAdmin)->post('/sk', [
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Pengangkatan Guru',
            'klasifikasi_id' => $foundationClassification->id,
            'sifat' => 'penting',
            'action' => 'ajukan',
        ])->assertRedirect();

        $pengajuan = PengajuanSurat::firstOrFail();
        $this->assertSame('sk', $pengajuan->jenis_dokumen);
        $this->assertSame($foundationAdmin->unit_id, $pengajuan->unit_id);
        $this->assertSame($paud->id, $pengajuan->tujuan_unit_id);
        $this->actingAs($paudAdmin)->get("/pengajuan/{$pengajuan->id}")->assertNotFound();

        $this->actingAs($foundationAdmin)->post("/pengajuan/{$pengajuan->id}/dokumen", [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => 'PAUD',
            'tujuan_unit_id' => $paud->id,
            'perihal' => $pengajuan->perihal,
            'template' => 'sk-dasar',
            'details' => ['tanggal_mulai' => '1 Januari 2027'],
            'penerima_karyawan_id' => '42',
            'klasifikasi_id' => $foundationClassification->id,
            'sifat' => 'penting',
        ])->assertRedirect();

        $pengajuan->refresh();
        $suratKeluar = SuratKeluar::findOrFail($pengajuan->surat_keluar_id);
        $this->assertSame('menunggu_pemeriksaan', $pengajuan->status);
        $this->assertSame('Guru Contoh', $suratKeluar->tujuan);
        $this->assertSame($foundationLeader->name, $suratKeluar->penandatangan_nama);
        $this->assertSame('42', $suratKeluar->penerima_karyawan_id);
        $this->assertSame('Guru Contoh', $suratKeluar->penerima_nama);
        $this->assertSame($paud->id, $suratKeluar->tujuan_unit_id);
        $this->assertStringNotContainsString('MUST-NOT-BE-STORED', $suratKeluar->isi);

        $this->actingAs($foundationLeader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();
        $this->actingAs($foundationAdmin)->post("/pengajuan/{$pengajuan->id}/selesai")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $incoming = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('surat_keluar_id', $suratKeluar->id)
            ->firstOrFail();
        $this->assertSame('diterima', $incoming->status);
        $this->assertNull($suratKeluar->fresh()->archived_at);
        $this->assertNull($pengajuan->fresh()->archived_at);

        $this->actingAs($paudStaff)->get("/surat-masuk/{$incoming->id}")->assertForbidden();
        $this->actingAs($paudAdmin)->get("/surat-masuk/{$incoming->id}")
            ->assertInertia(fn ($page) => $page
                ->where('surat.can_forward', true)
                ->where('surat.penerima.nama', 'Guru Contoh'));
        $this->actingAs($paudAdmin)->post("/surat-masuk/{$incoming->id}/transisi", [
            'event' => 'teruskan',
        ])->assertRedirect();

        $this->assertSame('selesai', $incoming->fresh()->status);
        $this->assertNotNull($incoming->fresh()->archived_at);
        $this->assertNotNull($suratKeluar->fresh()->archived_at);
        $this->assertNotNull($pengajuan->fresh()->archived_at);
        $this->assertDatabaseHas('document_workflow_histories', [
            'document_type' => SuratMasuk::class,
            'document_id' => $incoming->id,
            'event' => 'teruskan',
            'actor_id' => $paudAdmin->id,
        ]);

        $this->assertSame($destinationClassification->id, $incoming->klasifikasi_id);
    }

    public function test_contract_module_creates_a_separate_foundation_workflow_record(): void
    {
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.kontrak@test.local');
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $classification = KlasifikasiSurat::create([
            'kode' => 'EMP',
            'nama' => 'Kepegawaian',
            'unit_id' => $foundationAdmin->unit_id,
        ]);

        $this->actingAs($foundationAdmin)->get('/kontrak-guru/create')->assertOk();
        $this->actingAs($foundationAdmin)->post('/kontrak-guru', [
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Kontrak Guru Baru',
            'klasifikasi_id' => $classification->id,
            'sifat' => 'biasa',
            'action' => 'ajukan',
        ])->assertRedirect();

        $this->assertDatabaseHas('pengajuan_surat', [
            'jenis_dokumen' => 'kontrak_guru',
            'unit_id' => $foundationAdmin->unit_id,
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Kontrak Guru Baru',
        ]);
    }
}
