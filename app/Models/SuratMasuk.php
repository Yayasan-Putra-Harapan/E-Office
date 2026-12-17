<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganizationalUnit;
use App\Models\Concerns\CanBeArchived;
use App\Support\DocumentWorkflowRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SuratMasuk extends Model
{
    use BelongsToOrganizationalUnit, CanBeArchived;

    protected $table = 'surat_masuk';

    protected $fillable = [
        'nomor_agenda',
        'tanggal_surat',
        'tanggal_diterima',
        'asal',
        'perihal',
        'isi',
        'klasifikasi_id',
        'sifat',
        'status',
        'lampiran',
        'user_id',
        'unit_id',
        'archived_at',
        'surat_keluar_id',
        'nomor_surat_asal',
        'penerima_karyawan_id',
        'penerima_nama',
        'penerima_nip',
        'penerima_role',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_surat' => 'date',
            'tanggal_diterima' => 'date',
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

    public function suratKeluar(): BelongsTo
    {
        return $this->belongsTo(SuratKeluar::class, 'surat_keluar_id')
            ->withoutGlobalScope('organizational_unit');
    }

    public function disposisi(): HasMany
    {
        return $this->hasMany(Disposisi::class);
    }

    public function workflowHistory(): MorphMany
    {
        return $this->morphMany(DocumentWorkflowHistory::class, 'document')->latest();
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = auth()->user();

        if ($user) {
            $query = app(DocumentWorkflowRules::class)->visibleIncomingLetters($user);
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'diterima' => 'Diterima',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            'diarsipkan' => 'Diarsipkan',
            default => $this->status,
        };
    }
}
