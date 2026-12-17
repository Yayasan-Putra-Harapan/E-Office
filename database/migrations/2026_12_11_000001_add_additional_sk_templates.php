<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('template_surat')->insert([
            [
                'nama' => 'SK Pengangkatan',
                'slug' => 'sk-pengangkatan',
                'jenis_dokumen' => 'sk',
                'deskripsi' => 'Keputusan pengangkatan pegawai atau guru.',
                'isi' => '<p><strong>SURAT KEPUTUSAN PENGANGKATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan saat ini: {jabatan}</li><li>Diangkat sebagai: {jabatan_baru}</li><li>Unit kerja: {unit_tujuan}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Ketentuan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama' => 'SK Mutasi / Penempatan',
                'slug' => 'sk-mutasi-penempatan',
                'jenis_dokumen' => 'sk',
                'deskripsi' => 'Keputusan mutasi atau penempatan pegawai ke unit kerja.',
                'isi' => '<p><strong>SURAT KEPUTUSAN MUTASI / PENEMPATAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit asal: {unit_asal}</li><li>Unit penempatan: {unit_tujuan}</li><li>Jabatan baru: {jabatan_baru}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Alasan mutasi / penempatan: {alasan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama' => 'SK Pemberhentian',
                'slug' => 'sk-pemberhentian',
                'jenis_dokumen' => 'sk',
                'deskripsi' => 'Keputusan pemberhentian pegawai atau guru.',
                'isi' => '<p><strong>SURAT KEPUTUSAN PEMBERHENTIAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit kerja: {unit_tujuan}</li><li>Tanggal pemberhentian: {tanggal_berakhir}</li></ol><p>Alasan pemberhentian: {alasan_pemberhentian}</p><p>Hak dan kewajiban yang masih harus diselesaikan: {ketentuan}</p><p>Keputusan ini berlaku sejak tanggal ditetapkan.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama' => 'SK Tugas Tambahan',
                'slug' => 'sk-tugas-tambahan',
                'jenis_dokumen' => 'sk',
                'deskripsi' => 'Keputusan penugasan tambahan untuk pegawai atau guru.',
                'isi' => '<p><strong>SURAT KEPUTUSAN TUGAS TAMBAHAN</strong></p><p>Nomor: {nomor_surat}</p><p><strong>Menimbang:</strong> {dasar_pertimbangan}</p><p><strong>Mengingat:</strong> {dasar_hukum}</p><p><strong>MEMUTUSKAN</strong></p><p><strong>Menetapkan:</strong></p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit kerja: {unit_tujuan}</li><li>Tugas tambahan: {tugas_tambahan}</li><li>Berlaku mulai: {tanggal_mulai}</li><li>Sampai dengan: {tanggal_berakhir}</li></ol><p>Yang bersangkutan melaksanakan tugas dengan penuh tanggung jawab dan melaporkan hasilnya kepada pimpinan.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('template_surat')->whereIn('slug', [
            'sk-pengangkatan',
            'sk-mutasi-penempatan',
            'sk-pemberhentian',
            'sk-tugas-tambahan',
        ])->delete();
    }
};
