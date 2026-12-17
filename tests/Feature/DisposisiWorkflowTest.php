<?php

namespace Tests\Feature;

use App\Models\Disposisi;
use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DisposisiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_disposition_authority_is_unit_scoped_and_follow_up_archives_the_incoming_letter(): void
    {
        $foundation = OrganizationalUnit::where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $tk = OrganizationalUnit::where('slug', 'tk')->firstOrFail();
        $foundationLeader = $this->makeUser(User::ROLE_PIMPINAN, 'leader.yayasan@test.local', $foundation->id);
        $paudLeader = $this->makeUser(User::ROLE_PIMPINAN, 'leader.paud@test.local', $paud->id);
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'staff.paud@test.local', $paud->id);
        $tkAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.tk@test.local', $tk->id);
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'admin.paud@test.local', $paud->id);
        $foreignLetter = $this->makeIncoming($tkAdmin, $tk->id, 'Surat TK');
        $unitLetter = $this->makeIncoming($paudAdmin, $paud->id, 'Surat PAUD');

        $this->actingAs($foundationLeader)->post('/disposisi', [
            'surat_masuk_id' => $foreignLetter->id,
            'kepada_user_id' => $paudLeader->id,
            'catatan' => 'Tindak lanjuti di tingkat unit.',
            'sifat' => 'penting',
        ])->assertRedirect();

        $this->actingAs($paudLeader)->get("/surat-masuk/{$foreignLetter->id}")
            ->assertInertia(fn ($page) => $page->where('canDisposisi', false));

        $this->actingAs($paudLeader)->post('/disposisi', [
            'surat_masuk_id' => $foreignLetter->id,
            'kepada_user_id' => $paudStaff->id,
            'catatan' => 'Teruskan kepada staf.',
            'sifat' => 'biasa',
        ])->assertForbidden();

        $this->actingAs($paudLeader)->post('/disposisi', [
            'surat_masuk_id' => $unitLetter->id,
            'kepada_user_id' => $paudStaff->id,
            'catatan' => 'Mohon ditindaklanjuti.',
            'sifat' => 'biasa',
        ])->assertRedirect();

        $disposisi = Disposisi::withoutGlobalScope('organizational_unit')
            ->where('surat_masuk_id', $unitLetter->id)
            ->firstOrFail();

        $this->actingAs($paudStaff)->get('/disposisi?tab=semua')
            ->assertInertia(fn ($page) => $page
                ->where('tab', 'diterima')
                ->where('disposisi.total', 1));

        $this->actingAs($paudStaff)->patch("/disposisi/{$disposisi->id}", [
            'status' => 'selesai',
        ])->assertSessionHasErrors('catatan_tindak_lanjut');
        $this->assertNull(SuratMasuk::withoutGlobalScope('organizational_unit')
            ->findOrFail($unitLetter->id)->archived_at);

        $this->actingAs($paudStaff)->patch("/disposisi/{$disposisi->id}", [
            'status' => 'selesai',
            'catatan_tindak_lanjut' => 'Permohonan sudah ditindaklanjuti.',
        ])->assertRedirect();

        $disposisi->refresh();
        $completedLetter = SuratMasuk::withoutGlobalScope('organizational_unit')->findOrFail($unitLetter->id);
        $this->assertSame('selesai', $disposisi->status);
        $this->assertSame('Permohonan sudah ditindaklanjuti.', $disposisi->catatan_tindak_lanjut);
        $this->assertSame('selesai', $completedLetter->status);
        $this->assertNotNull($completedLetter->archived_at);
    }

    public function test_staff_only_sees_assigned_incoming_letters_and_unit_leader_can_process_them(): void
    {
        $paud = OrganizationalUnit::where('slug', 'paud')->firstOrFail();
        $tk = OrganizationalUnit::where('slug', 'tk')->firstOrFail();
        $paudAdmin = $this->makeUser(User::ROLE_ADMIN, 'incoming-admin.paud@test.local', $paud->id);
        $paudLeader = $this->makeUser(User::ROLE_PIMPINAN, 'incoming-leader.paud@test.local', $paud->id);
        $paudStaff = $this->makeUser(User::ROLE_STAF, 'incoming-staff.paud@test.local', $paud->id);
        $tkAdmin = $this->makeUser(User::ROLE_ADMIN, 'incoming-admin.tk@test.local', $tk->id);
        $unitLetter = $this->makeIncoming($paudAdmin, $paud->id, 'Surat Unit PAUD');
        $assignedLetter = $this->makeIncoming($paudAdmin, $paud->id, 'Surat Disposisi PAUD');
        $otherUnitLetter = $this->makeIncoming($tkAdmin, $tk->id, 'Surat Unit TK');

        $this->actingAs($paudStaff)->get('/surat-masuk')
            ->assertInertia(fn ($page) => $page->where('surat.total', 0));
        $this->actingAs($paudStaff)->get("/surat-masuk/{$unitLetter->id}")->assertNotFound();

        $this->actingAs($paudLeader)->get('/surat-masuk')
            ->assertInertia(fn ($page) => $page->where('surat.total', 2));
        $this->actingAs($paudLeader)->get("/surat-masuk/{$unitLetter->id}")
            ->assertInertia(fn ($page) => $page->where('surat.can_transition', true));

        $this->actingAs($paudLeader)->post('/disposisi', [
            'surat_masuk_id' => $assignedLetter->id,
            'kepada_user_id' => $paudStaff->id,
            'catatan' => 'Mohon ditindaklanjuti.',
            'sifat' => 'biasa',
        ])->assertRedirect();

        $this->actingAs($paudStaff)->get('/surat-masuk')
            ->assertInertia(fn ($page) => $page->where('surat.total', 1));
        $this->actingAs($paudStaff)->get("/surat-masuk/{$assignedLetter->id}")->assertOk();
        $this->actingAs($paudStaff)->get("/surat-masuk/{$unitLetter->id}")->assertNotFound();

        $this->actingAs($paudLeader)->post("/surat-masuk/{$unitLetter->id}/transisi", [
            'event' => 'proses',
        ])->assertRedirect();
        $this->actingAs($paudLeader)->post("/surat-masuk/{$unitLetter->id}/transisi", [
            'event' => 'selesai_buat',
        ])->assertRedirect();

        $unitLetter->refresh();
        $this->assertSame('selesai', $unitLetter->status);
        $this->assertNotNull($unitLetter->archived_at);

        $this->actingAs($paudLeader)->post("/surat-masuk/{$otherUnitLetter->id}/transisi", [
            'event' => 'proses',
        ])->assertNotFound();
    }

    private function makeUser(string $role, string $email, int $unitId): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'unit_id' => $unitId,
        ]);
    }

    private function makeIncoming(User $admin, int $unitId, string $subject): SuratMasuk
    {
        $classification = KlasifikasiSurat::withoutGlobalScope('organizational_unit')->firstOrCreate(
            ['unit_id' => $unitId, 'kode' => '001'],
            ['nama' => 'Umum'],
        );

        return SuratMasuk::withoutGlobalScope('organizational_unit')->create([
            'nomor_agenda' => sprintf(
                'SM/%d/%03d',
                $unitId,
                SuratMasuk::withoutGlobalScope('organizational_unit')->where('unit_id', $unitId)->count() + 1,
            ),
            'tanggal_surat' => today(),
            'tanggal_diterima' => today(),
            'asal' => 'Instansi Pengirim',
            'perihal' => $subject,
            'klasifikasi_id' => $classification->id,
            'sifat' => 'biasa',
            'status' => 'diterima',
            'user_id' => $admin->id,
            'unit_id' => $unitId,
        ]);
    }
}
