<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KaryawanDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_karyawan_endpoint_only_returns_active_minimal_recipient_fields(): void
    {
        config()->set('services.gevano.url', 'https://karyawan.test');
        config()->set('services.gevano.token', 'test-token');
        Http::fake([
            'https://karyawan.test/karyawan' => Http::response([
                'data' => [
                    [
                        'id' => 42,
                        'nip' => 'NIP-42',
                        'nuptk' => 'NUPTK-42',
                        'nik' => 'SENSITIVE-NIK',
                        'nama' => 'Guru Contoh',
                        'unit_id' => 2,
                        'role' => 'guru',
                        'is_aktif' => true,
                        'telepon' => 'SENSITIVE-PHONE',
                        'alamat' => 'SENSITIVE-ADDRESS',
                    ],
                    [
                        'id' => 43,
                        'nama' => 'Pegawai Nonaktif',
                        'unit_id' => 2,
                        'role' => 'guru',
                        'is_aktif' => false,
                    ],
                ],
            ]),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/karyawan');

        $response->assertOk()
            ->assertExactJson([
                'data' => [[
                    'id' => '42',
                    'nip' => 'NIP-42',
                    'nama' => 'Guru Contoh',
                    'unit_id' => '2',
                    'role' => 'guru',
                ]],
            ])
            ->assertDontSee('SENSITIVE-NIK')
            ->assertDontSee('SENSITIVE-PHONE')
            ->assertDontSee('SENSITIVE-ADDRESS');
    }
}
