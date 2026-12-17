<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MdmAccountSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_foundation_admin_can_sync_active_mdm_accounts_without_overwriting_local_roles_or_passwords(): void
    {
        $foundation = OrganizationalUnit::query()->where('slug', 'yayasan')->firstOrFail();
        $paud = OrganizationalUnit::query()->where('slug', 'paud')->firstOrFail();
        $tk = OrganizationalUnit::query()->where('slug', 'tk')->firstOrFail();
        $sma = OrganizationalUnit::query()->where('slug', 'sma')->firstOrFail();
        $admin = User::factory()->create([
            'email' => 'foundation-admin@example.test',
            'role' => User::ROLE_ADMIN,
            'unit_id' => $foundation->id,
        ]);
        $staff = User::factory()->create([
            'name' => 'Nama Lama',
            'email' => 'staff@example.test',
            'password' => 'OldPass1!',
            'role' => User::ROLE_STAF,
            'jabatan' => 'Jabatan Lama',
            'unit_id' => $sma->id,
        ]);
        $leader = User::factory()->create([
            'email' => 'leader@example.test',
            'role' => User::ROLE_PIMPINAN,
            'unit_id' => $sma->id,
        ]);

        $this->fakeMdm([
            $this->mdmRecord('staff@example.test', 'Nama MDM Staff', 'PAUD', 'Staf Guru'),
            $this->mdmRecord('leader@example.test', 'Nama MDM Pimpinan', 'TK', 'Kepala Sekolah'),
            $this->mdmRecord('new@example.test', 'Nama MDM Baru', 'TK', 'Guru'),
        ]);

        $this->actingAs($admin)
            ->get('/users/mdm-sync')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('users/mdm-sync')
                ->has('accounts', 3)
                ->where('accounts.0.unit_id', $paud->id));

        $this->actingAs($admin)->post('/users/mdm-sync', [
            'accounts' => [
                ['email' => 'staff@example.test', 'unit_id' => $paud->id, 'password' => ''],
                ['email' => 'leader@example.test', 'unit_id' => $sma->id, 'password' => ''],
                ['email' => 'new@example.test', 'unit_id' => $tk->id, 'password' => 'NewAccount1!'],
            ],
        ])->assertRedirect(route('users.index'));

        $staff->refresh();
        $leader->refresh();
        $newUser = User::query()->where('email', 'new@example.test')->firstOrFail();

        $this->assertSame('Nama MDM Staff', $staff->name);
        $this->assertSame('Staf Guru', $staff->jabatan);
        $this->assertSame($paud->id, $staff->unit_id);
        $this->assertTrue(Hash::check('OldPass1!', $staff->password));
        $this->assertSame('pimpinan', $leader->role);
        $this->assertSame($sma->id, $leader->unit_id);
        $this->assertSame('Nama MDM Pimpinan', $leader->name);
        $this->assertSame(User::ROLE_STAF, $newUser->role);
        $this->assertSame($tk->id, $newUser->unit_id);
        $this->assertTrue(Hash::check('NewAccount1!', $newUser->password));
        $this->assertNotSame($admin->id, $newUser->id);
    }

    public function test_new_mdm_accounts_require_distinct_passwords(): void
    {
        $foundation = OrganizationalUnit::query()->where('slug', 'yayasan')->firstOrFail();
        $unit = OrganizationalUnit::query()->where('slug', 'paud')->firstOrFail();
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'unit_id' => $foundation->id,
        ]);

        $this->fakeMdm([
            $this->mdmRecord('one@example.test', 'Satu', 'PAUD', 'Guru'),
            $this->mdmRecord('two@example.test', 'Dua', 'PAUD', 'Guru'),
        ]);

        $this->actingAs($admin)->post('/users/mdm-sync', [
            'accounts' => [
                ['email' => 'one@example.test', 'unit_id' => $unit->id, 'password' => 'SamePassword1!'],
                ['email' => 'two@example.test', 'unit_id' => $unit->id, 'password' => 'SamePassword1!'],
            ],
        ])->assertSessionHasErrors('accounts.1.password');

        $this->assertDatabaseMissing('users', ['email' => 'one@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'two@example.test']);
    }

    public function test_unit_admin_cannot_access_mdm_account_sync(): void
    {
        $unit = OrganizationalUnit::query()->where('slug', 'paud')->firstOrFail();
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'unit_id' => $unit->id,
        ]);

        $this->actingAs($admin)->get('/users/mdm-sync')->assertForbidden();
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    private function fakeMdm(array $records): void
    {
        config()->set('services.gevano.url', 'https://mdm.test/api/v1');
        config()->set('services.gevano.token', 'test-token');
        config()->set('services.gevano.ca_bundle', null);

        Http::fake([
            'https://mdm.test/api/v1/karyawan' => Http::response(['data' => $records]),
            'https://mdm.test/api/v1/guru' => Http::response(['data' => []]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mdmRecord(string $email, string $name, string $unit, string $role): array
    {
        return [
            'id' => str_replace(['@', '.'], '-', $email),
            'nip' => null,
            'nama' => $name,
            'email' => $email,
            'unit_id' => 'external-'.$unit,
            'unit' => [
                'nama_unit' => $unit,
                'kode_unit' => mb_strtolower($unit),
                'jenjang' => $unit,
            ],
            'role' => $role,
            'is_aktif' => true,
        ];
    }
}
