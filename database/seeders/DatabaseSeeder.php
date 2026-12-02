<?php

namespace Database\Seeders;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $foundationId = OrganizationalUnit::foundationId();

        $this->seedUser('admin@surat.test', 'Tata Usaha Yayasan', User::ROLE_ADMIN, 'Tata Usaha Yayasan', $foundationId);
        $this->seedUser('pimpinan@surat.test', 'Ketua Yayasan', User::ROLE_PIMPINAN, 'Ketua Yayasan', $foundationId);
        $this->seedUser('staf@surat.test', 'Budi Santoso', User::ROLE_STAF, 'Pegawai Yayasan', $foundationId);
        $this->seedUser('siti@surat.test', 'Siti Aminah', User::ROLE_STAF, 'Pegawai Yayasan', $foundationId);

        foreach (OrganizationalUnit::query()->where('slug', '!=', 'yayasan')->get() as $unit) {
            $this->seedUser(
                "pimpinan.{$unit->slug}@surat.test",
                "Pimpinan {$unit->name}",
                User::ROLE_PIMPINAN,
                "Kepala {$unit->name}",
                $unit->id,
            );
            $this->seedUser(
                "tu.{$unit->slug}@surat.test",
                "Tata Usaha {$unit->name}",
                User::ROLE_ADMIN,
                "Tata Usaha {$unit->name}",
                $unit->id,
            );
            $this->seedUser(
                "staf.{$unit->slug}@surat.test",
                "Pegawai {$unit->name}",
                User::ROLE_STAF,
                "Pegawai {$unit->name}",
                $unit->id,
            );
        }

        $klasifikasiData = [
            ['kode' => '001', 'nama' => 'Umum', 'deskripsi' => 'Surat yang tidak termasuk klasifikasi lain.'],
            ['kode' => '002', 'nama' => 'Kepegawaian', 'deskripsi' => 'Surat urusan pegawai dan SDM.'],
            ['kode' => '003', 'nama' => 'Keuangan', 'deskripsi' => 'Surat urusan anggaran dan keuangan.'],
            ['kode' => '004', 'nama' => 'Pengadaan', 'deskripsi' => 'Surat pengadaan barang dan jasa.'],
            ['kode' => '005', 'nama' => 'Perizinan', 'deskripsi' => 'Surat perizinan dan rekomendasi.'],
            ['kode' => '006', 'nama' => 'Kesiswaan', 'deskripsi' => 'Surat terkait kegiatan kesiswaan.'],
            ['kode' => '007', 'nama' => 'Kurikulum', 'deskripsi' => 'Surat terkait kegiatan kurikulum.'],
        ];

        foreach (OrganizationalUnit::query()->get() as $unit) {
            foreach ($klasifikasiData as $item) {
                KlasifikasiSurat::firstOrCreate(
                    ['unit_id' => $unit->id, 'kode' => $item['kode']],
                    ['nama' => $item['nama'], 'deskripsi' => $item['deskripsi']],
                );
            }
        }

    }

    private function seedUser(string $email, string $name, string $role, string $jabatan, int $unitId): void
    {
        $user = User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make('password'),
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
