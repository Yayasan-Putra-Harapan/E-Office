<?php

namespace App\Http\Controllers;

use App\Models\PengajuanSurat;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Support\DocumentWorkflowRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentAttachmentController extends Controller
{
    public function show(Request $request, string $jenis, int $id): StreamedResponse
    {
        $user = $request->user();
        $rules = app(DocumentWorkflowRules::class);
        $document = match ($jenis) {
            'surat_masuk' => $rules->visibleIncomingLetters($user)->findOrFail($id),
            'surat_keluar' => $rules->visibleOutgoingLetters($user)->findOrFail($id),
            'pengajuan' => $rules->visibleRequests($user)->findOrFail($id),
            default => abort(404),
        };

        if ($document instanceof PengajuanSurat) {
            abort_unless($rules->canView($user, $document), 404);
        }

        abort_if(! $document->lampiran, 404, 'Dokumen ini tidak memiliki lampiran.');

        $disk = Storage::disk('documents');
        abort_unless($disk->exists($document->lampiran), 404, 'Berkas lampiran tidak ditemukan.');

        return $disk->download($document->lampiran, basename($document->lampiran));
    }
}
