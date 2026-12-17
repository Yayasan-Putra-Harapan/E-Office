<?php

namespace App\Support;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class InterUnitMailDelivery
{
    public function deliver(SuratKeluar $surat): void
    {
        if (
            $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_SK
            && (int) $surat->tujuan_unit_id === (int) $surat->unit_id
        ) {
            return;
        }

        if (! $surat->tujuan_unit_id) {
            if (in_array($surat->jenis_dokumen, [
                DocumentWorkflowRules::TYPE_SK,
                DocumentWorkflowRules::TYPE_KONTRAK_GURU,
            ], true)) {
                throw ValidationException::withMessages([
                    'tujuan_unit_id' => 'SK dan Kontrak Guru wajib memiliki unit penerima.',
                ]);
            }

            return;
        }

        $recipientUnit = OrganizationalUnit::findOrFail($surat->tujuan_unit_id);
        $recipientAdmin = User::query()
            ->where('unit_id', $recipientUnit->id)
            ->where('role', User::ROLE_ADMIN)
            ->first();

        if (! $recipientAdmin) {
            throw ValidationException::withMessages([
                'tujuan_unit_id' => "Unit {$recipientUnit->name} belum memiliki Admin penerima.",
            ]);
        }

        $sourceUnit = OrganizationalUnit::findOrFail($surat->unit_id);
        $classificationCode = $surat->klasifikasi()->withoutGlobalScope('organizational_unit')->value('kode');
        $classification = KlasifikasiSurat::withoutGlobalScope('organizational_unit')
            ->where('unit_id', $recipientUnit->id)
            ->when($classificationCode, fn ($query) => $query->where('kode', $classificationCode))
            ->first()
            ?? KlasifikasiSurat::withoutGlobalScope('organizational_unit')
                ->where('unit_id', $recipientUnit->id)
                ->orderBy('kode')
                ->first();

        if (! $classification) {
            throw ValidationException::withMessages([
                'tujuan_unit_id' => "Unit {$recipientUnit->name} belum memiliki klasifikasi surat.",
            ]);
        }

        $incoming = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('surat_keluar_id', $surat->id)
            ->first();
        $lampiran = $this->copyAttachment($surat, $incoming);
        $isNewDelivery = $incoming === null;

        $attributes = [
            'tanggal_surat' => $surat->tanggal_surat,
            'tanggal_diterima' => $incoming?->tanggal_diterima ?? today(),
            'asal' => $sourceUnit->name,
            'perihal' => $surat->perihal,
            'isi' => $surat->isi,
            'klasifikasi_id' => $classification->id,
            'sifat' => $surat->sifat,
            'lampiran' => $lampiran,
            'user_id' => $incoming?->user_id ?? $recipientAdmin->id,
            'unit_id' => $recipientUnit->id,
            'surat_keluar_id' => $surat->id,
            'nomor_surat_asal' => $surat->nomor_surat,
            'penerima_karyawan_id' => $surat->penerima_karyawan_id,
            'penerima_nama' => $surat->penerima_nama,
            'penerima_nip' => $surat->penerima_nip,
            'penerima_role' => $surat->penerima_role,
            'status' => $incoming?->status ?? 'diterima',
            'archived_at' => $incoming?->archived_at,
        ];

        if ($incoming) {
            $incoming->update($attributes);
        } else {
            $attributes['nomor_agenda'] = $this->generateNomorAgenda($recipientUnit->id);
            $incoming = SuratMasuk::withoutGlobalScope('organizational_unit')->create($attributes);
        }

        if ($isNewDelivery) {
            $recipientAdmin->notify(new AppNotification(
                'Surat Antar Unit Baru',
                "Unit {$sourceUnit->name} mengirim surat \"{$surat->perihal}\" kepada unit {$recipientUnit->name}.",
                route('surat-masuk.show', $incoming),
            ));
        }
    }

    private function copyAttachment(SuratKeluar $surat, ?SuratMasuk $incoming): ?string
    {
        if (! $surat->lampiran) {
            if ($incoming?->lampiran) {
                Storage::disk('documents')->delete($incoming->lampiran);
            }

            return null;
        }

        $path = 'lampiran/surat-masuk/antar-unit/'.$surat->id.'/'.basename($surat->lampiran);

        if (! Storage::disk('documents')->copy($surat->lampiran, $path)) {
            throw new RuntimeException('Lampiran surat antar unit gagal disalin ke unit penerima.');
        }

        if ($incoming?->lampiran && $incoming->lampiran !== $path) {
            Storage::disk('documents')->delete($incoming->lampiran);
        }

        return $path;
    }

    private function generateNomorAgenda(int $unitId): string
    {
        $year = now()->year;
        $sequence = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('unit_id', $unitId)
            ->whereYear('created_at', $year)
            ->count() + 1;

        do {
            $nomor = sprintf('SM/%d/%03d', $year, $sequence++);
        } while (SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('unit_id', $unitId)
            ->where('nomor_agenda', $nomor)
            ->exists());

        return $nomor;
    }
}
