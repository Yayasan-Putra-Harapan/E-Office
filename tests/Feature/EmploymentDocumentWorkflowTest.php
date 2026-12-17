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

    private function fakeMdmDirectory(User ...$recipients): void
    {
        config()->set('services.gevano.url', 'https://mdm.test/api/v1');
        config()->set('services.gevano.token', 'test-token');
        config()->set('services.gevano.ca_bundle', null);

        $teachers = array_map(
            fn (User $recipient): array => [
                'id' => 'mdm-'.$recipient->id,
                'nip' => 'NIP-'.$recipient->id,
                'nama' => 'MDM '.$recipient->name,
                'email' => $recipient->email,
                'unit_id' => 'mdm-unit-'.$recipient->unit_id,
                'role' => 'Guru',
                'is_aktif' => true,
            ],
            $recipients,
        );

        Http::fake([
            'https://mdm.test/api/v1/karyawan' => Http::response(['data' => []]),
            'https://mdm.test/api/v1/guru' => Http::response(['data' => $teachers]),
        ]);
    }

    public function test_sk_is_signed_by_foundation_leader_and_delivered_to_the_recipient_account(): void
    {
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.yayasan@test.local');
        $foundationLeader = $this->makeUser(User::ROLE_PIMPINAN, 'pimpinan.yayasan@test.local');
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'staf.paud@test.local', $paud->id);
        $classification = KlasifikasiSurat::where('unit_id', $foundationAdmin->unit_id)
            ->where('kode', 'SK')
            ->firstOrFail();
        $this->fakeMdmDirectory($paudStaff);

        $this->actingAs($paudStaff)->get('/sk')->assertForbidden();
        $this->actingAs($foundationAdmin)->post('/sk/dokumen', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan_unit_id' => $paud->id,
            'penerima_user_id' => $paudStaff->id,
            'perihal' => 'Pengangkatan Guru',
            'template' => 'sk-pengangkatan',
            'details' => [
                'dasar_pertimbangan' => 'Kebutuhan tenaga pendidik',
                'dasar_hukum' => 'Peraturan yayasan',
                'jabatan_baru' => 'Guru Kelas',
                'ketentuan' => 'Melaksanakan tugas sesuai ketentuan.',
            ],
            'klasifikasi_id' => $classification->id,
            'sifat' => 'penting',
        ])->assertRedirect();

        $suratKeluar = SuratKeluar::firstOrFail();
        $pengajuan = PengajuanSurat::where('surat_keluar_id', $suratKeluar->id)->firstOrFail();
        $this->assertSame($foundationAdmin->unit_id, $suratKeluar->unit_id);
        $this->assertSame('YYS/SK/001/'.now()->year, $suratKeluar->nomor_surat);
        $this->assertSame($paudStaff->id, $suratKeluar->penerima_user_id);
        $this->assertSame($paud->id, $suratKeluar->tujuan_unit_id);
        $this->assertNull($suratKeluar->signed_at);
        $this->assertDatabaseMissing('surat_masuk', ['surat_keluar_id' => $suratKeluar->id]);
        $this->actingAs($paudStaff)->get("/surat-keluar/{$suratKeluar->id}")->assertNotFound();
        $otherStaff = $this->makeUser(User::ROLE_STAF, 'staff.other@test.local', $paud->id);
        $this->actingAs($otherStaff)->get("/surat-keluar/{$suratKeluar->id}")->assertNotFound();

        $this->actingAs($foundationAdmin)->post("/surat-keluar/{$suratKeluar->id}/ajukan")->assertRedirect();
        $this->actingAs($foundationLeader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();
        $this->assertNotNull($suratKeluar->fresh()->signed_at);

        $suratKeluar->refresh();
        $this->assertSame($foundationLeader->id, $suratKeluar->signed_by);
        $this->assertNotNull($suratKeluar->signed_at);
        $this->assertNotNull($suratKeluar->archived_at);
        $this->assertNotNull($pengajuan->fresh()->archived_at);
        $this->actingAs($paudStaff)->get("/surat-keluar/{$suratKeluar->id}")
            ->assertInertia(fn ($page) => $page
                ->where('surat.signed_by', $foundationLeader->name)
                ->where('surat.is_archived', true));
        $this->actingAs($paudStaff)->get('/arsip?jenis=surat_keluar')
            ->assertInertia(fn ($page) => $page->where('arsip.total', 1));
        $this->assertDatabaseMissing('surat_masuk', ['surat_keluar_id' => $suratKeluar->id]);
    }

    public function test_contract_menu_creates_a_contract_draft_directly_for_admin(): void
    {
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.kontrak@test.local');
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'staff.kontrak@test.local', $paud->id);
        $classification = KlasifikasiSurat::where('unit_id', $foundationAdmin->unit_id)
            ->where('kode', 'KG')
            ->firstOrFail();
        $this->fakeMdmDirectory($paudStaff);

        $this->actingAs($foundationAdmin)->get('/kontrak-guru/create')
            ->assertInertia(fn ($page) => $page
                ->component('surat-keluar/create')
                ->where('documentType', 'kontrak_guru')
                ->where('submitUrl', '/kontrak-guru/dokumen')
                ->where('defaults.template', 'kontrak-guru-dasar')
                ->where('klasifikasi.0.kode', 'KG'));
        $this->actingAs($foundationAdmin)->post('/kontrak-guru/dokumen', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan_unit_id' => $paud->id,
            'penerima_user_id' => $paudStaff->id,
            'perihal' => 'Kontrak Guru Baru',
            'template' => 'kontrak-guru-dasar',
            'details' => [
                'tanggal_mulai' => '2027-01-01',
                'tanggal_berakhir' => '2027-12-31',
            ],
            'klasifikasi_id' => $classification->id,
            'sifat' => 'biasa',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $surat = SuratKeluar::firstOrFail();
        $this->assertSame('Kontrak Guru Baru', $surat->perihal);
        $this->assertSame('YYS/KG/001/'.now()->year, $surat->nomor_surat);
        $this->assertSame($paudStaff->id, $surat->penerima_user_id);
        $this->assertSame('Kontrak Guru', $surat->klasifikasi->nama);
        $this->assertSame('2027-01-01', $surat->template_data['tanggal_mulai']);
        $this->assertSame('2027-12-31', $surat->template_data['tanggal_berakhir']);
        $this->assertStringContainsString('1 Januari 2027', $surat->isi);
        $this->actingAs($foundationAdmin)->get("/surat-keluar/{$surat->id}/edit")
            ->assertInertia(fn ($page) => $page
                ->where('documentType', 'kontrak_guru')
                ->where('surat.details.tanggal_mulai', '2027-01-01')
                ->where('surat.details.tanggal_berakhir', '2027-12-31'));
        $this->assertDatabaseHas('pengajuan_surat', [
            'jenis_dokumen' => 'kontrak_guru',
            'unit_id' => $foundationAdmin->unit_id,
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Kontrak Guru Baru',
            'klasifikasi_id' => $classification->id,
        ]);
    }

    public function test_contract_requires_valid_start_and_end_dates_and_uses_selected_recipient(): void
    {
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.contract@test.local');
        $foundationLeader = $this->makeUser(User::ROLE_PIMPINAN, 'leader.contract@test.local');
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'staff.contract@test.local', $paud->id);
        $classification = KlasifikasiSurat::where('unit_id', $foundationAdmin->unit_id)
            ->where('kode', 'KG')
            ->firstOrFail();
        $this->fakeMdmDirectory($paudStaff);

        $documentData = [
            'tanggal_surat' => now()->toDateString(),
            'tujuan_unit_id' => $paud->id,
            'penerima_user_id' => $paudStaff->id,
            'perihal' => 'Kontrak Guru Baru',
            'template' => 'kontrak-guru-dasar',
            'details' => [
                'ketentuan' => 'Melaksanakan tugas sesuai ketentuan.',
            ],
            'klasifikasi_id' => $classification->id,
            'sifat' => 'biasa',
        ];

        $this->actingAs($foundationAdmin)->post('/kontrak-guru/dokumen', $documentData)
            ->assertSessionHasErrors(['details.tanggal_mulai', 'details.tanggal_berakhir']);

        $documentData['details']['tanggal_mulai'] = '2027-01-01';
        $documentData['details']['tanggal_berakhir'] = '2027-12-31';
        $this->actingAs($foundationAdmin)->post('/kontrak-guru/dokumen', $documentData)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $surat = SuratKeluar::firstOrFail();
        $pengajuan = PengajuanSurat::firstOrFail();
        $this->assertSame($paudStaff->id, $surat->penerima_user_id);
        $this->assertSame('Kontrak Guru', $surat->klasifikasi->nama);
        $this->assertStringContainsString('1 Januari 2027', $surat->isi);
        $this->assertStringContainsString('31 Desember 2027', $surat->isi);

        $this->actingAs($foundationAdmin)->post("/surat-keluar/{$surat->id}/ajukan")->assertRedirect();
        $this->actingAs($foundationLeader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();

        $this->actingAs($foundationAdmin)
            ->get("/surat-keluar/{$surat->id}/cetak")
            ->assertOk()
            ->assertSee('PIHAK PERTAMA')
            ->assertSee('PIHAK KEDUA')
            ->assertSee('MDM '.$paudStaff->name)
            ->assertDontSee('Kepada Yth.')
            ->assertDontSee('Dengan hormat');

        $this->actingAs($foundationAdmin)->get('/arsip?jenis=surat_keluar')
            ->assertInertia(fn ($page) => $page
                ->where('arsip.total', 1)
                ->where('arsip.data.0.klasifikasi', 'Kontrak Guru'));
    }

    public function test_employment_document_index_uses_the_correct_routes_for_navigation_and_creation(): void
    {
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.employment-index@test.local');

        $this->actingAs($foundationAdmin)->get('/sk')
            ->assertInertia(fn ($page) => $page
                ->where('indexUrl', '/sk')
                ->where('createUrl', '/sk/create'));

        $this->actingAs($foundationAdmin)->get('/kontrak-guru')
            ->assertInertia(fn ($page) => $page
                ->where('indexUrl', '/kontrak-guru')
                ->where('createUrl', '/kontrak-guru/create'));
    }
}
