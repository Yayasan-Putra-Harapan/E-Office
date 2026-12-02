<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class KaryawanDirectory
{
    /**
     * @return list<array{id: string, nip: ?string, nama: string, unit_id: string, role: ?string}>
     */
    public function activeEmployees(): array
    {
        $response = Http::withOptions(['verify' => false])
            ->connectTimeout(5)
            ->timeout(10)
            ->withToken(config('services.gevano.token'))
            ->get(config('services.gevano.url').'/karyawan');

        if ($response->failed()) {
            throw new RuntimeException('Data karyawan tidak dapat diambil dari layanan kepegawaian.');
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
            ];
        }

        return $employees;
    }

    /**
     * @return array{id: string, nip: ?string, nama: string, unit_id: string, role: ?string}|null
     */
    public function findActive(string $id): ?array
    {
        foreach ($this->activeEmployees() as $employee) {
            if ($employee['id'] === $id) {
                return $employee;
            }
        }

        return null;
    }
}
