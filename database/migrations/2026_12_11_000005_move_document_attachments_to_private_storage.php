<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $public = Storage::disk('public');
        $documents = Storage::disk('documents');
        $paths = collect();

        foreach (['surat_masuk', 'surat_keluar', 'pengajuan_surat'] as $table) {
            $paths = $paths->merge(DB::table($table)->whereNotNull('lampiran')->pluck('lampiran'));
        }

        $paths = $paths->merge($public->allFiles('lampiran'));

        foreach ($paths->unique() as $path) {
            if (! is_string($path) || ! str_starts_with($path, 'lampiran/')) {
                continue;
            }

            $existsPublicly = $public->exists($path);
            $existsPrivately = $documents->exists($path);

            if (! $existsPublicly && ! $existsPrivately) {
                throw new RuntimeException("Lampiran {$path} tidak ditemukan pada penyimpanan publik maupun privat.");
            }

            if ($existsPublicly && ! $existsPrivately) {
                $stream = $public->readStream($path);

                if ($stream === false) {
                    throw new RuntimeException("Lampiran {$path} tidak dapat dibaca untuk dipindahkan.");
                }

                try {
                    if (! $documents->put($path, $stream)) {
                        throw new RuntimeException("Lampiran {$path} gagal dipindahkan ke penyimpanan privat.");
                    }
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }

            if ($existsPublicly && ! $public->delete($path)) {
                throw new RuntimeException("Lampiran {$path} gagal dihapus dari penyimpanan publik.");
            }
        }
    }

    public function down(): void
    {
        // Keep document files private when rolling back application code.
    }
};
