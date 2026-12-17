<?php

namespace App\Support;

use App\Models\OrganizationalUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MdmAccountSynchronizer
{
    public function __construct(private readonly KaryawanDirectory $directory) {}

    /**
     * @return array{
     *     accounts: list<array{
     *         email: string,
     *         name: string,
     *         source: string,
     *         mdm_role: ?string,
     *         unit_name: ?string,
     *         unit_code: ?string,
     *         account_id: ?int,
     *         account_name: ?string,
     *         account_role: ?string,
     *         account_unit_name: ?string,
     *         unit_id: ?int,
     *         can_change_unit: bool
     *     }>,
     *     skipped_without_email: int
     * }
     */
    public function preview(): array
    {
        $recordsByEmail = [];
        $skippedWithoutEmail = 0;

        foreach ($this->directory->activeRecipients() as $record) {
            if (! $record['email']) {
                $skippedWithoutEmail++;

                continue;
            }

            $email = Str::lower($record['email']);
            if (! isset($recordsByEmail[$email]) || $record['source'] === 'guru') {
                $recordsByEmail[$email] = $record;
            }
        }

        $accounts = User::query()
            ->with('organizationalUnit:id,name')
            ->get(['id', 'email', 'name', 'role', 'jabatan', 'unit_id'])
            ->keyBy(fn (User $user): string => Str::lower($user->email));
        $unitsByAlias = [];

        foreach (OrganizationalUnit::query()->get(['id', 'name', 'slug']) as $unit) {
            $unitsByAlias[Str::lower($unit->name)] = (int) $unit->id;
            $unitsByAlias[Str::lower($unit->slug)] = (int) $unit->id;
        }

        $rows = [];
        foreach ($recordsByEmail as $email => $record) {
            $account = $accounts->get($email);
            $mdmUnitId = $this->localUnitId($record, $unitsByAlias);
            $unitId = $mdmUnitId ?? ($account ? (int) $account->unit_id : null);

            $rows[] = [
                'email' => $email,
                'name' => $record['nama'],
                'source' => $record['source'],
                'mdm_role' => $record['role'],
                'unit_name' => $record['unit_name'],
                'unit_code' => $record['unit_code'],
                'account_id' => $account ? (int) $account->id : null,
                'account_name' => $account?->name,
                'account_role' => $account?->role,
                'account_unit_name' => $account?->organizationalUnit?->name,
                'unit_id' => $unitId,
                'can_change_unit' => ! $account || $account->role === User::ROLE_STAF,
            ];
        }

        return [
            'accounts' => $rows,
            'skipped_without_email' => $skippedWithoutEmail,
        ];
    }

    /**
     * @param  list<array{email: string, unit_id: int|string, password?: ?string}>  $entries
     * @return array{created: int, updated: int}
     */
    public function synchronize(array $entries): array
    {
        $preview = $this->preview();
        $mdmAccounts = collect($preview['accounts'])->keyBy(fn (array $account): string => Str::lower($account['email']));
        $submitted = [];
        $newPasswords = [];
        $foundationId = OrganizationalUnit::foundationId();
        $allowedUnitIds = OrganizationalUnit::query()
            ->where(fn ($query) => $query
                ->where('id', $foundationId)
                ->orWhere('parent_id', $foundationId))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        foreach ($entries as $index => $entry) {
            $email = Str::lower($entry['email']);

            if (isset($submitted[$email]) || ! $mdmAccounts->has($email)) {
                throw ValidationException::withMessages([
                    'accounts' => 'Daftar akun yang dikirim tidak cocok dengan data aktif MDM. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            $submitted[$email] = true;
            $account = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            $unitId = (int) $entry['unit_id'];

            if ((! $account || $account->role === User::ROLE_STAF) && ! in_array($unitId, $allowedUnitIds, true)) {
                throw ValidationException::withMessages([
                    "accounts.{$index}.unit_id" => 'Pilih unit Yayasan atau salah satu unit sekolahnya.',
                ]);
            }

            if (! $account) {
                $password = trim((string) ($entry['password'] ?? ''));
                if ($password === '') {
                    throw ValidationException::withMessages([
                        "accounts.{$index}.password" => 'Isi password unik untuk akun baru ini.',
                    ]);
                }

                if (isset($newPasswords[$password])) {
                    throw ValidationException::withMessages([
                        "accounts.{$index}.password" => 'Password akun baru harus berbeda untuk setiap pengguna.',
                    ]);
                }

                $newPasswords[$password] = true;
            }
        }

        if (count($submitted) !== $mdmAccounts->count()) {
            throw ValidationException::withMessages([
                'accounts' => 'Semua akun aktif MDM harus disertakan. Muat ulang halaman lalu coba lagi.',
            ]);
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($entries, $mdmAccounts, &$created, &$updated): void {
            foreach ($entries as $entry) {
                $email = Str::lower($entry['email']);
                $mdmAccount = $mdmAccounts->get($email);
                $account = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->first();
                $unitId = (int) $entry['unit_id'];

                if ($account) {
                    $attributes = [
                        'name' => $mdmAccount['name'],
                        'email' => $mdmAccount['email'],
                        'jabatan' => $mdmAccount['mdm_role'] ?? $account->jabatan,
                    ];

                    if ($account->role === User::ROLE_STAF) {
                        $attributes['unit_id'] = $unitId;
                    }

                    $account->update($attributes);
                    $updated++;

                    continue;
                }

                User::create([
                    'name' => $mdmAccount['name'],
                    'email' => $mdmAccount['email'],
                    'password' => $entry['password'],
                    'role' => User::ROLE_STAF,
                    'jabatan' => $mdmAccount['mdm_role'],
                    'unit_id' => $unitId,
                ]);
                $created++;
            }
        });

        return compact('created', 'updated');
    }

    /**
     * @param  array{id: string, unit_name: ?string, unit_code: ?string}  $record
     * @param  array<string, int>  $unitsByAlias
     */
    private function localUnitId(array $record, array $unitsByAlias): ?int
    {
        foreach ([$record['unit_name'], $record['unit_code']] as $alias) {
            if ($alias !== null && isset($unitsByAlias[Str::lower($alias)])) {
                return $unitsByAlias[Str::lower($alias)];
            }
        }

        return null;
    }
}
