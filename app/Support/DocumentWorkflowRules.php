<?php

namespace App\Support;

use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class DocumentWorkflowRules
{
    public const TYPE_SURAT = 'surat';

    public const TYPE_SK = 'sk';

    public const TYPE_KONTRAK_GURU = 'kontrak_guru';

    public function isEmploymentDocument(PengajuanSurat $pengajuan): bool
    {
        return in_array($pengajuan->jenis_dokumen, [
            self::TYPE_SK,
            self::TYPE_KONTRAK_GURU,
        ], true);
    }

    public function adminUnitId(PengajuanSurat $pengajuan): int
    {
        return $this->isEmploymentDocument($pengajuan)
            ? OrganizationalUnit::foundationId()
            : (int) $pengajuan->unit_id;
    }

    public function canView(User $user, PengajuanSurat $pengajuan): bool
    {
        if ($this->isEmploymentDocument($pengajuan)) {
            $surat = $pengajuan->suratKeluar;

            return $this->isFoundationDocumentManager($user)
                || (
                    $user->isStaf()
                    && (int) $surat?->penerima_user_id === $user->id
                    && $surat?->signed_at !== null
                && $surat?->archived_at !== null
                );
        }

        if ($pengajuan->pengaju_id === $user->id || $this->canManage($user, $pengajuan) || $this->canReview($user, $pengajuan)) {
            return true;
        }

        return $user->isPimpinan()
            && (int) $user->unit_id === $this->adminUnitId($pengajuan);
    }

    public function canManage(User $user, PengajuanSurat $pengajuan): bool
    {
        return $user->isAdmin() && (int) $user->unit_id === $this->adminUnitId($pengajuan);
    }

    public function reviewerRole(PengajuanSurat $pengajuan): string
    {
        if ($pengajuan->jenis_dokumen === self::TYPE_SK) {
            return User::ROLE_PIMPINAN;
        }

        if ($this->isEmploymentDocument($pengajuan)) {
            return User::ROLE_PIMPINAN;
        }

        if ($pengajuan->status === DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN) {
            return User::ROLE_PIMPINAN;
        }

        $classification = Str::lower((string) $pengajuan->klasifikasi?->nama);

        if (Str::contains($classification, 'kesiswaan')) {
            return User::ROLE_WAKA_KESISWAAN;
        }

        if (Str::contains($classification, 'kurikulum')) {
            return User::ROLE_WAKA_KURIKULUM;
        }

        return User::ROLE_PIMPINAN;
    }

    public function canReview(User $user, PengajuanSurat $pengajuan): bool
    {
        if ((int) $user->unit_id !== $this->adminUnitId($pengajuan)) {
            return false;
        }

        if ($pengajuan->status === DocumentWorkflowStateMachine::MENUNGGU_WAKA) {
            return $user->role === $this->reviewerRole($pengajuan)
                && in_array($user->role, [User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM], true);
        }

        return $pengajuan->status === DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN
            && $user->role === User::ROLE_PIMPINAN;
    }

    public function visibleRequests(User $user): Builder
    {
        $query = PengajuanSurat::query()->withoutGlobalScope('organizational_unit');
        $foundationManager = $this->isFoundationDocumentManager($user);

        return $query->where(function (Builder $builder) use ($user, $foundationManager): void {
            $builder->where(function (Builder $unitQuery) use ($user, $foundationManager): void {
                $unitQuery->where('unit_id', $user->unit_id);
            });

            if ($foundationManager) {
                $builder->orWhere(function (Builder $employmentQuery): void {
                    $employmentQuery
                        ->where('unit_id', OrganizationalUnit::foundationId())
                        ->whereIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
                });
            }
        });
    }

    public function visibleOutgoingLetters(User $user): Builder
    {
        $query = SuratKeluar::query()->withoutGlobalScope('organizational_unit');

        if ($this->isFoundationDocumentManager($user)) {
            return $query->where('unit_id', $user->unit_id);
        }

        return $query->where(function (Builder $builder) use ($user): void {
            if ($user->isStaf()) {
                $builder->where(function (Builder $staffQuery) use ($user): void {
                    $staffQuery
                        ->where(function (Builder $recipientQuery) use ($user): void {
                            $recipientQuery
                                ->where('penerima_user_id', $user->id)
                                ->whereNotNull('signed_at')
                                ->whereNotNull('archived_at')
                                ->whereIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
                        })
                        ->orWhereHas('pengajuan', fn (Builder $requestQuery) => $requestQuery
                            ->where('pengaju_id', $user->id)
                            ->where('status', DocumentWorkflowStateMachine::SELESAI));
                });
            } else {
                $builder
                    ->where('unit_id', $user->unit_id)
                    ->whereNotIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
            }
        });
    }

    public function canViewOutgoing(User $user, SuratKeluar $surat): bool
    {
        if (in_array($surat->jenis_dokumen, [self::TYPE_SK, self::TYPE_KONTRAK_GURU], true)) {
            return $this->isFoundationDocumentManager($user)
                || (
                    $user->isStaf()
                    && (int) $surat->penerima_user_id === $user->id
                    && $surat->signed_at !== null
                    && $surat->archived_at !== null
                );
        }

        if ($user->isStaf()) {
            $pengajuan = $surat->pengajuan;

            return $pengajuan?->pengaju_id === $user->id
                && $pengajuan?->status === DocumentWorkflowStateMachine::SELESAI;
        }

        return (int) $user->unit_id === (int) $surat->unit_id;
    }

    public function canManageOutgoing(User $user, SuratKeluar $surat): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        if (
            $surat->jenis_dokumen === self::TYPE_KONTRAK_GURU
            || $surat->jenis_dokumen === self::TYPE_SK
        ) {
            return (int) $user->unit_id === OrganizationalUnit::foundationId()
                && $user->isAdmin()
                && $surat->signed_at === null;
        }

        return $user->isAdmin()
            && (int) $user->unit_id === (int) $surat->unit_id
            && $surat->signed_at === null;
    }

    public function visibleIncomingLetters(User $user): Builder
    {
        $query = SuratMasuk::query()->withoutGlobalScope('organizational_unit');

        if ($this->isFoundationLeader($user)) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($user): void {
            if ($user->hasRole(User::ROLE_ADMIN, User::ROLE_PIMPINAN, User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)) {
                $builder->where('unit_id', $user->unit_id);
            }

            $method = $user->hasRole(User::ROLE_ADMIN, User::ROLE_PIMPINAN, User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)
                ? 'orWhereHas'
                : 'whereHas';

            $builder->{$method}('disposisi', fn (Builder $disposisi) => $disposisi
                ->where('kepada_user_id', $user->id));
        });
    }

    public function canViewIncoming(User $user, SuratMasuk $surat): bool
    {
        if ($this->isFoundationLeader($user)) {
            return true;
        }

        if (
            $user->hasRole(User::ROLE_ADMIN, User::ROLE_PIMPINAN, User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)
            && (int) $user->unit_id === (int) $surat->unit_id
        ) {
            return true;
        }

        return $surat->disposisi()
            ->where('kepada_user_id', $user->id)
            ->exists();
    }

    public function adminRecipients(PengajuanSurat $pengajuan): Builder
    {
        return User::query()
            ->where('unit_id', $this->adminUnitId($pengajuan))
            ->where('role', User::ROLE_ADMIN);
    }

    public function reviewerRecipients(PengajuanSurat $pengajuan): Builder
    {
        return User::query()
            ->where('unit_id', $this->adminUnitId($pengajuan))
            ->where('role', $this->reviewerRole($pengajuan));
    }

    public function isFoundationDocumentManager(User $user): bool
    {
        return (int) $user->unit_id === OrganizationalUnit::foundationId()
            && $user->hasRole(User::ROLE_ADMIN, User::ROLE_PIMPINAN);
    }

    public function isFoundationLeader(User $user): bool
    {
        return $user->isPimpinan()
            && (int) $user->unit_id === OrganizationalUnit::foundationId();
    }
}
