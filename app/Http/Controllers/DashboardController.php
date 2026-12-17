<?php

namespace App\Http\Controllers;

use App\Models\Disposisi;
use App\Models\PengajuanSurat;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Support\DocumentWorkflowRules;
use App\Support\DocumentWorkflowStateMachine;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $now = now();
        $rules = app(DocumentWorkflowRules::class);
        $visibleIncoming = $rules->visibleIncomingLetters($user);
        $visibleOutgoing = $rules->visibleOutgoingLetters($user);
        $visibleRequests = $rules->visibleRequests($user);

        $bulanLabels = [];
        $masukPerBulan = [];
        $keluarPerBulan = [];

        for ($i = 5; $i >= 0; $i--) {
            $date = $now->copy()->subMonths($i);

            $bulanLabels[] = $date->translatedFormat('M');
            $masukPerBulan[] = (clone $visibleIncoming)
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
            $keluarPerBulan[] = (clone $visibleOutgoing)
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
        }

        $disposisiSaya = Disposisi::with(['suratMasuk', 'dariUser'])
            ->where('kepada_user_id', $user->id)
            ->whereIn('status', ['pending', 'diproses'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(fn (Disposisi $d) => [
                'id' => $d->id,
                'perihal' => $d->suratMasuk->perihal,
                'nomor_agenda' => $d->suratMasuk->nomor_agenda,
                'dari' => $d->dariUser->name,
                'catatan' => $d->catatan,
                'sifat' => $d->sifat,
                'status' => $d->status,
                'status_label' => $d->statusLabel(),
                'batas_waktu' => $d->batas_waktu?->format('d M Y'),
                'terlambat' => $d->batas_waktu && $d->batas_waktu->isPast() && $d->status !== 'selesai',
            ]);

        $recentSuratMasuk = (clone $visibleIncoming)->with(['klasifikasi', 'user'])
            ->whereNull('archived_at')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (SuratMasuk $s) => $this->mapSuratMasuk($s));

        $recentSuratKeluar = (clone $visibleOutgoing)->with(['klasifikasi', 'user'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (SuratKeluar $s) => $this->mapSuratKeluar($s));

        $recentPengajuan = (clone $visibleRequests)->with(['klasifikasi', 'pengaju'])
            ->where('jenis_dokumen', DocumentWorkflowRules::TYPE_SURAT)
            ->when($user->isPimpinan(), fn ($q) => $q->where(fn ($w) => $w
                ->where('pengaju_id', $user->id)
                ->orWhere('status', DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN)))
            ->when($user->hasRole(User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM), function ($q) use ($user) {
                $classification = $user->role === User::ROLE_WAKA_KESISWAAN ? 'kesiswaan' : 'kurikulum';

                $q->where(fn ($visible) => $visible
                    ->where('pengaju_id', $user->id)
                    ->orWhere(fn ($pending) => $pending
                        ->where('status', DocumentWorkflowStateMachine::MENUNGGU_WAKA)
                        ->whereHas('klasifikasi', fn ($classificationQuery) => $classificationQuery
                            ->where('nama', 'like', '%'.$classification.'%'))));
            })
            ->when($user->isStaf(), fn ($q) => $q->where('pengaju_id', $user->id))
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (PengajuanSurat $p) => [
                'id' => $p->id,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'perihal' => $p->perihal,
                'tujuan' => $p->tujuan,
                'pengaju' => $p->pengaju?->name,
                'status' => $p->status,
                'status_label' => $p->statusLabel(),
            ]);

        return Inertia::render('dashboard', [
            'stats' => [
                'surat_masuk' => (clone $visibleIncoming)->count(),
                'surat_keluar' => (clone $visibleOutgoing)->count(),
                'masuk_bulan_ini' => (clone $visibleIncoming)
                    ->whereYear('created_at', $now->year)
                    ->whereMonth('created_at', $now->month)
                    ->count(),
                'keluar_bulan_ini' => (clone $visibleOutgoing)
                    ->whereYear('created_at', $now->year)
                    ->whereMonth('created_at', $now->month)
                    ->count(),
                'disposisi_pending' => Disposisi::where('kepada_user_id', $user->id)
                    ->whereIn('status', ['pending', 'diproses'])
                    ->count(),
                'disposisi_selesai' => Disposisi::where('kepada_user_id', $user->id)
                    ->where('status', 'selesai')
                    ->count(),
                'surat_diproses' => (clone $visibleIncoming)->where('status', 'diproses')->count(),
                'surat_arsip' => (clone $visibleIncoming)->whereNotNull('archived_at')->count()
                    + (clone $visibleOutgoing)->whereNotNull('archived_at')->count()
                    + (clone $visibleRequests)->whereNotNull('archived_at')
                        ->where('jenis_dokumen', DocumentWorkflowRules::TYPE_SURAT)
                        ->count(),
                'pengajuan_saya' => PengajuanSurat::where('pengaju_id', $user->id)
                    ->whereNotIn('status', [PengajuanSurat::STATUS_SELESAI, PengajuanSurat::STATUS_DITOLAK])
                    ->count(),
                'pengajuan_perlu_tindakan' => match ($user->role) {
                    User::ROLE_ADMIN => (clone $visibleRequests)->whereIn('status', [
                        PengajuanSurat::STATUS_DIAJUKAN,
                        PengajuanSurat::STATUS_DIPROSES,
                        PengajuanSurat::STATUS_REVISI,
                    ])->count(),
                    User::ROLE_PIMPINAN => (clone $visibleRequests)
                        ->where('status', DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN)->count(),
                    User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM => (clone $visibleRequests)
                        ->where('status', DocumentWorkflowStateMachine::MENUNGGU_WAKA)
                        ->whereHas('klasifikasi', fn ($query) => $query->where(
                            'nama',
                            'like',
                            '%'.($user->role === User::ROLE_WAKA_KESISWAAN ? 'kesiswaan' : 'kurikulum').'%',
                        ))
                        ->count(),
                    default => PengajuanSurat::where('pengaju_id', $user->id)
                        ->where('status', PengajuanSurat::STATUS_REVISI)
                        ->count(),
                },
            ],
            'chart' => [
                'labels' => $bulanLabels,
                'masuk' => $masukPerBulan,
                'keluar' => $keluarPerBulan,
            ],
            'statusMasuk' => [
                'diterima' => (clone $visibleIncoming)->where('status', 'diterima')->whereNull('archived_at')->count(),
                'diproses' => (clone $visibleIncoming)->where('status', 'diproses')->whereNull('archived_at')->count(),
                'selesai' => (clone $visibleIncoming)->where('status', 'selesai')->whereNull('archived_at')->count(),
                'diarsipkan' => (clone $visibleIncoming)->whereNotNull('archived_at')->count(),
            ],
            'disposisiSaya' => $disposisiSaya,
            'recentSuratMasuk' => $recentSuratMasuk,
            'recentSuratKeluar' => $recentSuratKeluar,
            'recentPengajuan' => $recentPengajuan,
            'role' => $user->role,
        ]);
    }

    private function mapSuratMasuk(SuratMasuk $s): array
    {
        return [
            'id' => $s->id,
            'nomor_agenda' => $s->nomor_agenda,
            'perihal' => $s->perihal,
            'asal' => $s->asal,
            'tanggal_diterima' => $s->tanggal_diterima->format('d M Y'),
            'status' => $s->status,
            'status_label' => $s->statusLabel(),
            'sifat' => $s->sifat,
            'klasifikasi' => $s->klasifikasi?->nama,
        ];
    }

    private function mapSuratKeluar(SuratKeluar $s): array
    {
        return [
            'id' => $s->id,
            'nomor_surat' => $s->nomor_surat,
            'perihal' => $s->perihal,
            'tujuan' => $s->tujuan,
            'tanggal_surat' => $s->tanggal_surat->format('d M Y'),
            'status' => $s->status,
            'status_label' => $s->statusLabel(),
            'sifat' => $s->sifat,
            'klasifikasi' => $s->klasifikasi?->nama,
        ];
    }
}
