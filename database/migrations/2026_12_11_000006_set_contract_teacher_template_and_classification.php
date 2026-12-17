<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $foundationId = DB::table('organizational_units')->where('slug', 'yayasan')->value('id');

        if ($foundationId === null) {
            throw new RuntimeException('Unit Yayasan belum tersedia untuk klasifikasi Kontrak Guru.');
        }

        $classification = DB::table('klasifikasi_surat')
            ->where('unit_id', $foundationId)
            ->where('kode', 'KG')
            ->first();

        if ($classification) {
            DB::table('klasifikasi_surat')
                ->where('id', $classification->id)
                ->update([
                    'nama' => 'Kontrak Guru',
                    'deskripsi' => 'Dokumen perjanjian kerja Guru.',
                    'updated_at' => now(),
                ]);
            $classificationId = $classification->id;
        } else {
            $classificationId = DB::table('klasifikasi_surat')->insertGetId([
                'unit_id' => $foundationId,
                'kode' => 'KG',
                'nama' => 'Kontrak Guru',
                'deskripsi' => 'Dokumen perjanjian kerja Guru.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('pengajuan_surat')
            ->where('jenis_dokumen', 'kontrak_guru')
            ->update(['klasifikasi_id' => $classificationId]);
        DB::table('surat_keluar')
            ->where('jenis_dokumen', 'kontrak_guru')
            ->update(['klasifikasi_id' => $classificationId]);

        $oldTemplate = '<p><strong>PERJANJIAN KERJA GURU</strong></p><p>Pihak yang ditugaskan:</p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit: {unit_tujuan}</li></ol><p>Masa kerja: {tanggal_mulai} sampai dengan {tanggal_berakhir}.</p><p>Ketentuan hak, kewajiban, dan hal lain yang disepakati:</p><p>{ketentuan}</p><p>Perjanjian ini dibuat untuk dipatuhi oleh para pihak.</p>';
        $contractTemplate = '<p><strong>PERJANJIAN KERJA GURU</strong></p><p>Nomor: {nomor_surat}</p><p>Pada tanggal {tanggal}, bertempat di {tempat}, para pihak yang bertanda tangan di bawah ini sepakat mengadakan perjanjian kerja dengan ketentuan berikut.</p><p><strong>PIHAK PERTAMA</strong></p><p>Yayasan Putra Harapan Banyumas, selaku pemberi kerja, diwakili oleh Ketua Yayasan.</p><p><strong>PIHAK KEDUA</strong></p><p>Nama: {penerima}<br>NIP: {nip}<br>Jabatan: {jabatan}<br>Unit kerja: {unit_tujuan}</p><p><strong>Pasal 1 — Jabatan dan Tugas</strong></p><p>Pihak Kedua melaksanakan tugas sebagai {jabatan} pada {unit_tujuan}, termasuk tugas pembelajaran, pembimbingan, administrasi pembelajaran, dan tugas lain yang diberikan sesuai kebutuhan unit.</p><p><strong>Pasal 2 — Jangka Waktu</strong></p><p>Perjanjian berlaku sejak {tanggal_mulai} sampai dengan {tanggal_berakhir}. Perpanjangan atau perubahan masa kerja ditetapkan berdasarkan kesepakatan para pihak.</p><p><strong>Pasal 3 — Hak dan Kewajiban</strong></p><p>Pihak Kedua berhak memperoleh hak dan fasilitas sesuai kebijakan Yayasan dan kesepakatan para pihak. Pihak Kedua wajib menjalankan tugas dengan tanggung jawab, mematuhi peraturan Yayasan dan unit kerja, menjaga kerahasiaan, serta melaporkan pelaksanaan tugas kepada atasan.</p><p><strong>Pasal 4 — Honorarium dan Ketentuan Tambahan</strong></p><p>Ketentuan honorarium, fasilitas, dan hal lain yang disepakati para pihak: {ketentuan}</p><p><strong>Pasal 5 — Perubahan dan Pengakhiran</strong></p><p>Perubahan atau pengakhiran perjanjian dilakukan berdasarkan kesepakatan para pihak dan ketentuan yang berlaku di Yayasan.</p><p>Perjanjian ini dibuat dengan itikad baik untuk dipahami dan dilaksanakan oleh kedua belah pihak.</p>';

        DB::table('template_surat')
            ->where('slug', 'kontrak-guru-dasar')
            ->where('isi', $oldTemplate)
            ->update([
                'deskripsi' => 'Perjanjian kerja formal dengan identitas para pihak, masa kerja, tugas, hak dan kewajiban, serta ketentuan pengakhiran.',
                'isi' => $contractTemplate,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Keep contract classifications and generated document content when rolling back.
    }
};
