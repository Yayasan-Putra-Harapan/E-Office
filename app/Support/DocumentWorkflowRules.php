<?php

namespace App\Support;

use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\SuratKeluar;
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
        return in_array($pengajuan->jenis_dokumen, [self::TYPE_SK, self::TYPE_KONTRAK_GURU], true);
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
            return $this->isFoundationDocumentManager($user);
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

                if (! $foundationManager) {
                    $unitQuery->whereNotIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
                }
            });

            if ($foundationManager) {
                $builder->orWhereIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
            }
        });
    }

    public function visibleOutgoingLetters(User $user): Builder
    {
        $query = SuratKeluar::query()->withoutGlobalScope('organizational_unit');

        return $query
            ->where('unit_id', $user->unit_id)
            ->whereNotIn('jenis_dokumen', [self::TYPE_SK, self::TYPE_KONTRAK_GURU]);
    }

    public function canViewOutgoing(User $user, SuratKeluar $surat): bool
    {
        if (in_array($surat->jenis_dokumen, [self::TYPE_SK, self::TYPE_KONTRAK_GURU], true)) {
            return $this->isFoundationDocumentManager($user);
        }

        return (int) $user->unit_id === (int) $surat->unit_id;
    }

    public function canManageOutgoing(User $user, SuratKeluar $surat): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        if (in_array($surat->jenis_dokumen, [self::TYPE_SK, self::TYPE_KONTRAK_GURU], true)) {
            return (int) $user->unit_id === OrganizationalUnit::foundationId();
        }

        return (int) $user->unit_id === (int) $surat->unit_id;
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
}
