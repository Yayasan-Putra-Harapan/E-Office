<?php

namespace App\Http\Controllers;

use App\Models\Disposisi;
use App\Models\OrganizationalUnit;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\DocumentWorkflowRules;
use App\Support\DocumentWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DisposisiController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = $request->input('tab', 'diterima');
        $tabs = ['diterima', 'diberikan'];

        if ($user->isAdmin()) {
            $tabs[] = 'semua';
        }

        if (! in_array($tab, $tabs, true)) {
            $tab = 'diterima';
        }

        $query = Disposisi::withoutGlobalScope('organizational_unit')
            ->with(['suratMasuk', 'dariUser', 'kepadaUser'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';

                return $q->whereHas('suratMasuk', fn ($w) => $w
                    ->where('perihal', 'like', $term)
                    ->orWhere('nomor_agenda', 'like', $term));
            })
            ->latest();

        if ($tab === 'diterima') {
            $query->where('kepada_user_id', $user->id);
        } elseif ($tab === 'diberikan') {
            $query->where('dari_user_id', $user->id);
        } elseif ($tab === 'semua') {
            $query->where('unit_id', $user->unit_id);
        }

        $allDisposisi = Disposisi::withoutGlobalScope('organizational_unit');
        $tabCounts = [
            'diterima' => (clone $allDisposisi)->where('kepada_user_id', $user->id)->count(),
            'diberikan' => (clone $allDisposisi)->where('dari_user_id', $user->id)->count(),
        ];

        if ($user->isAdmin()) {
            $tabCounts['semua'] = (clone $allDisposisi)->where('unit_id', $user->unit_id)->count();
            $tabs[] = 'semua';
        }

        return Inertia::render('disposisi/index', [
            'disposisi' => $query->paginate(10)->withQueryString()->through(fn (Disposisi $d) => $this->map($d)),
            'tabs' => $tabs,
            'tab' => $tab,
            'tabCounts' => $tabCounts,
            'filters' => $request->only(['q', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isPimpinan(), 403, 'Hanya Kepala Unit atau Ketua Yayasan yang dapat memberi disposisi.');

        $data = $request->validate([
            'surat_masuk_id' => ['required', 'exists:surat_masuk,id'],
            'kepada_user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'catatan' => ['required', 'string', 'max:1000'],
            'sifat' => ['required', Rule::in(['biasa', 'penting', 'segera'])],
            'batas_waktu' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $surat = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->with('klasifikasi')
            ->findOrFail($data['surat_masuk_id']);
        $recipient = User::findOrFail($data['kepada_user_id']);
        $isFoundationLeader = (int) $actor->unit_id === OrganizationalUnit::foundationId();
        $recipientIsAllowed = $isFoundationLeader
            ? (
                $recipient->role === User::ROLE_STAF
                    && (int) $recipient->unit_id === OrganizationalUnit::foundationId()
                || $recipient->role === User::ROLE_PIMPINAN
                    && (int) $recipient->unit_id !== OrganizationalUnit::foundationId()
                    && $recipient->organizationalUnit?->parent_id === OrganizationalUnit::foundationId()
            )
            : $recipient->role === User::ROLE_STAF
                && (int) $recipient->unit_id === (int) $actor->unit_id;

        abort_unless(
            app(DocumentWorkflowRules::class)->canViewIncoming($actor, $surat),
            403,
            'Surat masuk tidak berada dalam kewenangan Anda.',
        );
        abort_unless(
            $isFoundationLeader || (int) $surat->unit_id === (int) $actor->unit_id,
            403,
            'Kepala Unit hanya dapat mendisposisikan surat masuk unitnya sendiri.',
        );
        abort_unless($recipientIsAllowed, 422, 'Penerima disposisi tidak sesuai dengan kewenangan unit Anda.');

        abort_if($surat->isArsip(), 422, 'Surat yang sudah diarsipkan tidak dapat didisposisikan.');
        abort_if(
            in_array($surat->suratKeluar?->jenis_dokumen, [
                DocumentWorkflowRules::TYPE_SK,
                DocumentWorkflowRules::TYPE_KONTRAK_GURU,
            ], true),
            422,
            'SK dan Kontrak Guru dikirim langsung ke akun Guru/Staf penerima.',
        );

        $disposisi = Disposisi::create([
            ...$data,
            'dari_user_id' => $actor->id,
            'unit_id' => $recipient->unit_id,
        ]);

        $recipient->notify(new AppNotification(
            'Disposisi Baru',
            $actor->name.' memberikan disposisi: "'.$disposisi->catatan.'" (surat: '.$surat->perihal.')',
            route('disposisi.index', ['tab' => 'diterima']),
        ));

        return back()->with('success', 'Disposisi berhasil dikirim ke '.$recipient->name.'.');
    }

    public function update(Request $request, Disposisi $disposisi): RedirectResponse
    {
        $user = $request->user();

        abort_unless($disposisi->kepada_user_id === $user->id, 403, 'Anda hanya dapat memperbarui disposisi yang ditujukan kepada Anda.');
        abort_if($disposisi->status === 'selesai', 422, 'Disposisi yang sudah selesai tidak dapat diubah.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'diproses', 'selesai'])],
            'catatan_tindak_lanjut' => [
                Rule::requiredIf($request->input('status') === 'selesai'),
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $old = $disposisi->status;
        DB::transaction(function () use ($disposisi, $data, $request, $old): void {
            $disposisi->update($data);

            if ($data['status'] === 'selesai') {
                $surat = SuratMasuk::withoutGlobalScope('organizational_unit')
                    ->findOrFail($disposisi->surat_masuk_id);
                $oldStatus = $surat->status;
                $surat->update([
                    'status' => 'selesai',
                    'archived_at' => $surat->archived_at ?? now(),
                ]);
                app(DocumentWorkflowService::class)->record(
                    $surat,
                    $request->user(),
                    'tindak_lanjut_disposisi',
                    $oldStatus,
                    'selesai',
                    $data['catatan_tindak_lanjut'],
                );
            }
        });

        if ($old !== $data['status'] && $disposisi->dari_user_id !== $user->id) {
            $disposisi->dariUser->notify(new AppNotification(
                'Status Disposisi Diperbarui',
                'Disposisi "'.$disposisi->suratMasuk->perihal.'" kini berstatus '.$disposisi->statusLabel().'.',
                route('disposisi.index', ['tab' => 'diberikan']),
            ));
        }

        return back()->with('success', 'Status disposisi diperbarui menjadi "'.$disposisi->statusLabel().'".');
    }

    public function destroy(Request $request, Disposisi $disposisi): RedirectResponse
    {
        $user = $request->user();

        abort_unless($disposisi->dari_user_id === $user->id, 403, 'Anda hanya dapat menghapus disposisi yang Anda buat.');
        abort_if($disposisi->status === 'selesai', 422, 'Disposisi yang sudah selesai tidak dapat dihapus.');

        $disposisi->delete();

        return back()->with('success', 'Disposisi berhasil dihapus.');
    }

    private function map(Disposisi $d): array
    {
        return [
            'id' => $d->id,
            'surat_masuk_id' => $d->surat_masuk_id,
            'nomor_agenda' => $d->suratMasuk->nomor_agenda,
            'perihal' => $d->suratMasuk->perihal,
            'klasifikasi' => $d->suratMasuk->klasifikasi?->nama,
            'dari' => $d->dariUser->name,
            'kepada' => $d->kepadaUser->name,
            'catatan' => $d->catatan,
            'catatan_tindak_lanjut' => $d->catatan_tindak_lanjut,
            'sifat' => $d->sifat,
            'batas_waktu' => $d->batas_waktu?->format('d M Y'),
            'terlambat' => $d->batas_waktu && $d->batas_waktu->isPast() && $d->status !== 'selesai',
            'status' => $d->status,
            'status_label' => $d->statusLabel(),
            'created_at' => $d->created_at->format('d M Y H:i'),
        ];
    }
}
