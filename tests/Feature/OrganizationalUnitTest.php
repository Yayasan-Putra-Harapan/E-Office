<?php

namespace Tests\Feature;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\Pengaturan;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Notifications\AppNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationalUnitTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, ?int $unitId = null): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            ...($unitId ? ['unit_id' => $unitId] : []),
        ]);
    }

    private function makeKlasifikasi(): KlasifikasiSurat
    {
        return KlasifikasiSurat::create([
            'kode' => '001',
            'nama' => 'Umum',
        ]);
    }

    public function test_sidebar_uses_the_logo_configured_for_the_users_unit(): void
    {
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $admin = $this->makeUser(User::ROLE_ADMIN, 'logo-paud@test.local', $paud->id);
        $logoPath = 'logo/paud/logo.png';

        Pengaturan::current($paud->id)->update(['logo' => $logoPath]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.unit_slug', 'paud')
                ->where('auth.user.unit_logo_url', url('/storage/'.$logoPath)));
    }

    public function test_units_are_seeded_under_foundation_and_users_are_scoped_to_their_unit(): void
    {
        Storage::fake('documents');
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'foundation-admin@test.local');
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'paud-admin@test.local', $paud->id);
        $this->makeUser(User::ROLE_STAF, 'paud-staf@test.local', $paud->id);
        $klasifikasi = $this->makeKlasifikasi();

        $this->assertSame(6, OrganizationalUnit::count());
        $this->assertSame($foundation->id, $paud->parent_id);
        $this->assertSame($foundation->id, $foundationAdmin->unit_id);

        $this->actingAs($foundationAdmin)->post('/surat-masuk', [
            'tanggal_surat' => now()->toDateString(),
            'tanggal_diterima' => now()->toDateString(),
            'asal' => 'Yayasan',
            'perihal' => 'Surat Yayasan',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('scan-yayasan.pdf', 1, 'application/pdf'),
        ])->assertRedirect();

        $foundationSurat = SuratMasuk::where('unit_id', $foundation->id)->firstOrFail();
        $this->actingAs($foundationAdmin)->post('/surat-keluar', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Surat Keluar Yayasan',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();
        $foundationSuratKeluar = SuratKeluar::where('unit_id', $foundation->id)->firstOrFail();

        $this->actingAs($foundationAdmin)->post('/pengajuan', [
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Pengajuan Yayasan',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();
        $foundationPengajuan = PengajuanSurat::where('unit_id', $foundation->id)->firstOrFail();

        $this->actingAs($paudAdmin)->post('/klasifikasi', [
            'kode' => '001',
            'nama' => 'Umum',
        ])->assertRedirect();
        $paudKlasifikasi = KlasifikasiSurat::where('unit_id', $paud->id)->firstOrFail();

        $this->actingAs($paudAdmin)
            ->get('/surat-masuk')
            ->assertInertia(fn ($page) => $page->where('surat.total', 0));
        $this->actingAs($paudAdmin)->get("/surat-masuk/{$foundationSurat->id}")->assertNotFound();
        $this->actingAs($paudAdmin)->get("/surat-keluar/{$foundationSuratKeluar->id}")->assertNotFound();
        $this->actingAs($paudAdmin)->get("/pengajuan/{$foundationPengajuan->id}")->assertNotFound();
        $this->actingAs($paudAdmin)
            ->get('/users')
            ->assertInertia(fn ($page) => $page
                ->where('users.total', 1)
                ->where('users.data.0.email', 'paud-staf@test.local'));
        $this->actingAs($foundationAdmin)->put("/users/{$paudAdmin->id}", [
            'name' => $paudAdmin->name,
            'email' => $paudAdmin->email,
            'role' => $paudAdmin->role,
        ])->assertSessionHasErrors('role');

        $this->actingAs($paudAdmin)->post('/surat-masuk', [
            'tanggal_surat' => now()->toDateString(),
            'tanggal_diterima' => now()->toDateString(),
            'asal' => 'PAUD',
            'perihal' => 'Surat PAUD',
            'klasifikasi_id' => $paudKlasifikasi->id,
            'sifat' => 'biasa',
            'lampiran' => UploadedFile::fake()->create('scan-paud.pdf', 1, 'application/pdf'),
        ])->assertRedirect();

        $paudSurat = SuratMasuk::where('unit_id', $paud->id)->firstOrFail();
        $this->assertSame($foundationSurat->nomor_agenda, $paudSurat->nomor_agenda);
    }

    public function test_completed_incoming_outgoing_and_requests_are_automatically_archived_per_unit(): void
    {
        Storage::fake('documents');
        $admin = $this->makeUser(User::ROLE_ADMIN, 'admin@test.local');
        $staf = $this->makeUser(User::ROLE_STAF, 'staf@test.local');
        $pimpinan = $this->makeUser(User::ROLE_PIMPINAN, 'pimpinan@test.local');
        $klasifikasi = $this->makeKlasifikasi();

        $this->actingAs($admin)->post('/surat-masuk', [
            'tanggal_surat' => now()->toDateString(),
            'tanggal_diterima' => now()->toDateString(),
            'asal' => 'Dinas Contoh',
            'perihal' => 'Surat Masuk Selesai',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
            'status' => 'selesai',
            'lampiran' => UploadedFile::fake()->create('scan-selesai.pdf', 1, 'application/pdf'),
        ])->assertRedirect();

        $suratMasuk = SuratMasuk::firstOrFail();
        $this->actingAs($admin)->post("/surat-masuk/{$suratMasuk->id}/transisi", [
            'event' => 'proses',
        ])->assertRedirect();
        $this->actingAs($admin)->post("/surat-masuk/{$suratMasuk->id}/transisi", [
            'event' => 'selesai_buat',
        ])->assertRedirect();
        $suratMasuk->refresh();
        $this->assertNotNull($suratMasuk->archived_at);

        $this->actingAs($admin)->post('/surat-keluar', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Surat Keluar Dikirim',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $suratKeluar = SuratKeluar::firstOrFail();
        $suratKeluarPengajuan = $suratKeluar->pengajuan;
        $this->actingAs($admin)->post("/surat-keluar/{$suratKeluar->id}/ajukan")->assertRedirect();
        $this->actingAs($pimpinan)->post("/pengajuan/{$suratKeluarPengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();
        $suratKeluar->refresh();
        $this->assertNotNull($suratKeluar->archived_at);

        $this->actingAs($staf)->post('/pengajuan', [
            'tujuan' => 'Dinas Contoh',
            'perihal' => 'Pengajuan Selesai',
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $pengajuan = PengajuanSurat::where('perihal', 'Pengajuan Selesai')->firstOrFail();

        $this->actingAs($admin)->post("/pengajuan/{$pengajuan->id}/dokumen", [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => $pengajuan->tujuan,
            'perihal' => $pengajuan->perihal,
            'klasifikasi_id' => $klasifikasi->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $this->actingAs($pimpinan)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();

        $pengajuan->refresh();
        $suratKeluarPengajuan = SuratKeluar::findOrFail($pengajuan->surat_keluar_id);
        $this->assertSame(PengajuanSurat::STATUS_SELESAI, $pengajuan->status);
        $this->assertNotNull($pengajuan->archived_at);
        $this->assertNotNull($suratKeluarPengajuan->archived_at);

        $this->actingAs($admin)
            ->get('/arsip?jenis=surat_masuk')
            ->assertInertia(fn ($page) => $page->where('jumlahArsip.surat_masuk', 1));
        $this->actingAs($admin)
            ->get('/arsip?jenis=surat_keluar')
            ->assertInertia(fn ($page) => $page->where('jumlahArsip.surat_keluar', 2));
        $this->actingAs($admin)
            ->get('/arsip?jenis=pengajuan')
            ->assertInertia(fn ($page) => $page->where('jumlahArsip.pengajuan', 2));
    }

    public function test_letterhead_settings_are_separate_for_each_unit(): void
    {
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'foundation@test.local');
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'paud@test.local', $paud->id);

        $this->actingAs($foundationAdmin)->put('/pengaturan', [
            'nama_instansi' => 'YAYASAN CONTOH',
        ])->assertRedirect();
        $this->actingAs($paudAdmin)->put('/pengaturan', [
            'nama_instansi' => 'PAUD CONTOH',
        ])->assertRedirect();

        $this->assertSame(
            'YAYASAN CONTOH',
            Pengaturan::where('unit_id', $foundation->id)->value('nama_instansi'),
        );
        $this->assertSame(
            'PAUD CONTOH',
            Pengaturan::where('unit_id', $paud->id)->value('nama_instansi'),
        );
    }

    public function test_foundation_assigns_unit_admins_from_users_and_unit_admins_manage_staff_and_leadership(): void
    {
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'foundation@test.local');

        $this->actingAs($foundationAdmin)->post('/users', [
            'unit_id' => $paud->id,
            'name' => 'Admin PAUD',
            'email' => 'admin-paud@test.local',
            'password' => 'Password123!',
            'role' => User::ROLE_ADMIN,
            'jabatan' => 'Administrator PAUD',
        ])->assertRedirect();

        $unitAdmin = User::where('email', 'admin-paud@test.local')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $unitAdmin->role);
        $this->assertSame($paud->id, $unitAdmin->unit_id);

        $this->actingAs($foundationAdmin)->get('/users')
            ->assertInertia(fn ($page) => $page
                ->where('canAssignUnitAdmins', true)
                ->where('users.total', 1)
                ->where('users.data.0.email', 'admin-paud@test.local')
                ->where('users.data.0.unit_name', 'PAUD'));
        $this->actingAs($foundationAdmin)->post('/users', [
            'unit_id' => $paud->id,
            'name' => 'Admin Duplikat',
            'email' => 'admin-duplikat@test.local',
            'password' => 'Password123!',
            'role' => User::ROLE_ADMIN,
        ])->assertSessionHasErrors('unit_id');
        $this->actingAs($foundationAdmin)->put("/users/{$unitAdmin->id}", [
            'name' => 'Admin PAUD Diperbarui',
            'email' => 'admin-paud@test.local',
            'jabatan' => 'Admin PAUD',
        ])->assertRedirect();
        $this->actingAs($foundationAdmin)->get('/unit-admins')->assertNotFound();

        $this->actingAs($unitAdmin)->post('/users', [
            'name' => 'Staf PAUD',
            'email' => 'staf-paud@test.local',
            'password' => 'Password123!',
            'role' => User::ROLE_STAF,
        ])->assertRedirect();
        $this->actingAs($unitAdmin)->post('/users', [
            'name' => 'Pimpinan PAUD',
            'email' => 'pimpinan-paud@test.local',
            'password' => 'Password123!',
            'role' => User::ROLE_PIMPINAN,
        ])->assertRedirect();
        $this->actingAs($unitAdmin)->post('/users', [
            'name' => 'Admin Tambahan',
            'email' => 'admin-tambahan@test.local',
            'password' => 'Password123!',
            'role' => User::ROLE_ADMIN,
        ])->assertSessionHasErrors('role');

        $this->actingAs($unitAdmin)->get('/unit-admins')->assertNotFound();
        $this->actingAs($unitAdmin)->get('/users')
            ->assertInertia(fn ($page) => $page
                ->where('canAssignUnitAdmins', false)
                ->where('users.total', 2));
        $this->assertDatabaseHas('users', [
            'email' => 'staf-paud@test.local',
            'unit_id' => $paud->id,
            'role' => User::ROLE_STAF,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'pimpinan-paud@test.local',
            'unit_id' => $paud->id,
            'role' => User::ROLE_PIMPINAN,
        ]);

        $this->assertSame($foundation->id, $foundationAdmin->unit_id);
    }

    public function test_database_seeder_creates_classifications_and_only_the_bootstrap_foundation_admin(): void
    {
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        config()->set('app.seed_tu_password', 'YayasanPassword123!');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        foreach (OrganizationalUnit::all() as $unit) {
            $expectedClassifications = $unit->slug === 'yayasan' ? 9 : 8;
            $this->assertSame($expectedClassifications, KlasifikasiSurat::where('unit_id', $unit->id)->count());
        }

        $this->assertDatabaseHas('users', [
            'email' => 'tu@putraharapan.my.id',
            'name' => 'Tata Usaha Yayasan',
            'jabatan' => 'Tata Usaha Yayasan',
            'unit_id' => $foundation->id,
            'role' => User::ROLE_ADMIN,
        ]);
        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check(
            'YayasanPassword123!',
            User::where('email', 'tu@putraharapan.my.id')->value('password'),
        ));
    }

    public function test_sent_inter_unit_letter_is_delivered_once_to_recipient_incoming_and_notified(): void
    {
        Notification::fake();
        Storage::fake('documents');

        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $tk = OrganizationalUnit::where('slug', 'tk')->firstOrFail();
        $senderAdmin = $this->makeUser(User::ROLE_ADMIN, 'sender@test.local', $paud->id);
        $recipientAdmin = $this->makeUser(User::ROLE_ADMIN, 'recipient@test.local', $tk->id);
        $senderClassification = KlasifikasiSurat::create([
            'unit_id' => $paud->id,
            'kode' => '001',
            'nama' => 'Umum',
        ]);
        $recipientClassification = KlasifikasiSurat::create([
            'unit_id' => $tk->id,
            'kode' => '001',
            'nama' => 'Umum',
        ]);

        $this->actingAs($senderAdmin)->post('/surat-keluar', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => 'Kepala TK',
            'tujuan_unit_id' => $tk->id,
            'perihal' => 'Undangan Rapat Antarunit',
            'klasifikasi_id' => $senderClassification->id,
            'sifat' => 'penting',
            'status' => 'draft',
            'lampiran' => UploadedFile::fake()->createWithContent('undangan.pdf', 'isi surat'),
        ])->assertRedirect();

        $suratKeluar = SuratKeluar::firstOrFail();
        $this->assertSame(0, SuratMasuk::withoutGlobalScope('organizational_unit')->count());

        $senderLeader = $this->makeUser(User::ROLE_PIMPINAN, 'sender-leader@test.local', $paud->id);
        $this->actingAs($senderAdmin)->post("/surat-keluar/{$suratKeluar->id}/ajukan")->assertRedirect();
        $pengajuan = $suratKeluar->pengajuan;
        $this->actingAs($senderLeader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();

        $suratKeluar->refresh();
        $suratMasuk = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('surat_keluar_id', $suratKeluar->id)
            ->firstOrFail();

        $this->assertNotNull($suratKeluar->archived_at);
        $this->assertSame($tk->id, $suratMasuk->unit_id);
        $this->assertSame($recipientAdmin->id, $suratMasuk->user_id);
        $this->assertSame($recipientClassification->id, $suratMasuk->klasifikasi_id);
        $this->assertSame('PAUD', $suratMasuk->asal);
        $this->assertSame($suratKeluar->nomor_surat, $suratMasuk->nomor_surat_asal);
        $this->assertSame('Undangan Rapat Antarunit', $suratMasuk->perihal);
        $this->assertSame('diterima', $suratMasuk->status);
        Storage::disk('documents')->assertExists($suratMasuk->lampiran);

        Notification::assertSentTo($recipientAdmin, AppNotification::class, fn (AppNotification $notification) => $notification->judul === 'Surat Antar Unit Baru'
        );

        $this->actingAs($recipientAdmin)->get('/surat-masuk')
            ->assertInertia(fn ($page) => $page->where('surat.total', 1));
        $this->actingAs($recipientAdmin)->get("/surat-masuk/{$suratMasuk->id}")->assertOk();
        $this->actingAs($recipientAdmin)->get("/surat-keluar/{$suratKeluar->id}")->assertNotFound();

        $this->actingAs($senderAdmin)->post("/pengajuan/{$pengajuan->id}/selesai")
            ->assertStatus(422);

        $this->assertSame(
            1,
            SuratMasuk::withoutGlobalScope('organizational_unit')->where('surat_keluar_id', $suratKeluar->id)->count(),
        );
        $this->actingAs($senderAdmin)->delete("/surat-keluar/{$suratKeluar->id}")
            ->assertForbidden();
    }

    public function test_request_is_delivered_to_the_recipient_unit_after_pimpinan_approval(): void
    {
        Notification::fake();

        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $admin = $this->makeUser(User::ROLE_ADMIN, 'request-admin@test.local', $foundation->id);
        $staff = $this->makeUser(User::ROLE_STAF, 'request-staff@test.local', $foundation->id);
        $leader = $this->makeUser(User::ROLE_PIMPINAN, 'request-leader@test.local', $foundation->id);
        $recipientAdmin = $this->makeUser(User::ROLE_ADMIN, 'request-recipient@test.local', $paud->id);
        $sourceClassification = KlasifikasiSurat::create([
            'unit_id' => $foundation->id,
            'kode' => '001',
            'nama' => 'Umum',
        ]);
        KlasifikasiSurat::create([
            'unit_id' => $paud->id,
            'kode' => '001',
            'nama' => 'Umum',
        ]);

        $this->actingAs($staff)->post('/pengajuan', [
            'tujuan' => 'Kepala PAUD',
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Permohonan Antarunit',
            'klasifikasi_id' => $sourceClassification->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $pengajuan = PengajuanSurat::firstOrFail();
        $this->assertSame($paud->id, $pengajuan->tujuan_unit_id);
        $this->assertSame(0, SuratMasuk::withoutGlobalScope('organizational_unit')->count());

        $this->actingAs($admin)->post("/pengajuan/{$pengajuan->id}/dokumen", [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => $pengajuan->tujuan,
            'tujuan_unit_id' => $paud->id,
            'perihal' => $pengajuan->perihal,
            'klasifikasi_id' => $sourceClassification->id,
            'sifat' => 'biasa',
        ])->assertRedirect();
        $pengajuan->refresh();
        $this->actingAs($leader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertRedirect();

        $outgoing = SuratKeluar::withoutGlobalScope('organizational_unit')->findOrFail($pengajuan->surat_keluar_id);
        $incoming = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('surat_keluar_id', $outgoing->id)
            ->firstOrFail();

        $this->assertSame($paud->id, $outgoing->tujuan_unit_id);
        $this->assertSame($paud->id, $incoming->unit_id);
        $this->assertSame(PengajuanSurat::STATUS_SELESAI, $pengajuan->fresh()->status);
        Notification::assertSentTo($recipientAdmin, AppNotification::class, fn (AppNotification $notification) => $notification->judul === 'Surat Antar Unit Baru'
        );
    }

    public function test_inter_unit_send_is_rejected_when_recipient_unit_has_no_admin(): void
    {
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $tk = OrganizationalUnit::where('slug', 'tk')->firstOrFail();
        $senderAdmin = $this->makeUser(User::ROLE_ADMIN, 'sender-no-recipient@test.local', $paud->id);
        $senderLeader = $this->makeUser(User::ROLE_PIMPINAN, 'sender-leader-no-recipient@test.local', $paud->id);
        $classification = KlasifikasiSurat::create([
            'unit_id' => $paud->id,
            'kode' => '001',
            'nama' => 'Umum',
        ]);

        $this->actingAs($senderAdmin)->post('/surat-keluar', [
            'tanggal_surat' => now()->toDateString(),
            'tujuan' => 'Kepala TK',
            'tujuan_unit_id' => $tk->id,
            'perihal' => 'Surat Tanpa Admin Tujuan',
            'klasifikasi_id' => $classification->id,
            'sifat' => 'biasa',
        ])->assertRedirect();

        $suratKeluar = SuratKeluar::withoutGlobalScope('organizational_unit')->firstOrFail();
        $pengajuan = $suratKeluar->pengajuan;
        $this->actingAs($senderAdmin)->post("/surat-keluar/{$suratKeluar->id}/ajukan")->assertRedirect();
        $this->actingAs($senderLeader)->post("/pengajuan/{$pengajuan->id}/periksa", [
            'keputusan' => 'setujui',
        ])->assertSessionHasErrors('tujuan_unit_id');

        $this->assertSame(1, SuratKeluar::withoutGlobalScope('organizational_unit')->count());
        $this->assertSame(0, SuratMasuk::withoutGlobalScope('organizational_unit')->count());
    }

    public function test_foundation_manages_cross_unit_employment_documents_without_exposing_them_to_source_admin(): void
    {
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $foundationAdmin = $this->makeUser(User::ROLE_ADMIN, 'employment-foundation-admin@test.local', $foundation->id);
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'employment-paud-admin@test.local', $paud->id);
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'employment-paud-staff@test.local', $paud->id);
        $foundationClassification = KlasifikasiSurat::where('unit_id', $foundation->id)
            ->where('kode', 'SK')
            ->firstOrFail();

        $this->actingAs($paudStaff)->post('/pengajuan', [
            'tujuan' => 'Guru PAUD',
            'perihal' => 'Surat Keputusan Pengangkatan',
            'klasifikasi_id' => $foundationClassification->id,
            'sifat' => 'penting',
            'jenis_dokumen' => 'sk',
        ])->assertForbidden();

        $this->assertDatabaseCount('pengajuan_surat', 0);

        $this->actingAs($paudAdmin)->get('/pengajuan?tab=semua')
            ->assertInertia(fn ($page) => $page->where('pengajuan.total', 0));
        $this->actingAs($paudAdmin)->get('/sk')->assertForbidden();
        $this->actingAs($foundationAdmin)->post('/sk', [
            'tujuan_unit_id' => $paud->id,
            'perihal' => 'Surat Keputusan Pengangkatan',
            'template_sk' => 'sk-dasar',
            'klasifikasi_id' => $foundationClassification->id,
            'sifat' => 'penting',
        ])->assertRedirect();
        $pengajuan = PengajuanSurat::withoutGlobalScope('organizational_unit')->firstOrFail();

        $this->assertSame('sk', $pengajuan->jenis_dokumen);
        $this->actingAs($paudAdmin)->get("/pengajuan/{$pengajuan->id}")->assertNotFound();
        $this->actingAs($foundationAdmin)->get("/pengajuan/{$pengajuan->id}")->assertOk();
    }
}
