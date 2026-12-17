<?php

namespace Database\Seeders;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $foundationId = OrganizationalUnit::foundationId();
        $admin = ['email' => 'tu@putraharapan.my.id', 'name' => 'Tata Usaha Yayasan'];
        $password = config('app.seed_tu_password');

        $validated = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', PasswordRules::strong()]],
        )->validate();

        $this->seedUser(
            $admin['email'],
            $admin['name'],
            User::ROLE_ADMIN,
            $admin['name'],
            $foundationId,
            $validated['password'],
        );

        $klasifikasiData = [
            ['kode' => '001', 'nama' => 'Umum', 'deskripsi' => 'Surat yang tidak termasuk klasifikasi lain.'],
            ['kode' => '002', 'nama' => 'Kepegawaian', 'deskripsi' => 'Surat urusan pegawai dan SDM.'],
            ['kode' => '003', 'nama' => 'Keuangan', 'deskripsi' => 'Surat urusan anggaran dan keuangan.'],
            ['kode' => '004', 'nama' => 'Pengadaan', 'deskripsi' => 'Surat pengadaan barang dan jasa.'],
            ['kode' => '005', 'nama' => 'Perizinan', 'deskripsi' => 'Surat perizinan dan rekomendasi.'],
            ['kode' => '006', 'nama' => 'Kesiswaan', 'deskripsi' => 'Surat terkait kegiatan kesiswaan.'],
            ['kode' => '007', 'nama' => 'Kurikulum', 'deskripsi' => 'Surat terkait kegiatan kurikulum.'],
            ['kode' => 'SK', 'nama' => 'SK', 'deskripsi' => 'Surat Keputusan.'],
        ];

        foreach (OrganizationalUnit::query()->get() as $unit) {
            foreach ($klasifikasiData as $item) {
                KlasifikasiSurat::firstOrCreate(
                    ['unit_id' => $unit->id, 'kode' => $item['kode']],
                    ['nama' => $item['nama'], 'deskripsi' => $item['deskripsi']],
                );
            }
        }

        KlasifikasiSurat::firstOrCreate(
            ['unit_id' => $foundationId, 'kode' => 'KG'],
            ['nama' => 'Kontrak Guru', 'deskripsi' => 'Dokumen perjanjian kerja Guru.'],
        );
    }

    private function seedUser(string $email, string $name, string $role, string $jabatan, int $unitId, string $password): void
    {
        $user = User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make($password),
            'role' => $role,
            'jabatan' => $jabatan,
            'unit_id' => $unitId,
        ]);

        if (! $user->wasRecentlyCreated) {
            $user->forceFill([
                'name' => $name,
                'role' => $role,
                'jabatan' => $jabatan,
                'unit_id' => $unitId,
            ])->save();
        }
    }
}
