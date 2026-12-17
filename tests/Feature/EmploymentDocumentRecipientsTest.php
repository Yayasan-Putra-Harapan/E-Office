<?php

namespace Tests\Feature;

use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Support\EmploymentDocumentRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmploymentDocumentRecipientsTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipients_come_from_both_mdm_lists_and_require_a_matching_local_email(): void
    {
        config()->set('services.gevano.url', 'https://mdm.test/api/v1');
        config()->set('services.gevano.token', 'test-token');
        config()->set('services.gevano.ca_bundle', null);

        $paud = OrganizationalUnit::query()->where('slug', 'paud')->firstOrFail();
        $teacher = User::factory()->create([
            'email' => 'teacher@example.test',
            'role' => User::ROLE_STAF,
            'unit_id' => $paud->id,
        ]);
        $employee = User::factory()->create([
            'email' => 'employee@example.test',
            'role' => User::ROLE_STAF,
            'unit_id' => $paud->id,
        ]);
        User::factory()->create([
            'email' => 'not-in-mdm@example.test',
            'role' => User::ROLE_STAF,
            'unit_id' => $paud->id,
        ]);

        Http::fake([
            'https://mdm.test/api/v1/karyawan' => Http::response([
                'data' => [[
                    'id' => 101,
                    'nip' => 'EMP-101',
                    'nama' => 'Nama API Pegawai',
                    'email' => 'employee@example.test',
                    'unit_id' => 'external-unit',
                    'role' => 'Staf',
                    'is_aktif' => true,
                    'nik' => 'PRIVATE-NIK',
                ]],
            ]),
            'https://mdm.test/api/v1/guru' => Http::response([
                'data' => [[
                    'id' => 202,
                    'nip' => 'GURU-202',
                    'nama' => 'Nama API Guru',
                    'email' => 'teacher@example.test',
                    'unit_id' => 'external-unit',
                    'role' => 'Guru',
                    'is_aktif' => true,
                    'alamat' => 'PRIVATE-ADDRESS',
                ]],
            ]),
        ]);

        $recipients = app(EmploymentDocumentRecipients::class);
        $options = $recipients->options();
        $teacherOptions = $recipients->options(teachersOnly: true);

        $this->assertEqualsCanonicalizing(
            [$teacher->id, $employee->id],
            array_column($options, 'id'),
        );
        $this->assertSame('Nama API Pegawai', collect($options)->firstWhere('id', $employee->id)['name']);
        $this->assertSame('Nama API Guru', collect($teacherOptions)->firstWhere('id', $teacher->id)['name']);
        $this->assertCount(1, $teacherOptions);

        $teacherRecord = $recipients->findForAccount($teacher, teachersOnly: true);
        $this->assertSame('202', $teacherRecord['external_id']);
        $this->assertSame('GURU-202', $teacherRecord['nip']);
        $this->assertArrayNotHasKey('email', $teacherOptions[0]);
        $this->assertArrayNotHasKey('nik', $options[0]);
        $this->assertArrayNotHasKey('alamat', $teacherOptions[0]);
    }
}
