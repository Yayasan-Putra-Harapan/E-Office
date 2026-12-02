<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('template_surat', function (Blueprint $table) {
            $table->string('jenis_dokumen', 30)->default('surat')->after('slug');
        });

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->string('penerima_karyawan_id', 50)->nullable()->after('tujuan_unit_id');
            $table->string('penerima_nama', 100)->nullable()->after('penerima_karyawan_id');
            $table->string('penerima_nip', 30)->nullable()->after('penerima_nama');
            $table->string('penerima_role', 40)->nullable()->after('penerima_nip');
        });

        Schema::table('surat_masuk', function (Blueprint $table) {
            $table->string('penerima_karyawan_id', 50)->nullable()->after('nomor_surat_asal');
            $table->string('penerima_nama', 100)->nullable()->after('penerima_karyawan_id');
            $table->string('penerima_nip', 30)->nullable()->after('penerima_nama');
            $table->string('penerima_role', 40)->nullable()->after('penerima_nip');
        });

        $now = now();

        DB::table('template_surat')->insert([
            [
                'nama' => 'Surat Keputusan (SK)',
                'slug' => 'sk-dasar',
                'jenis_dokumen' => 'sk',
                'deskripsi' => 'Template awal SK; sesuaikan konsiderans dan ketetapan dengan kebutuhan yayasan.',
                'isi' => '<p><strong>SURAT KEPUTUSAN</strong></p><p>Nomor: {nomor_surat}</p><p>Menimbang dan memperhatikan kebutuhan organisasi, dengan ini Yayasan menetapkan:</p><p><strong>MEMUTUSKAN</strong></p><p>Menetapkan:</p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit: {unit_tujuan}</li><li>Berlaku mulai: {tanggal_mulai}</li></ol><p>Keputusan ini berlaku sejak tanggal ditetapkan dan akan diperbaiki apabila terdapat kekeliruan.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nama' => 'Kontrak Guru',
                'slug' => 'kontrak-guru-dasar',
                'jenis_dokumen' => 'kontrak_guru',
                'deskripsi' => 'Template awal kontrak guru; lengkapi dan sesuaikan ketentuan sebelum digunakan.',
                'isi' => '<p><strong>PERJANJIAN KERJA GURU</strong></p><p>Pihak yang ditugaskan:</p><ol><li>Nama: {penerima}</li><li>NIP: {nip}</li><li>Jabatan: {jabatan}</li><li>Unit: {unit_tujuan}</li></ol><p>Masa kerja: {tanggal_mulai} sampai dengan {tanggal_berakhir}.</p><p>Ketentuan hak, kewajiban, dan hal lain yang disepakati:</p><p>{ketentuan}</p><p>Perjanjian ini dibuat untuk dipatuhi oleh para pihak.</p>',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::table('surat_masuk', function (Blueprint $table) {
            $table->dropColumn([
                'penerima_karyawan_id',
                'penerima_nama',
                'penerima_nip',
                'penerima_role',
            ]);
        });

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->dropColumn([
                'penerima_karyawan_id',
                'penerima_nama',
                'penerima_nip',
                'penerima_role',
            ]);
        });

        DB::table('template_surat')->whereIn('slug', ['sk-dasar', 'kontrak-guru-dasar'])->delete();

        Schema::table('template_surat', function (Blueprint $table) {
            $table->dropColumn('jenis_dokumen');
        });
    }
};
