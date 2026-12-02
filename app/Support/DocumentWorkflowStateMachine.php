<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class DocumentWorkflowStateMachine
{
    public const DRAFT = 'draft';

    public const MENUNGGU_ADMIN = 'diajukan';

    public const SEDANG_DIBUAT = 'diproses';

    public const MENUNGGU_WAKA = 'menunggu_waka';

    public const MENUNGGU_PERSETUJUAN = 'menunggu_pemeriksaan';

    public const PERLU_REVISI = 'revisi';

    public const DISETUJUI = 'disetujui';

    public const DITOLAK = 'ditolak';

    public const SELESAI = 'selesai';

    /**
     * @var array<string, array<string, array{state: string, output: string}>>
     */
    private const TRANSITIONS = [
        self::DRAFT => [
            'ajukan' => ['state' => self::MENUNGGU_ADMIN, 'output' => 'Pengajuan dikirim ke Admin.'],
        ],
        self::MENUNGGU_ADMIN => [
            'proses' => ['state' => self::SEDANG_DIBUAT, 'output' => 'Admin mulai memproses dokumen.'],
        ],
        self::SEDANG_DIBUAT => [
            'selesai_buat' => ['state' => self::MENUNGGU_PERSETUJUAN, 'output' => 'Dokumen menunggu persetujuan Pimpinan.'],
            'selesai_buat_waka' => ['state' => self::MENUNGGU_WAKA, 'output' => 'Dokumen menunggu pemeriksaan Waka.'],
        ],
        self::MENUNGGU_WAKA => [
            'setujui' => ['state' => self::MENUNGGU_PERSETUJUAN, 'output' => 'Pemeriksaan Waka selesai; dokumen diteruskan ke Pimpinan.'],
            'revisi' => ['state' => self::PERLU_REVISI, 'output' => 'Dokumen dikembalikan untuk revisi.'],
            'tolak' => ['state' => self::DITOLAK, 'output' => 'Pengajuan ditolak oleh pemeriksa.'],
        ],
        self::MENUNGGU_PERSETUJUAN => [
            'setujui' => ['state' => self::DISETUJUI, 'output' => 'Dokumen disetujui Pimpinan.'],
            'revisi' => ['state' => self::PERLU_REVISI, 'output' => 'Dokumen dikembalikan untuk revisi.'],
            'tolak' => ['state' => self::DITOLAK, 'output' => 'Pengajuan ditolak oleh Pimpinan.'],
        ],
        self::PERLU_REVISI => [
            'ajukan' => ['state' => self::MENUNGGU_ADMIN, 'output' => 'Revisi diajukan kembali kepada Admin.'],
        ],
        self::DISETUJUI => [
            'kirim' => ['state' => self::SELESAI, 'output' => 'Dokumen diterbitkan dan proses selesai.'],
        ],
    ];

    /**
     * @return array{state: string, output: string}
     */
    public function transition(string $state, string $event): array
    {
        $transition = self::TRANSITIONS[$state][$event] ?? null;

        if ($transition === null) {
            throw ValidationException::withMessages([
                'event' => "Event {$event} tidak diizinkan saat dokumen berstatus {$state}.",
            ]);
        }

        return $transition;
    }

    /**
     * @return array{state: string, output: string}
     */
    public function transitionIncoming(string $state, string $event): array
    {
        $transitions = [
            'diterima' => [
                'proses' => ['state' => 'diproses', 'output' => 'Surat masuk mulai ditindaklanjuti.'],
                'teruskan' => ['state' => 'selesai', 'output' => 'Admin unit meneruskan dokumen kepada penerima.'],
            ],
            'diproses' => [
                'selesai_buat' => ['state' => 'selesai', 'output' => 'Tindak lanjut surat masuk selesai.'],
                'teruskan' => ['state' => 'selesai', 'output' => 'Admin unit meneruskan dokumen kepada penerima.'],
            ],
        ];
        $transition = $transitions[$state][$event] ?? null;

        if ($transition === null) {
            throw ValidationException::withMessages([
                'event' => "Event {$event} tidak diizinkan saat surat masuk berstatus {$state}.",
            ]);
        }

        return $transition;
    }
}
