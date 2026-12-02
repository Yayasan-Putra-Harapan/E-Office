<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->foreignId('tujuan_unit_id')
                ->nullable()
                ->after('unit_id')
                ->constrained('organizational_units')
                ->restrictOnDelete();
        });

        Schema::table('surat_masuk', function (Blueprint $table) {
            $table->foreignId('surat_keluar_id')
                ->nullable()
                ->after('unit_id')
                ->unique()
                ->constrained('surat_keluar')
                ->nullOnDelete();
            $table->string('nomor_surat_asal')->nullable()->after('surat_keluar_id');
        });

        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->foreignId('tujuan_unit_id')
                ->nullable()
                ->after('unit_id')
                ->constrained('organizational_units')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('surat_masuk', function (Blueprint $table) {
            $table->dropColumn('nomor_surat_asal');
            $table->dropConstrainedForeignId('surat_keluar_id');
        });

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tujuan_unit_id');
        });

        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tujuan_unit_id');
        });
    }
};
