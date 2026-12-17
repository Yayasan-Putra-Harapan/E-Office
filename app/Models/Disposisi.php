<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganizationalUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disposisi extends Model
{
    use BelongsToOrganizationalUnit;

    protected $table = 'disposisi';

    protected $fillable = [
        'surat_masuk_id',
        'dari_user_id',
        'kepada_user_id',
        'catatan',
        'catatan_tindak_lanjut',
        'sifat',
        'batas_waktu',
        'status',
        'unit_id',
    ];

    protected function casts(): array
    {
        return [
            'batas_waktu' => 'date',
        ];
    }

    public function suratMasuk(): BelongsTo
    {
        return $this->belongsTo(SuratMasuk::class)->withoutGlobalScope('organizational_unit');
    }

    public function dariUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dari_user_id');
    }

    public function kepadaUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kepada_user_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            default => $this->status,
        };
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = auth()->user();

        if ($user) {
            $query = $this->newQueryWithoutScopes()
                ->where(fn ($builder) => $builder
                    ->where('kepada_user_id', $user->id)
                    ->orWhere('dari_user_id', $user->id));
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }
}
