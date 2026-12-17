<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->foreignId('penerima_user_id')
                ->nullable()
                ->after('penerima_karyawan_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('signed_by')
                ->nullable()
                ->after('penerima_role')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('signed_at')->nullable()->after('signed_by');
        });

        Schema::table('disposisi', function (Blueprint $table) {
            $table->text('catatan_tindak_lanjut')->nullable()->after('catatan');
        });
    }

    public function down(): void
    {
        Schema::table('disposisi', function (Blueprint $table) {
            $table->dropColumn('catatan_tindak_lanjut');
        });

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_by');
            $table->dropConstrainedForeignId('penerima_user_id');
            $table->dropColumn('signed_at');
        });
    }
};
