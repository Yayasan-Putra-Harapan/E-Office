<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmploymentDocumentRecipients
{
    public function __construct(private readonly KaryawanDirectory $directory) {}

    /**
     * @return list<array{id: int, name: string, unit_id: int, unit_name: ?string, jabatan: ?string}>
     */
    public function options(bool $teachersOnly = false): array
    {
        return array_map(
            fn (array $recipient): array => [
                'id' => $recipient['account_id'],
                'name' => $recipient['name'],
                'unit_id' => $recipient['unit_id'],
                'unit_name' => $recipient['unit_name'],
                'jabatan' => $recipient['jabatan'],
            ],
            $this->matchedRecipients($teachersOnly),
        );
    }

    /**
     * @return array{account_id: int, name: string, unit_id: int, unit_name: ?string, jabatan: ?string, external_id: string, nip: ?string, source: string}|null
     */
    public function findForAccount(User $user, bool $teachersOnly = false): ?array
    {
        foreach ($this->matchedRecipients($teachersOnly) as $recipient) {
            if ($recipient['account_id'] === $user->id) {
                return $recipient;
            }
        }

        return null;
    }

    /**
     * @return list<array{account_id: int, name: string, unit_id: int, unit_name: ?string, jabatan: ?string, external_id: string, nip: ?string, source: string}>
     */
    private function matchedRecipients(bool $teachersOnly): array
    {
        $records = $this->directory->activeRecipients($teachersOnly);
        $emails = collect($records)
            ->pluck('email')
            ->filter()
            ->map(fn (string $email): string => Str::lower($email))
            ->unique()
            ->values()
            ->all();

        if ($emails === []) {
            return [];
        }

        $accounts = User::query()
            ->where('role', User::ROLE_STAF)
            ->whereIn(DB::raw('LOWER(email)'), $emails)
            ->with('organizationalUnit:id,name')
            ->get(['id', 'email', 'name', 'unit_id', 'jabatan'])
            ->keyBy(fn (User $user): string => Str::lower($user->email));

        $recipients = [];
        $seenEmails = [];

        foreach ($records as $record) {
            $email = $record['email'] ? Str::lower($record['email']) : null;

            if ($email === null || isset($seenEmails[$email]) || ! $accounts->has($email)) {
                continue;
            }

            $seenEmails[$email] = true;
            $account = $accounts->get($email);
            $recipients[] = [
                'account_id' => (int) $account->id,
                'name' => $record['nama'],
                'unit_id' => (int) $account->unit_id,
                'unit_name' => $account->organizationalUnit?->name,
                'jabatan' => $record['role'] ?? $account->jabatan,
                'external_id' => $record['id'],
                'nip' => $record['nip'],
                'source' => $record['source'],
            ];
        }

        return $recipients;
    }
}
