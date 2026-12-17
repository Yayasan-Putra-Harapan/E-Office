<?php

namespace App\Support;

use App\Models\OrganizationalUnit;
use App\Models\SuratKeluar;
use Illuminate\Database\Eloquent\Builder;

class OutgoingLetterNumber
{
    public function generate(int $unitId, string $jenisDokumen): string
    {
        $unit = OrganizationalUnit::findOrFail($unitId);
        $year = now()->year;
        $prefix = $unit->slug === 'yayasan'
            ? match ($jenisDokumen) {
                DocumentWorkflowRules::TYPE_SK => 'YYS/SK',
                DocumentWorkflowRules::TYPE_KONTRAK_GURU => 'YYS/KG',
                default => 'YYS',
            }
            : mb_strtoupper($unit->slug);

        $letters = SuratKeluar::withoutGlobalScope('organizational_unit')
            ->where('unit_id', $unitId)
            ->where('jenis_dokumen', $jenisDokumen)
            ->whereYear('created_at', $year);
        $sequence = (clone $letters)->count() + 1;

        do {
            $number = sprintf('%s/%03d/%d', $prefix, $sequence++, $year);
        } while (SuratKeluar::withoutGlobalScope('organizational_unit')
            ->where('nomor_surat', $number)
            ->exists());

        return $number;
    }
}
