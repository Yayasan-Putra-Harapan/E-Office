<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganizationalUnit;
use App\Models\Concerns\CanBeArchived;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SuratKeluar extends Model
{
    use BelongsToOrganizationalUnit, CanBeArchived;

    protected $table = 'surat_keluar';

    protected $fillable = [
        'nomor_surat',
        'tanggal_surat',
        'tempat_surat',
        'tujuan',
        'perihal',
        'jumlah_lampiran',
        'isi',
        'template',
        'template_data',
        'klasifikasi_id',
        'sifat',
        'status',
        'jenis_dokumen',
        'penandatangan_nama',
        'penandatangan_jabatan',
        'tembusan',
        'lampiran',
        'user_id',
        'unit_id',
        'tujuan_unit_id',
        'penerima_karyawan_id',
        'penerima_nama',
        'penerima_nip',
        'penerima_role',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'template_data' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    public function klasifikasi(): BelongsTo
    {
        return $this->belongsTo(KlasifikasiSurat::class, 'klasifikasi_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tujuanUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'tujuan_unit_id');
    }

    public function suratMasukTujuan(): HasOne
    {
        return $this->hasOne(SuratMasuk::class, 'surat_keluar_id');
    }

    public function pengajuan(): HasOne
    {
        return $this->hasOne(PengajuanSurat::class, 'surat_keluar_id')
            ->withoutGlobalScope('organizational_unit');
    }

    public function workflowHistory(): MorphMany
    {
        return $this->morphMany(DocumentWorkflowHistory::class, 'document')->latest();
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = auth()->user();

        if (
            $user
            && $user->hasRole(User::ROLE_ADMIN, User::ROLE_PIMPINAN)
            && (int) $user->unit_id === OrganizationalUnit::foundationId()
        ) {
            $query = $this->newQueryWithoutScopes()
                ->where(fn (Builder $builder) => $builder
                    ->where('unit_id', $user->unit_id)
                    ->orWhereIn('jenis_dokumen', ['sk', 'kontrak_guru']));
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'dikirim' => 'Dikirim',
            'diterima' => 'Diterima',
            'diarsipkan' => 'Diarsipkan',
            default => $this->status,
        };
    }

    public function templateLabel(): string
    {
        $nama = TemplateSurat::where('slug', $this->template)->value('nama');

        if ($nama) {
            return $nama;
        }

        return match ($this->template) {
            'undangan' => 'Surat Undangan',
            'pemberitahuan' => 'Surat Pemberitahuan',
            'permohonan' => 'Surat Permohonan',
            'tugas' => 'Surat Tugas',
            'keterangan' => 'Surat Keterangan',
            default => 'Surat Umum',
        };
    }
}
