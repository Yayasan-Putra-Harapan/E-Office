<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->string('jenis_dokumen', 30)->default('surat')->after('status');
        });

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->string('jenis_dokumen', 30)->default('surat')->after('status');
        });

        Schema::create('document_workflow_histories', function (Blueprint $table) {
            $table->id();
            $table->morphs('document');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40);
            $table->string('from_state', 40)->nullable();
            $table->string('to_state', 40);
            $table->text('output');
            $table->timestamps();

            $table->index(['document_type', 'document_id', 'created_at'], 'document_workflow_history_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_workflow_histories');

        Schema::table('surat_keluar', function (Blueprint $table) {
            $table->dropColumn('jenis_dokumen');
        });

        Schema::table('pengajuan_surat', function (Blueprint $table) {
            $table->dropColumn('jenis_dokumen');
        });
    }
};
