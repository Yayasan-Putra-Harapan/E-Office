<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('organizational_units')->get(['id']) as $unit) {
            $classification = DB::table('klasifikasi_surat')
                ->where('unit_id', $unit->id)
                ->where('kode', 'SK')
                ->first();

            if ($classification) {
                DB::table('klasifikasi_surat')
                    ->where('id', $classification->id)
                    ->update([
                        'nama' => 'SK',
                        'deskripsi' => 'Surat Keputusan.',
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::table('klasifikasi_surat')->insert([
                'unit_id' => $unit->id,
                'kode' => 'SK',
                'nama' => 'SK',
                'deskripsi' => 'Surat Keputusan.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $templates = [
            'sk-dasar' => [
                '<p><strong>SURAT KEPUTUSAN</strong></p><p>Nomor: {nomor_surat}</p><p>Menimbang dan memperhatikan kebutuhan organisasi, dengan ini Yayasan menetapkan:</p><p><strong>MEMUTUSKAN</strong></p><p>Menetapkan:</p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit: {unit_tujuan}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
                '<p><strong>SURAT KEPUTUSAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong> {isi_keputusan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
            ],
            'sk-pengangkatan' => [
                '<p><strong>SURAT KEPUTUSAN PENGANGKATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan saat ini: {jabatan}</li><li>Diangkat sebagai: {jabatan_baru}</li><li>Unit kerja: {unit_tujuan}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Ketentuan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
                '<p><strong>SURAT KEPUTUSAN PENGANGKATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong> {isi_keputusan}</p><p>Ketentuan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
            ],
            'sk-mutasi-penempatan' => [
                '<p><strong>SURAT KEPUTUSAN MUTASI / PENEMPATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit asal: {unit_asal}</li><li>Unit penempatan: {unit_tujuan}</li><li>Jabatan baru: {jabatan_baru}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Alasan mutasi / penempatan: {alasan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
                '<p><strong>SURAT KEPUTUSAN MUTASI / PENEMPATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong> {isi_keputusan}</p><p>Ketentuan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
            ],
            'sk-pemberhentian' => [
                '<p><strong>SURAT KEPUTUSAN PEMBERHENTIAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit kerja: {unit_tujuan}</li><li>Tanggal pemberhentian: {tanggal_berakhir}</li></ol><p>Alasan pemberhentian: {alasan_pemberhentian}</p><p>Hak dan kewajiban yang masih harus diselesaikan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
                '<p><strong>SURAT KEPUTUSAN PEMBERHENTIAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong> {isi_keputusan}</p><p>Ketentuan penyelesaian: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
            ],
            'sk-tugas-tambahan' => [
                '<p><strong>SURAT KEPUTUSAN TUGAS TAMBAHAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit kerja: {unit_tujuan}</li><li>Tugas tambahan: {tugas_tambahan}</li><li>Berlaku mulai: {tanggal_mulai}</li><li>Sampai dengan: {tanggal_berakhir}</li></ol><p>Yang bersangkutan melaksanakan tugas dengan penuh tanggung jawab dan melaporkan hasilnya kepada pimpinan.</p>',
                '<p><strong>SURAT KEPUTUSAN TUGAS TAMBAHAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong> {isi_keputusan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
            ],
        ];

        foreach ($templates as $slug => [$oldBody, $newBody]) {
            DB::table('template_surat')
                ->where('slug', $slug)
                ->where('isi', $oldBody)
                ->update([
                    'isi' => $newBody,
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        // Keep the SK classification and generic template updates to avoid removing in-use data.
    }
};
