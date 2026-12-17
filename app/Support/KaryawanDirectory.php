<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class KaryawanDirectory
{
    /**
     * @return list<array{id: string, nip: ?string, nama: string, unit_id: string, role: ?string}>
     */
    public function activeEmployees(): array
    {
        return array_map(
            fn (array $record): array => [
                'id' => $record['id'],
                'nip' => $record['nip'],
                'nama' => $record['nama'],
                'unit_id' => $record['unit_id'],
                'role' => $record['role'],
            ],
            $this->fetchActiveRecords('karyawan'),
        );
    }

    /**
     * @return list<array{id: string, nip: ?string, nama: string, unit_id: string, role: ?string, email: ?string, unit_name: ?string, unit_code: ?string, source: string}>
     */
    public function activeRecipients(bool $teachersOnly = false): array
    {
        $teachers = $this->fetchActiveRecords('guru');

        return $teachersOnly
            ? $teachers
            : [...$this->fetchActiveRecords('karyawan'), ...$teachers];
    }

    /**
     * @return list<array{id: string, nip: ?string, nama: string, unit_id: string, role: ?string, email: ?string, unit_name: ?string, unit_code: ?string, source: string}>
     */
    private function fetchActiveRecords(string $directory): array
    {
        $request = Http::connectTimeout(5)->timeout(10);
        $caBundle = config('services.gevano.ca_bundle');

        if (is_string($caBundle) && $caBundle !== '') {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        try {
            $response = $request
                ->withToken(config('services.gevano.token'))
                ->get(rtrim((string) config('services.gevano.url'), '/').'/'.$directory);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Layanan data karyawan dan guru tidak dapat dijangkau.', 0, $exception);
        }

        if ($response->failed()) {
            throw new RuntimeException('Data dari layanan karyawan dan guru tidak dapat diambil.');
        }

        $payload = $response->json();
        $records = is_array($payload) ? ($payload['data'] ?? $payload) : null;

        if (is_array($records) && isset($records['data']) && is_array($records['data'])) {
            $records = $records['data'];
        }

        if (! is_array($records) || ! array_is_list($records)) {
            throw new RuntimeException('Format data karyawan dari layanan kepegawaian tidak sesuai.');
        }

        $employees = [];

        foreach ($records as $record) {
            if (! is_array($record) || ! ($record['id'] ?? null) || ! is_string($record['nama'] ?? null)) {
                continue;
            }

            if (array_key_exists('is_aktif', $record) && ! filter_var($record['is_aktif'], FILTER_VALIDATE_BOOL)) {
                continue;
            }

            if (! isset($record['unit_id'])) {
                continue;
            }

            $employees[] = [
                'id' => (string) $record['id'],
                'nip' => isset($record['nip']) ? (string) $record['nip'] : null,
                'nama' => $record['nama'],
                'unit_id' => (string) $record['unit_id'],
                'role' => isset($record['role']) ? (string) $record['role'] : null,
                'email' => filter_var(trim((string) ($record['email'] ?? '')), FILTER_VALIDATE_EMAIL)
                    ? mb_strtolower(trim((string) $record['email']))
                    : null,
                'unit_name' => $this->unitValue($record['unit'] ?? null, ['nama_unit', 'name', 'nama', 'jenjang']),
                'unit_code' => $this->unitValue($record['unit'] ?? null, ['kode_unit', 'slug']),
                'source' => $directory,
            ];
        }

        return $employees;
    }

    /**
     * @param  list<string>  $keys
     */
    private function unitValue(mixed $unit, array $keys): ?string
    {
        if (is_string($unit)) {
            return trim($unit) !== '' ? trim($unit) : null;
        }

        if (! is_array($unit)) {
            return null;
        }

        foreach ($keys as $key) {
            if (is_string($unit[$key] ?? null) && trim($unit[$key]) !== '') {
                return trim($unit[$key]);
            }
        }

        return null;
    }
}
