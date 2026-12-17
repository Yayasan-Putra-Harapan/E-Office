<?php

namespace App\Http\Controllers;

use App\Models\KlasifikasiSurat;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\DocumentWorkflowRules;
use App\Support\DocumentWorkflowService;
use App\Support\DocumentWorkflowStateMachine;
use App\Support\StoreUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SuratMasukController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'status', 'klasifikasi_id', 'sifat']);
        $visibleIncoming = fn () => app(DocumentWorkflowRules::class)->visibleIncomingLetters($request->user())
            ->when(
                ! $request->user()->isAdmin(),
                fn ($query) => $query->whereDoesntHave('suratKeluar', fn ($outgoing) => $outgoing
                    ->whereIn('jenis_dokumen', [
                        DocumentWorkflowRules::TYPE_SK,
                        DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                    ])),
            );

        $query = $visibleIncoming()->with(['klasifikasi', 'user'])
            ->when(
                ! $request->filled('status'),
                fn ($q) => $q->whereNull('archived_at'),
            )
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';

                return $q->where(fn ($w) => $w
                    ->where('nomor_agenda', 'like', $term)
                    ->orWhere('perihal', 'like', $term)
                    ->orWhere('asal', 'like', $term));
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                if ($request->input('status') === 'diarsipkan') {
                    return $q->whereNotNull('archived_at');
                }

                return $q->where('status', $request->input('status'))
                    ->whereNull('archived_at');
            })
            ->when($request->filled('klasifikasi_id'), fn ($q) => $q->where('klasifikasi_id', $request->input('klasifikasi_id')))
            ->when($request->filled('sifat'), fn ($q) => $q->where('sifat', $request->input('sifat')))
            ->latest();

        return Inertia::render('surat-masuk/index', [
            'surat' => $query->paginate(10)->withQueryString()->through(fn (SuratMasuk $s) => $this->map($s)),
            'filters' => $filters,
            'klasifikasi' => KlasifikasiSurat::orderBy('kode')->get(['id', 'kode', 'nama']),
            'statusCounts' => [
                'semua' => $visibleIncoming()->whereNull('archived_at')->count(),
                'diterima' => $visibleIncoming()->where('status', 'diterima')->whereNull('archived_at')->count(),
                'diproses' => $visibleIncoming()->where('status', 'diproses')->whereNull('archived_at')->count(),
                'selesai' => $visibleIncoming()->where('status', 'selesai')->whereNull('archived_at')->count(),
                'diarsipkan' => $visibleIncoming()->whereNotNull('archived_at')->count(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('surat-masuk/create', [
            'klasifikasi' => KlasifikasiSurat::orderBy('kode')->get(['id', 'kode', 'nama']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);

        $data['nomor_agenda'] = $this->generateNomorAgenda();
        $data['user_id'] = $request->user()->id;
        $data['unit_id'] = $request->user()->unit_id;
        $data['status'] = 'diterima';
        $data['archived_at'] = null;

        unset($data['lampiran']);

        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/surat-masuk');
        }

        $surat = SuratMasuk::create($data);
        app(DocumentWorkflowService::class)->record(
            $surat,
            $request->user(),
            'catat',
            null,
            'diterima',
            'Surat masuk dicatat oleh Admin unit.',
        );

        User::query()
            ->where('unit_id', $request->user()->unit_id)
            ->whereIn('role', [User::ROLE_PIMPINAN, User::ROLE_ADMIN])
            ->where('id', '!=', $request->user()->id)
            ->get()
            ->each(fn (User $user) => $user->notify(new AppNotification(
                'Surat Masuk Baru',
                'Surat dari '.$surat->asal.' dengan perihal "'.$surat->perihal.'" telah dicatat.',
                route('surat-masuk.show', $surat),
            )));

        return redirect()->route('surat-masuk.show', $surat)->with('success', 'Surat masuk berhasil disimpan.');
    }

    public function show(Request $request, SuratMasuk $surat): Response
    {
        abort_unless(
            app(DocumentWorkflowRules::class)->canViewIncoming($request->user(), $surat),
            403,
            'Surat masuk ini tidak ditujukan kepada Anda.',
        );
        $surat->load(['klasifikasi', 'user', 'suratKeluar', 'workflowHistory.actor']);
        $disposisiQuery = Disposisi::withoutGlobalScope('organizational_unit')
            ->with(['dariUser', 'kepadaUser'])
            ->where('surat_masuk_id', $surat->id);

        if ($request->user()->isStaf()) {
            $disposisiQuery->where('kepada_user_id', $request->user()->id);
        }

        $surat->setRelation('disposisi', $disposisiQuery->latest()->get());
        $employmentDelivery = in_array($surat->suratKeluar?->jenis_dokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true);
        abort_unless(
            ! $employmentDelivery
            || ($request->user()->isAdmin() && (int) $request->user()->unit_id === (int) $surat->unit_id),
            403,
            'Hanya Admin unit tujuan yang dapat melihat dokumen ini.',
        );

        return Inertia::render('surat-masuk/show', [
            'surat' => [
                'id' => $surat->id,
                'nomor_agenda' => $surat->nomor_agenda,
                'nomor_surat_asal' => $surat->nomor_surat_asal,
                'tanggal_surat' => $surat->tanggal_surat->format('Y-m-d'),
                'tanggal_diterima' => $surat->tanggal_diterima->format('Y-m-d'),
                'asal' => $surat->asal,
                'perihal' => $surat->perihal,
                'isi' => $surat->isi,
                'sifat' => $surat->sifat,
                'status' => $surat->status,
                'status_label' => $surat->statusLabel(),
                'is_archived' => $surat->isArsip(),
                'is_employment_delivery' => $employmentDelivery,
                'can_transition' => ! $employmentDelivery
                    && ! $surat->isArsip()
                    && (
                        ($request->user()->isAdmin()
                            && (int) $request->user()->unit_id === (int) $surat->unit_id)
                        || ($request->user()->isPimpinan()
                            && (
                                (int) $request->user()->unit_id === (int) $surat->unit_id
                                || app(DocumentWorkflowRules::class)->isFoundationLeader($request->user())
                            ))
                    ),
                'penerima' => $employmentDelivery ? [
                    'nama' => $surat->penerima_nama,
                    'nip' => $surat->penerima_nip,
                    'role' => $surat->penerima_role,
                ] : null,
                'can_forward' => $employmentDelivery
                    && $request->user()->isAdmin()
                    && (int) $request->user()->unit_id === (int) $surat->unit_id
                    && ! $surat->isArsip(),
                'lampiran' => $surat->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'surat_masuk', 'id' => $surat->id]),
                    'nama' => basename($surat->lampiran),
                ] : null,
                'klasifikasi' => $surat->klasifikasi,
                'dicatat_oleh' => $surat->user->name,
                'created_at' => $surat->created_at->format('d M Y H:i'),
                'disposisi' => $surat->disposisi->map(fn ($d) => [
                    'id' => $d->id,
                    'dari' => $d->dariUser->name,
                    'kepada' => $d->kepadaUser->name,
                    'catatan' => $d->catatan,
                    'catatan_tindak_lanjut' => $d->catatan_tindak_lanjut,
                    'sifat' => $d->sifat,
                    'batas_waktu' => $d->batas_waktu?->format('d M Y'),
                    'status' => $d->status,
                    'status_label' => $d->statusLabel(),
                    'created_at' => $d->created_at->format('d M Y H:i'),
                ]),
                'workflow_history' => $surat->workflowHistory->map(fn ($history) => [
                    'event' => $history->event,
                    'from_state' => $history->from_state,
                    'to_state' => $history->to_state,
                    'output' => $history->output,
                    'actor' => $history->actor?->name ?? 'Sistem',
                    'created_at' => $history->created_at->format('d M Y H:i'),
                ])->values(),
            ],
            'petugas' => $request->user()->isPimpinan()
                ? $this->dispositionRecipients($request->user())
                : [],
            'canDisposisi' => ! $employmentDelivery
                && $request->user()->isPimpinan()
                && (
                    app(DocumentWorkflowRules::class)->isFoundationLeader($request->user())
                    || (int) $request->user()->unit_id === (int) $surat->unit_id
                )
                && ! $surat->isArsip(),
        ]);
    }

    public function edit(Request $request, SuratMasuk $surat): Response
    {
        $this->authorizeSurat($request, $surat);

        return Inertia::render('surat-masuk/edit', [
            'surat' => [
                ...$surat->only([
                    'id', 'asal', 'perihal', 'isi', 'sifat',
                ]),
                'nomor_agenda' => $surat->nomor_agenda,
                'tanggal_surat' => $surat->tanggal_surat->format('Y-m-d'),
                'tanggal_diterima' => $surat->tanggal_diterima->format('Y-m-d'),
                'klasifikasi_id' => $surat->klasifikasi_id,
                'lampiran' => $surat->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'surat_masuk', 'id' => $surat->id]),
                    'nama' => basename($surat->lampiran),
                ] : null,
            ],
            'klasifikasi' => KlasifikasiSurat::orderBy('kode')->get(['id', 'kode', 'nama']),
        ]);
    }

    public function update(Request $request, SuratMasuk $surat): RedirectResponse
    {
        $this->authorizeSurat($request, $surat);

        $data = $this->validated($request, ! $surat->lampiran);

        unset($data['lampiran']);

        if ($request->hasFile('lampiran')) {
            if ($surat->lampiran) {
                Storage::disk('documents')->delete($surat->lampiran);
            }
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/surat-masuk');
        }

        $surat->update($data);

        return redirect()->route('surat-masuk.show', $surat)->with('success', 'Surat masuk berhasil diperbarui.');
    }

    public function transition(Request $request, SuratMasuk $surat): RedirectResponse
    {
        $data = $request->validate([
            'event' => ['required', Rule::in(['proses', 'selesai_buat', 'teruskan'])],
        ]);

        $employmentDelivery = in_array($surat->suratKeluar?->jenis_dokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true);

        if ($employmentDelivery) {
            abort_unless(
                $request->user()->isAdmin()
                && (int) $request->user()->unit_id === (int) $surat->unit_id,
                403,
                'Hanya Admin unit tujuan yang dapat meneruskan dokumen ini.',
            );
            abort_unless($data['event'] === 'teruskan', 422, 'SK/Kontrak Guru hanya dapat ditindaklanjuti dengan meneruskannya kepada penerima.');
            abort_unless($surat->penerima_karyawan_id, 422, 'Dokumen ini belum memiliki data penerima karyawan.');
        } else {
            $this->authorizeTransition($request, $surat);
            abort_unless($data['event'] !== 'teruskan', 422, 'Event penerusan hanya berlaku untuk SK/Kontrak Guru.');
        }

        $transition = app(DocumentWorkflowStateMachine::class)
            ->transitionIncoming($surat->status, $data['event']);

        DB::transaction(function () use ($surat, $request, $data, $transition, $employmentDelivery): void {
            $fromState = $surat->status;
            $surat->update([
                'status' => $transition['state'],
                'archived_at' => $transition['state'] === 'selesai'
                    ? ($surat->archived_at ?? now())
                    : null,
            ]);
            app(DocumentWorkflowService::class)->record(
                $surat,
                $request->user(),
                $data['event'],
                $fromState,
                $transition['state'],
                $transition['output'],
            );

            if ($employmentDelivery) {
                $suratKeluar = $surat->suratKeluar;
                $suratKeluar?->update(['archived_at' => now()]);
                $suratKeluar?->pengajuan?->update(['archived_at' => now()]);
            }
        });

        $message = $employmentDelivery
            ? $transition['output'].' Penerima: '.$surat->penerima_nama.'.'
            : $transition['output'];

        return redirect()->route('surat-masuk.show', $surat)->with('success', $message);
    }

    public function destroy(Request $request, SuratMasuk $surat): RedirectResponse
    {
        $this->authorizeSurat($request, $surat);

        if ($surat->lampiran) {
            Storage::disk('documents')->delete($surat->lampiran);
        }

        $surat->delete();

        return redirect()->route('surat-masuk.index')->with('success', 'Surat masuk berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $lampiranRequired): array
    {
        return $request->validate([
            'tanggal_surat' => ['required', 'date'],
            'tanggal_diterima' => ['required', 'date', 'after_or_equal:tanggal_surat'],
            'asal' => ['required', 'string', 'max:255'],
            'perihal' => ['required', 'string', 'max:255'],
            'isi' => ['nullable', 'string'],
            'klasifikasi_id' => [
                'required',
                Rule::exists('klasifikasi_surat', 'id')->where('unit_id', $request->user()->unit_id),
            ],
            'sifat' => ['required', Rule::in(['biasa', 'penting', 'segera'])],
            'lampiran' => [
                $lampiranRequired ? 'required' : 'nullable',
                'file',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
                'max:5120',
            ],
        ]);
    }

    private function dispositionRecipients(User $user)
    {
        $query = User::query()->with('organizationalUnit:id,name');

        if ((int) $user->unit_id === \App\Models\OrganizationalUnit::foundationId()) {
            $query->where(function ($builder) use ($user): void {
                $builder->where(function ($staff) use ($user): void {
                    $staff->where('unit_id', $user->unit_id)
                        ->where('role', User::ROLE_STAF);
                })->orWhere(function ($leaders): void {
                    $leaders->where('role', User::ROLE_PIMPINAN)
                        ->whereHas('organizationalUnit', fn ($unit) => $unit
                            ->whereNotNull('parent_id'));
                });
            });
        } else {
            $query->where('unit_id', $user->unit_id)
                ->where('role', User::ROLE_STAF);
        }

        return $query
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'jabatan', 'unit_id'])
            ->map(fn (User $recipient) => [
                'id' => $recipient->id,
                'name' => $recipient->name,
                'role' => $recipient->role,
                'jabatan' => $recipient->jabatan,
                'unit_name' => $recipient->organizationalUnit?->name,
            ]);
    }

    private function generateNomorAgenda(): string
    {
        $year = now()->year;
        $sequence = SuratMasuk::whereYear('created_at', $year)->count() + 1;

        return sprintf('SM/%d/%03d', $year, $sequence);
    }

    private function authorizeSurat(Request $request, SuratMasuk $surat): void
    {
        $user = $request->user();

        abort_unless(
            $user->isAdmin() && (int) $user->unit_id === (int) $surat->unit_id,
            403,
            'Hanya Admin unit pemilik surat yang dapat mengubah surat ini.',
        );
        abort_if(
            in_array($surat->suratKeluar?->jenis_dokumen, [
                DocumentWorkflowRules::TYPE_SK,
                DocumentWorkflowRules::TYPE_KONTRAK_GURU,
            ], true),
            403,
            'Dokumen SK/Kontrak Guru tidak dapat diedit dari menu Surat Masuk; gunakan tindakan penerusan.',
        );
    }

    private function authorizeTransition(Request $request, SuratMasuk $surat): void
    {
        $user = $request->user();
        $rules = app(DocumentWorkflowRules::class);
        $isAdminForUnit = $user->isAdmin() && (int) $user->unit_id === (int) $surat->unit_id;
        $isResponsibleLeader = $user->isPimpinan()
            && (
                (int) $user->unit_id === (int) $surat->unit_id
                || $rules->isFoundationLeader($user)
            );

        abort_unless(
            $isAdminForUnit || $isResponsibleLeader,
            403,
            'Hanya Admin unit pemilik atau Pimpinan yang berwenang dapat mengubah status surat masuk.',
        );
    }

    private function map(SuratMasuk $s): array
    {
        return [
            'id' => $s->id,
            'nomor_agenda' => $s->nomor_agenda,
            'tanggal_surat' => $s->tanggal_surat->format('d M Y'),
            'tanggal_diterima' => $s->tanggal_diterima->format('d M Y'),
            'asal' => $s->asal,
            'perihal' => $s->perihal,
            'sifat' => $s->sifat,
            'status' => $s->status,
            'status_label' => $s->statusLabel(),
            'klasifikasi' => $s->klasifikasi?->nama,
            'dicatat_oleh' => $s->user?->name,
        ];
    }
}
