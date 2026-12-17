<?php

namespace App\Http\Controllers;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\Pengaturan;
use App\Models\SuratKeluar;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\DocumentWorkflowRules;
use App\Support\DocumentWorkflowService;
use App\Support\DocumentWorkflowStateMachine;
use App\Support\EmploymentDocumentRecipients;
use App\Support\InterUnitMailDelivery;
use App\Support\OutgoingLetterNumber;
use App\Support\StoreUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PengajuanSuratController extends Controller
{
    public function index(Request $request, ?string $jenisDokumen = null): Response
    {
        $user = $request->user();
        $rules = app(DocumentWorkflowRules::class);
        $this->authorizeEmploymentArea($user, $jenisDokumen);
        $config = $this->tabConfig($user);
        $tab = (string) $request->input('tab', $config['default']);

        if (! in_array($tab, $config['tabs'], true)) {
            $tab = $config['default'];
        }

        $query = $rules->visibleRequests($user)
            ->when($jenisDokumen, fn ($q) => $q->where('jenis_dokumen', $jenisDokumen))
            ->with(['klasifikasi', 'pengaju', 'pemeriksa'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';

                return $q->where(fn ($w) => $w
                    ->where('nomor_pengajuan', 'like', $term)
                    ->orWhere('perihal', 'like', $term)
                    ->orWhere('tujuan', 'like', $term)
                    ->orWhereHas('pengaju', fn ($p) => $p->where('name', 'like', $term)));
            });

        if ($user->isPimpinan()) {
            if ($tab === 'periksa') {
                $query->where('status', PengajuanSurat::STATUS_MENUNGGU_PEMERIKSAAN);
            } else {
                $query->where('pengaju_id', $user->id);
            }
        } elseif ($user->hasRole(User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)) {
            if ($tab === 'periksa') {
                $classification = $user->role === User::ROLE_WAKA_KESISWAAN ? 'kesiswaan' : 'kurikulum';
                $query->where('status', PengajuanSurat::STATUS_MENUNGGU_WAKA)
                    ->whereHas('klasifikasi', fn ($q) => $q->where('nama', 'like', '%'.$classification.'%'));
            } else {
                $query->where('pengaju_id', $user->id);
            }
        } elseif ($user->isStaf()) {
            $query->where('pengaju_id', $user->id);
        } elseif ($tab !== 'semua') {
            $query->where('status', $tab);
        }

        $documentPath = match ($jenisDokumen) {
            'sk' => '/sk',
            'kontrak_guru' => '/kontrak-guru',
            default => '/pengajuan',
        };

        return Inertia::render('pengajuan/index', [
            'pengajuan' => $query->latest()
                ->paginate(10)
                ->withQueryString()
                ->through(fn (PengajuanSurat $p) => [
                    ...$this->map($p),
                    'can_edit' => $this->canEdit($user, $p),
                    'can_delete' => $this->canDelete($user, $p),
                    'can_review' => $rules->canReview($user, $p),
                ]),
            'filters' => $request->only(['q', 'tab']),
            'tabs' => $config['tabs'],
            'tabLabels' => $config['labels'],
            'tab' => $tab,
            'tabCounts' => $this->tabCounts($user, $jenisDokumen),
            'role' => $user->role,
            'jenisDokumenView' => $jenisDokumen,
            'indexUrl' => $documentPath,
            'createUrl' => $jenisDokumen ? $documentPath.'/create' : '/pengajuan/create',
        ]);
    }

    public function create(Request $request, ?string $jenisDokumen = null): Response
    {
        $this->authorizeEmploymentArea($request->user(), $jenisDokumen, true);

        return Inertia::render('pengajuan/create', [
            'klasifikasi' => KlasifikasiSurat::query()
                ->when(
                    $jenisDokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                    fn ($query) => $query->where('kode', 'KG'),
                )
                ->orderBy('kode')
                ->get(['id', 'kode', 'nama']),
            'skTemplates' => $jenisDokumen === DocumentWorkflowRules::TYPE_SK
                ? TemplateSurat::options(true, DocumentWorkflowRules::TYPE_SK)
                : [],
            'unitTujuan' => OrganizationalUnit::query()
                ->when($jenisDokumen === null, fn ($query) => $query->where('id', '!=', $request->user()->unit_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'jenisDokumen' => $jenisDokumen
                ? collect($this->jenisDokumenOptions())->where('value', $jenisDokumen)->values()
                : [$this->jenisDokumenOptions()[0]],
            'jenisDokumenDefault' => $jenisDokumen ?? DocumentWorkflowRules::TYPE_SURAT,
            'requiresUnitTujuan' => $jenisDokumen !== null,
        ]);
    }

    public function store(Request $request, ?string $jenisDokumen = null): RedirectResponse
    {
        $this->authorizeEmploymentArea($request->user(), $jenisDokumen, true);
        abort_if(
            $jenisDokumen === null
            && in_array($request->input('jenis_dokumen'), [
                DocumentWorkflowRules::TYPE_SK,
                DocumentWorkflowRules::TYPE_KONTRAK_GURU,
            ], true),
            403,
            'SK dan Kontrak Guru hanya dapat dibuat melalui modul Yayasan.',
        );
        $data = $this->validated($request, $jenisDokumen);
        if ($jenisDokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU) {
            $data['klasifikasi_id'] = $this->contractTeacherClassification()->id;
        }
        $action = $request->validate(['action' => ['nullable', Rule::in(['draft', 'ajukan'])]])['action'] ?? 'ajukan';

        $data['nomor_pengajuan'] = $this->generateNomorPengajuan();
        $data['pengaju_id'] = $request->user()->id;
        $data['unit_id'] = $jenisDokumen
            ? OrganizationalUnit::foundationId()
            : $request->user()->unit_id;
        $data['jenis_dokumen'] = $jenisDokumen ?? DocumentWorkflowRules::TYPE_SURAT;
        if ($jenisDokumen) {
            $data['tujuan'] = OrganizationalUnit::findOrFail($data['tujuan_unit_id'])->name;
        }
        $data['status'] = DocumentWorkflowStateMachine::DRAFT;
        $data['diajukan_at'] = null;

        unset($data['lampiran']);

        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/pengajuan');
        }

        $pengajuan = DB::transaction(function () use ($data, $action, $request): PengajuanSurat {
            $pengajuan = PengajuanSurat::create($data);
            $workflow = app(DocumentWorkflowService::class);
            $workflow->record(
                $pengajuan,
                $request->user(),
                'simpan_draft',
                null,
                DocumentWorkflowStateMachine::DRAFT,
                'Pengajuan disimpan sebagai draf.',
            );

            if ($action === 'ajukan') {
                $workflow->transition($pengajuan, 'ajukan', $request->user());
                $pengajuan->update(['diajukan_at' => now()]);
            }

            return $pengajuan;
        });

        if ($action === 'ajukan') {
            $this->notifyAdmins(
                $pengajuan,
                'Pengajuan Dokumen Baru',
                $request->user()->name.' mengajukan dokumen "'.$pengajuan->perihal.'" untuk '.$pengajuan->tujuan.'.',
                route('pengajuan.show', $pengajuan),
            );
        }

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', $action === 'draft'
                ? 'Draf pengajuan berhasil disimpan.'
                : 'Pengajuan dokumen berhasil dikirim. Menunggu diproses admin.');
    }

    public function show(Request $request, PengajuanSurat $pengajuan): Response
    {
        $this->authorizeView($request, $pengajuan);

        $rules = app(DocumentWorkflowRules::class);
        $user = $request->user();
        $pengajuan->load(['pengaju', 'pemeriksa', 'suratKeluar']);
        $pengajuan->setRelation(
            'klasifikasi',
            $this->classificationsFor($pengajuan, $user)->firstWhere('id', $pengajuan->klasifikasi_id),
        );
        $pengajuan->load(['workflowHistory.actor']);

        return Inertia::render('pengajuan/show', [
            'signatory' => Pengaturan::current($rules->adminUnitId($pengajuan))->signatory(),
            'penerimaOptions' => $rules->isEmploymentDocument($pengajuan)
                ? app(EmploymentDocumentRecipients::class)->options(
                    $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                )
                : [],
            'pengajuan' => [
                'id' => $pengajuan->id,
                'unit_id' => $pengajuan->unit_id,
                'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                'tujuan' => $pengajuan->tujuan,
                'tujuan_unit_id' => $pengajuan->tujuan_unit_id,
                'tujuan_unit' => $pengajuan->tujuanUnit?->name,
                'perihal' => $pengajuan->perihal,
                'isi' => $pengajuan->isi,
                'sifat' => $pengajuan->sifat,
                'status' => $pengajuan->status,
                'status_label' => $pengajuan->statusLabel(),
                'jenis_dokumen' => $pengajuan->jenis_dokumen,
                'template_sk' => $pengajuan->template_sk,
                'catatan_pengaju' => $pengajuan->catatan_pengaju,
                'catatan_admin' => $pengajuan->catatan_admin,
                'catatan_pemeriksa' => $pengajuan->catatan_pemeriksa,
                'klasifikasi' => $pengajuan->klasifikasi,
                'pengaju' => [
                    'name' => $pengajuan->pengaju->name,
                    'jabatan' => $pengajuan->pengaju->jabatan,
                    'role_label' => $pengajuan->pengaju->roleLabel(),
                ],
                'pemeriksa' => $pengajuan->pemeriksa?->name,
                'surat_keluar' => $pengajuan->suratKeluar ? [
                    'id' => $pengajuan->suratKeluar->id,
                    'nomor_surat' => $pengajuan->suratKeluar->nomor_surat,
                    'status' => $pengajuan->suratKeluar->status,
                    'status_label' => $pengajuan->suratKeluar->statusLabel(),
                    'tanggal_surat' => $pengajuan->suratKeluar->tanggal_surat->format('d M Y'),
                ] : null,
                'lampiran' => $pengajuan->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'pengajuan', 'id' => $pengajuan->id]),
                    'nama' => basename($pengajuan->lampiran),
                ] : null,
                'created_at' => $pengajuan->created_at->format('d M Y H:i'),
                'diajukan_at' => $pengajuan->diajukan_at?->format('d M Y H:i'),
                'diperiksa_at' => $pengajuan->diperiksa_at?->format('d M Y H:i'),
                'workflow_history' => $pengajuan->workflowHistory->map(fn ($history) => [
                    'event' => $history->event,
                    'from_state' => $history->from_state,
                    'to_state' => $history->to_state,
                    'output' => $history->output,
                    'actor' => $history->actor?->name ?? 'Sistem',
                    'created_at' => $history->created_at->format('d M Y H:i'),
                ])->values(),
            ],
            'klasifikasi' => $this->classificationsFor($pengajuan, $user),
            'unitTujuan' => OrganizationalUnit::query()
                ->when(
                    $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_SURAT,
                    fn ($query) => $query->where('id', '!=', $request->user()->unit_id),
                )
                ->orderBy('name')
                ->get(['id', 'name']),
            'jenisDokumen' => $this->jenisDokumenOptions(),
            'templates' => TemplateSurat::options(true, $pengajuan->jenis_dokumen),
            'can' => [
                'edit' => $this->canEdit($user, $pengajuan),
                'delete' => $this->canDelete($user, $pengajuan),
                'process' => app(DocumentWorkflowRules::class)->canManage($user, $pengajuan)
                    && in_array($pengajuan->status, [
                        PengajuanSurat::STATUS_DIAJUKAN,
                        PengajuanSurat::STATUS_DIPROSES,
                    ], true),
                'review' => app(DocumentWorkflowRules::class)->canReview($user, $pengajuan),
                'finalize' => app(DocumentWorkflowRules::class)->canManage($user, $pengajuan)
                    && $pengajuan->canBeFinalized(),
            ],
            'role' => $user->role,
        ]);
    }

    public function edit(Request $request, PengajuanSurat $pengajuan): Response
    {
        $this->authorizePengaju($request, $pengajuan);

        return Inertia::render('pengajuan/edit', [
            'pengajuan' => [
                'id' => $pengajuan->id,
                'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                'tujuan' => $pengajuan->tujuan,
                'tujuan_unit_id' => $pengajuan->tujuan_unit_id ? (string) $pengajuan->tujuan_unit_id : null,
                'perihal' => $pengajuan->perihal,
                'isi' => $pengajuan->isi,
                'sifat' => $pengajuan->sifat,
                'klasifikasi_id' => $pengajuan->klasifikasi_id,
                'jenis_dokumen' => $pengajuan->jenis_dokumen,
                'template_sk' => $pengajuan->template_sk ?? (
                    $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_SK ? 'sk-dasar' : null
                ),
                'status' => $pengajuan->status,
                'catatan_pengaju' => $pengajuan->catatan_pengaju,
                'lampiran' => $pengajuan->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'pengajuan', 'id' => $pengajuan->id]),
                    'nama' => basename($pengajuan->lampiran),
                ] : null,
            ],
            'klasifikasi' => KlasifikasiSurat::query()
                ->when(
                    $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                    fn ($query) => $query->where('kode', 'KG'),
                )
                ->orderBy('kode')
                ->get(['id', 'kode', 'nama']),
            'skTemplates' => $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_SK
                ? TemplateSurat::options(true, DocumentWorkflowRules::TYPE_SK)
                : [],
            'unitTujuan' => OrganizationalUnit::where('id', '!=', $request->user()->unit_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'jenisDokumen' => collect($this->jenisDokumenOptions())
                ->where('value', $pengajuan->jenis_dokumen)
                ->values(),
            'requiresUnitTujuan' => $pengajuan->jenis_dokumen !== DocumentWorkflowRules::TYPE_SURAT,
        ]);
    }

    public function update(Request $request, PengajuanSurat $pengajuan): RedirectResponse
    {
        $this->authorizePengaju($request, $pengajuan);

        $data = $this->validated($request, $pengajuan->jenis_dokumen);
        $data['jenis_dokumen'] = $pengajuan->jenis_dokumen;
        if ($pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU) {
            $data['klasifikasi_id'] = $this->contractTeacherClassification()->id;
        }
        $action = $request->validate(['action' => ['nullable', Rule::in(['draft', 'ajukan'])]])['action']
            ?? ($pengajuan->status === DocumentWorkflowStateMachine::PERLU_REVISI ? 'ajukan' : 'draft');

        unset($data['lampiran']);

        if ($request->hasFile('lampiran')) {
            if ($pengajuan->lampiran) {
                Storage::disk('documents')->delete($pengajuan->lampiran);
            }
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/pengajuan');
        }

        DB::transaction(function () use ($pengajuan, $data, $action, $request): void {
            $pengajuan->update($data);

            if ($action === 'ajukan' && in_array($pengajuan->status, [
                DocumentWorkflowStateMachine::DRAFT,
                DocumentWorkflowStateMachine::PERLU_REVISI,
            ], true)) {
                app(DocumentWorkflowService::class)->transition($pengajuan, 'ajukan', $request->user());
                $pengajuan->update([
                    'archived_at' => null,
                    'pemeriksa_id' => null,
                    'diperiksa_at' => null,
                    'diajukan_at' => now(),
                ]);
            }
        });

        if ($action === 'ajukan') {
            $this->notifyAdmins(
                $pengajuan,
                'Pengajuan Dokumen Diperbarui',
                $request->user()->name.' mengajukan kembali dokumen "'.$pengajuan->perihal.'".',
                route('pengajuan.show', $pengajuan),
            );
        }

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', $action === 'ajukan'
                ? 'Revisi berhasil diajukan kembali.'
                : 'Draf pengajuan berhasil diperbarui.');
    }

    public function destroy(Request $request, PengajuanSurat $pengajuan): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            ($pengajuan->pengaju_id === $user->id && $pengajuan->isEditable())
            || app(DocumentWorkflowRules::class)->canManage($user, $pengajuan),
            403,
            'Anda tidak memiliki kewenangan untuk menghapus pengajuan ini.',
        );

        abort_unless($pengajuan->canBeDeleted(), 422, 'Pengajuan yang sudah memiliki dokumen surat keluar tidak dapat dihapus.');

        if ($pengajuan->lampiran) {
            Storage::disk('documents')->delete($pengajuan->lampiran);
        }

        $pengajuan->delete();

        return redirect()->route('pengajuan.index')
            ->with('success', 'Pengajuan dokumen berhasil dihapus.');
    }

    public function storeDocument(Request $request, PengajuanSurat $pengajuan): RedirectResponse
    {
        $rules = app(DocumentWorkflowRules::class);
        $actor = $request->user();
        abort_unless($rules->canManage($actor, $pengajuan), 403, 'Admin unit ini tidak berwenang memproses dokumen.');
        abort_unless(in_array($pengajuan->status, [
            PengajuanSurat::STATUS_DIAJUKAN,
            PengajuanSurat::STATUS_DIPROSES,
        ], true), 422, 'Pengajuan ini tidak dapat diproses pada status saat ini.');
        $isEmploymentDocument = $rules->isEmploymentDocument($pengajuan);
        $classificationUnitId = $rules->isEmploymentDocument($pengajuan)
            ? $pengajuan->unit_id
            : $actor->unit_id;

        $data = $request->validate([
            'tanggal_surat' => ['required', 'date'],
            'tempat_surat' => ['nullable', 'string', 'max:100'],
            'tujuan' => ['required', 'string', 'max:255'],
            'tujuan_unit_id' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                'integer',
                Rule::exists('organizational_units', 'id'),
                ...($isEmploymentDocument ? [] : [Rule::notIn([$request->user()->unit_id])]),
            ],
            'perihal' => ['required', 'string', 'max:255'],
            'jumlah_lampiran' => ['nullable', 'string', 'max:50'],
            'template' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                Rule::exists('template_surat', 'slug')->where('jenis_dokumen', $pengajuan->jenis_dokumen),
            ],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'string', 'max:2000'],
            'penerima_user_id' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                'integer',
                Rule::exists('users', 'id')
                    ->where('role', User::ROLE_STAF)
                    ->where('unit_id', $request->input('tujuan_unit_id')),
            ],
            'klasifikasi_id' => [
                'nullable',
                Rule::exists('klasifikasi_surat', 'id')->where('unit_id', $classificationUnitId),
            ],
            'sifat' => ['required', Rule::in(['biasa', 'penting', 'segera'])],
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
            'tembusan' => ['nullable', 'string', 'max:2000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:5120'],
            'details.tanggal_mulai' => $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU
                ? ['required', 'date']
                : ['nullable'],
            'details.tanggal_berakhir' => $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU
                ? ['required', 'date', 'after_or_equal:details.tanggal_mulai']
                : ['nullable'],
        ]);
        if ($pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU) {
            $data['klasifikasi_id'] = $this->contractTeacherClassification()->id;
        }

        $recipient = null;
        $apiRecipient = null;
        if ($isEmploymentDocument) {
            $recipient = User::query()
                ->where('role', User::ROLE_STAF)
                ->find($data['penerima_user_id']);

            $apiRecipient = $recipient
                ? app(EmploymentDocumentRecipients::class)->findForAccount(
                    $recipient,
                    $pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                )
                : null;

            if (! $recipient || ! $apiRecipient || (int) $recipient->unit_id !== (int) $data['tujuan_unit_id']) {
                throw ValidationException::withMessages([
                    'penerima_user_id' => 'Pilih akun Guru/Staf unit tujuan dengan email yang cocok di MDM.',
                ]);
            }

            $data['tujuan'] = $apiRecipient['name'];
        }

        $klasifikasiQuery = KlasifikasiSurat::query();
        if ($isEmploymentDocument) {
            $klasifikasiQuery->withoutGlobalScope('organizational_unit');
        }
        $klasifikasi = $klasifikasiQuery->findOrFail($data['klasifikasi_id']);
        $pengaturan = Pengaturan::current($rules->adminUnitId($pengajuan));
        $signatory = $pengaturan->signatory();
        $suratKeluar = $pengajuan->suratKeluar;
        $workflow = app(DocumentWorkflowService::class);
        $tujuanUnitId = array_key_exists('tujuan_unit_id', $data)
            ? $data['tujuan_unit_id']
            : ($suratKeluar?->tujuan_unit_id ?? $pengajuan->tujuan_unit_id);
        $tujuanUnit = $tujuanUnitId ? OrganizationalUnit::findOrFail($tujuanUnitId) : null;
        $letterData = [
            'template' => ($data['template'] ?? null) ?: ($suratKeluar?->template ?? 'umum'),
            'tempat_surat' => ($data['tempat_surat'] ?? null) ?: ($suratKeluar?->tempat_surat ?? $pengaturan->kota),
            'jumlah_lampiran' => ($data['jumlah_lampiran'] ?? null) ?: $suratKeluar?->jumlah_lampiran,
            'penandatangan_nama' => $signatory['nama'],
            'penandatangan_jabatan' => $signatory['jabatan'],
            'tembusan' => ($data['tembusan'] ?? null) ?: $suratKeluar?->tembusan,
            'tujuan_unit_id' => $tujuanUnitId
                ?? ($rules->isEmploymentDocument($pengajuan) ? $pengajuan->unit_id : null),
            'penerima_karyawan_id' => $apiRecipient['external_id'] ?? null,
            'penerima_user_id' => $recipient?->id ?? $suratKeluar?->penerima_user_id,
            'penerima_nama' => $apiRecipient['name'] ?? $suratKeluar?->penerima_nama,
            'penerima_nip' => $apiRecipient['nip'] ?? $suratKeluar?->penerima_nip,
            'penerima_role' => $apiRecipient['jabatan'] ?? $suratKeluar?->penerima_role,
        ];

        $details = collect($data['details'] ?? $suratKeluar?->template_data ?? [])
            ->filter(fn ($value) => is_scalar($value))
            ->map(fn ($value) => (string) $value)
            ->except(['penerima', 'nip', 'jabatan', 'unit_tujuan'])
            ->all();
        foreach (['tanggal_mulai', 'tanggal_berakhir'] as $dateField) {
            if (isset($details[$dateField]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $details[$dateField])) {
                $details[$dateField] = Carbon::parse($details[$dateField])->translatedFormat('d F Y');
            }
        }
        $nomorSurat = $suratKeluar?->nomor_surat
            ?? app(OutgoingLetterNumber::class)->generate(
                $rules->adminUnitId($pengajuan),
                $pengajuan->jenis_dokumen,
            );

        $context = [
            'perihal' => $data['perihal'],
            'tujuan' => $data['tujuan'],
            'tanggal' => Carbon::parse($data['tanggal_surat'])->translatedFormat('d F Y'),
            'tempat' => $letterData['tempat_surat'],
            ...$details,
            'penerima' => $letterData['penerima_nama'] ?? '',
            'nip' => $letterData['penerima_nip'] ?? '',
            'jabatan' => $letterData['penerima_role'] ?? '',
            'unit_tujuan' => $tujuanUnit?->name ?? '',
            'nomor_surat' => $nomorSurat,
        ];

        $letterData['isi'] = TemplateSurat::render($letterData['template'], $context);
        $letterData['template_data'] = $details;
        $lampiran = null;

        if ($request->hasFile('lampiran')) {
            $lampiran = StoreUpload::document($request->file('lampiran'), 'lampiran/surat-keluar');
        } elseif ($pengajuan->lampiran) {
            $lampiran = 'lampiran/surat-keluar/'.uniqid('salinan-', true).'/'.basename($pengajuan->lampiran);
            if (! Storage::disk('documents')->copy($pengajuan->lampiran, $lampiran)) {
                throw new \RuntimeException('Lampiran pengajuan gagal disalin ke dokumen surat keluar.');
            }
        }

        if ($suratKeluar) {
            if ($lampiran && $suratKeluar->lampiran) {
                Storage::disk('documents')->delete($suratKeluar->lampiran);
            }

            $suratKeluar->update([
                'tanggal_surat' => $data['tanggal_surat'],
                'tujuan' => $data['tujuan'],
                'perihal' => $data['perihal'],
                'klasifikasi_id' => $data['klasifikasi_id'],
                'sifat' => $data['sifat'],
                'jenis_dokumen' => $pengajuan->jenis_dokumen,
                ...$letterData,
                ...($lampiran ? ['lampiran' => $lampiran] : []),
            ]);
        } else {
            $suratKeluar = SuratKeluar::create([
                'nomor_surat' => $nomorSurat,
                'tanggal_surat' => $data['tanggal_surat'],
                'tujuan' => $data['tujuan'],
                'perihal' => $data['perihal'],
                'klasifikasi_id' => $data['klasifikasi_id'],
                'sifat' => $data['sifat'],
                'status' => 'draft',
                'jenis_dokumen' => $pengajuan->jenis_dokumen,
                'lampiran' => $lampiran,
                'user_id' => $request->user()->id,
                'unit_id' => $pengajuan->unit_id,
                'tujuan_unit_id' => $tujuanUnitId,
                ...$letterData,
            ]);
        }

        $suratKeluar->refresh();
        $workflow->record(
            $suratKeluar,
            $actor,
            'buat_dokumen',
            $suratKeluar->wasRecentlyCreated ? null : 'draft',
            'draft',
            'Admin membuat atau memperbarui dokumen surat.',
        );

        if ($pengajuan->status === DocumentWorkflowStateMachine::MENUNGGU_ADMIN) {
            $workflow->transition($pengajuan, 'proses', $actor);
        }

        $pengajuan->setRelation('klasifikasi', $klasifikasi);
        $reviewerRole = $rules->reviewerRole($pengajuan);
        $completionEvent = in_array($reviewerRole, [
            User::ROLE_WAKA_KESISWAAN,
            User::ROLE_WAKA_KURIKULUM,
        ], true) ? 'selesai_buat_waka' : 'selesai_buat';

        $pengajuan->update([
            'surat_keluar_id' => $suratKeluar->id,
            'tujuan_unit_id' => $letterData['tujuan_unit_id'],
            'archived_at' => null,
            'catatan_admin' => $data['catatan_admin'] ?? null,
            'pemeriksa_id' => null,
            'diperiksa_at' => null,
        ]);
        $workflow->transition($pengajuan, $completionEvent, $actor);

        $this->notifyReviewers(
            $pengajuan,
            'Dokumen Menunggu Pemeriksaan',
            'Dokumen "'.$pengajuan->perihal.'" ('.$suratKeluar->nomor_surat.') menunggu pemeriksaan '.$reviewerRole.'.',
            route('pengajuan.show', $pengajuan),
        );

        $pengajuan->pengaju->notify(new AppNotification(
            'Dokumen Sedang Diperiksa',
            'Pengajuan "'.$pengajuan->perihal.'" telah dibuat menjadi surat '.$suratKeluar->nomor_surat.' dan menunggu pemeriksaan pimpinan.',
            route('pengajuan.show', $pengajuan),
        ));

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', 'Dokumen berhasil dibuat dan dikirim untuk pemeriksaan pimpinan.');
    }

    public function review(Request $request, PengajuanSurat $pengajuan): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(app(DocumentWorkflowRules::class)->canReview($actor, $pengajuan), 403, 'Anda bukan pemeriksa yang ditugaskan untuk dokumen ini.');
        abort_unless($pengajuan->canBeReviewed(), 422, 'Pengajuan ini tidak sedang menunggu pemeriksaan.');

        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['setujui', 'revisi', 'tolak'])],
            'catatan_pemeriksa' => ['nullable', 'string', 'max:1000', 'required_if:keputusan,revisi,tolak'],
        ]);

        DB::transaction(function () use ($data, $pengajuan, $actor): void {
            $transition = app(DocumentWorkflowService::class)->transition(
                $pengajuan,
                $data['keputusan'] === 'setujui' ? 'setujui' : $data['keputusan'],
                $actor,
            );
            $pengajuan->update([
                'catatan_pemeriksa' => $data['catatan_pemeriksa'] ?? null,
                'pemeriksa_id' => $actor->id,
                'diperiksa_at' => now(),
            ]);

            if ($transition['state'] === DocumentWorkflowStateMachine::DISETUJUI && $pengajuan->suratKeluar) {
                $suratKeluar = $pengajuan->suratKeluar;
                $isEmploymentDocument = app(DocumentWorkflowRules::class)->isEmploymentDocument($pengajuan);

                if ($isEmploymentDocument && ! $suratKeluar->penerima_user_id) {
                    throw ValidationException::withMessages([
                        'penerima_user_id' => 'Pilih akun Guru/Staf penerima sebelum dokumen disahkan.',
                    ]);
                }

                $oldStatus = $suratKeluar->status;
                $suratKeluar->update([
                    'signed_by' => $actor->id,
                    'signed_at' => now(),
                    'penandatangan_nama' => $actor->name,
                    'penandatangan_jabatan' => $actor->jabatan ?: $actor->roleLabel(),
                ]);
                app(DocumentWorkflowService::class)->record(
                    $suratKeluar,
                    $actor,
                    'tanda_tangan',
                    $oldStatus,
                    $oldStatus,
                    'Pimpinan menyetujui dan menandatangani dokumen.',
                );

                $workflow = app(DocumentWorkflowService::class);
                $workflow->transition($pengajuan, 'kirim', $actor);
                $pengajuan->update(['archived_at' => now()]);
                $suratKeluar->update([
                    'status' => 'dikirim',
                    'archived_at' => now(),
                ]);
                $workflow->record(
                    $suratKeluar,
                    $actor,
                    'kirim',
                    $oldStatus,
                    'dikirim',
                    'Dokumen diterbitkan otomatis setelah disetujui dan ditandatangani Pimpinan.',
                );

                if (! $isEmploymentDocument) {
                    app(InterUnitMailDelivery::class)->deliver($suratKeluar);
                }
            }
        });

        if ($pengajuan->status === DocumentWorkflowStateMachine::SELESAI) {
            if (
                app(DocumentWorkflowRules::class)->isEmploymentDocument($pengajuan)
                && $pengajuan->suratKeluar?->penerima
            ) {
                $pengajuan->suratKeluar->penerima->notify(new AppNotification(
                    'Dokumen Resmi Diterbitkan',
                    'Dokumen "'.$pengajuan->perihal.'" telah disahkan dan tersedia di akun Anda.',
                    route('surat-keluar.show', $pengajuan->suratKeluar),
                ));
            }

            $pengajuan->pengaju->notify(new AppNotification(
                'Pengajuan Selesai',
                'Pengajuan "'.$pengajuan->perihal.'" telah disetujui, ditandatangani, dan diterbitkan.',
                route('pengajuan.show', $pengajuan),
            ));
        } else {
            $pengajuan->pengaju->notify(new AppNotification(
                'Hasil Pemeriksaan Dokumen',
                'Pengajuan "'.$pengajuan->perihal.'" telah diperiksa dengan hasil: '.$pengajuan->statusLabel().'.',
                route('pengajuan.show', $pengajuan),
            ));
        }

        if ($pengajuan->status === DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN) {
            $this->notifyReviewers(
                $pengajuan,
                'Dokumen Menunggu Persetujuan Pimpinan',
                'Pemeriksaan Waka untuk "'.$pengajuan->perihal.'" selesai; dokumen menunggu persetujuan Pimpinan.',
                route('pengajuan.show', $pengajuan),
            );
        } else {
            $this->notifyAdmins(
                $pengajuan,
                'Hasil Pemeriksaan Dokumen',
                'Pengajuan "'.$pengajuan->perihal.'" diperiksa oleh '.$actor->name.': '.$pengajuan->statusLabel().'.',
                route('pengajuan.show', $pengajuan),
            );
        }

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', 'Hasil pemeriksaan berhasil disimpan: '.$pengajuan->statusLabel().'.');
    }

    public function finalize(Request $request, PengajuanSurat $pengajuan): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(app(DocumentWorkflowRules::class)->canManage($actor, $pengajuan), 403, 'Admin unit ini tidak berwenang menerbitkan dokumen.');
        abort_unless($pengajuan->canBeFinalized(), 422, 'Pengajuan belum disetujui pimpinan.');
        $workflow = app(DocumentWorkflowService::class);
        $rules = app(DocumentWorkflowRules::class);
        $suratKeluar = $pengajuan->suratKeluar;
        $isEmploymentDocument = $rules->isEmploymentDocument($pengajuan);

        if ($isEmploymentDocument) {
            abort_unless(
                $suratKeluar?->penerima_user_id,
                422,
                'Pilih akun Guru/Staf penerima sebelum dokumen diterbitkan.',
            );
        }

        DB::transaction(function () use ($pengajuan, $workflow, $actor, $rules, $suratKeluar, $isEmploymentDocument): void {
            $workflow->transition($pengajuan, 'kirim', $actor);
            $pengajuan->update(['archived_at' => now()]);

            if ($suratKeluar) {
                $oldStatus = $suratKeluar->status;
                $suratKeluar->update([
                    'status' => 'dikirim',
                    'archived_at' => now(),
                ]);
                $workflow->record(
                    $suratKeluar,
                    $actor,
                    'kirim',
                    $oldStatus,
                    'dikirim',
                    'Surat diterbitkan setelah seluruh persetujuan selesai.',
                );

                if (! $isEmploymentDocument) {
                    app(InterUnitMailDelivery::class)->deliver($suratKeluar);
                }
            }
        });

        if ($isEmploymentDocument && $suratKeluar?->penerima) {
            $suratKeluar->penerima->notify(new AppNotification(
                'Dokumen Resmi Diterbitkan',
                'Dokumen "'.$pengajuan->perihal.'" telah disahkan dan tersedia di akun Anda.',
                route('surat-keluar.show', $suratKeluar),
            ));
        }

        $pengajuan->pengaju->notify(new AppNotification(
            'Pengajuan Selesai',
            'Pengajuan "'.$pengajuan->perihal.'" telah selesai diproses dan dokumen sudah diterbitkan.',
            route('pengajuan.show', $pengajuan),
        ));

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', 'Pengajuan ditandai selesai dan surat keluar telah diterbitkan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?string $jenisDokumen = null): array
    {
        $isEmploymentDocument = in_array($jenisDokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true);

        return $request->validate([
            'tujuan' => [$isEmploymentDocument ? 'nullable' : 'required', 'string', 'max:255'],
            'tujuan_unit_id' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                'integer',
                Rule::exists('organizational_units', 'id'),
                ...($isEmploymentDocument ? [] : [Rule::notIn([$request->user()->unit_id])]),
            ],
            'perihal' => ['required', 'string', 'max:255'],
            'isi' => ['nullable', 'string'],
            'klasifikasi_id' => [
                'required',
                Rule::exists('klasifikasi_surat', 'id')->where('unit_id', $request->user()->unit_id),
            ],
            'sifat' => ['required', Rule::in(['biasa', 'penting', 'segera'])],
            'jenis_dokumen' => [
                'nullable',
                Rule::in([
                    DocumentWorkflowRules::TYPE_SURAT,
                    DocumentWorkflowRules::TYPE_SK,
                    DocumentWorkflowRules::TYPE_KONTRAK_GURU,
                ]),
            ],
            'template_sk' => [
                $jenisDokumen === DocumentWorkflowRules::TYPE_SK ? 'required' : 'nullable',
                'string',
                Rule::exists('template_surat', 'slug')
                    ->where('jenis_dokumen', DocumentWorkflowRules::TYPE_SK)
                    ->where('is_active', true),
            ],
            'catatan_pengaju' => ['nullable', 'string', 'max:1000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:5120'],
        ]);
    }

    /**
     * @return array{tabs: list<string>, labels: array<string, string>, default: string}
     */
    private function tabConfig(User $user): array
    {
        if ($user->isStaf()) {
            return [
                'tabs' => ['saya'],
                'labels' => ['saya' => 'Pengajuan Saya'],
                'default' => 'saya',
            ];
        }

        if ($user->isPimpinan()) {
            return [
                'tabs' => ['periksa', 'saya'],
                'labels' => ['periksa' => 'Perlu Diperiksa', 'saya' => 'Pengajuan Saya'],
                'default' => 'periksa',
            ];
        }

        if ($user->hasRole(User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)) {
            return [
                'tabs' => ['periksa', 'saya'],
                'labels' => ['periksa' => 'Perlu Diperiksa', 'saya' => 'Pengajuan Saya'],
                'default' => 'periksa',
            ];
        }

        return [
            'tabs' => ['semua', 'draft', 'diajukan', 'diproses', 'menunggu_waka', 'menunggu_pemeriksaan', 'revisi', 'disetujui', 'selesai', 'ditolak'],
            'labels' => [
                'semua' => 'Semua',
                'draft' => 'Draf',
                'diajukan' => 'Diajukan',
                'diproses' => 'Diproses',
                'menunggu_waka' => 'Menunggu Waka',
                'menunggu_pemeriksaan' => 'Menunggu Pemeriksaan',
                'revisi' => 'Revisi',
                'disetujui' => 'Disetujui',
                'selesai' => 'Selesai',
                'ditolak' => 'Ditolak',
            ],
            'default' => 'semua',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function tabCounts(User $user, ?string $jenisDokumen = null): array
    {
        if ($user->isStaf()) {
            return ['saya' => PengajuanSurat::where('pengaju_id', $user->id)->count()];
        }

        if ($user->hasRole(User::ROLE_WAKA_KESISWAAN, User::ROLE_WAKA_KURIKULUM)) {
            $classification = $user->role === User::ROLE_WAKA_KESISWAAN ? 'kesiswaan' : 'kurikulum';

            return [
                'periksa' => PengajuanSurat::where('status', PengajuanSurat::STATUS_MENUNGGU_WAKA)
                    ->whereHas('klasifikasi', fn ($query) => $query->where('nama', 'like', '%'.$classification.'%'))
                    ->count(),
                'saya' => PengajuanSurat::where('pengaju_id', $user->id)->count(),
            ];
        }

        if ($user->isPimpinan()) {
            $query = app(DocumentWorkflowRules::class)->visibleRequests($user);
            $query->when($jenisDokumen, fn ($builder) => $builder->where('jenis_dokumen', $jenisDokumen));

            return [
                'periksa' => (clone $query)->where('status', PengajuanSurat::STATUS_MENUNGGU_PEMERIKSAAN)->count(),
                'saya' => PengajuanSurat::where('pengaju_id', $user->id)->count(),
            ];
        }

        $query = app(DocumentWorkflowRules::class)->visibleRequests($user);
        $query->when($jenisDokumen, fn ($builder) => $builder->where('jenis_dokumen', $jenisDokumen));
        $counts = ['semua' => (clone $query)->count()];

        foreach (['draft', 'diajukan', 'diproses', 'menunggu_waka', 'menunggu_pemeriksaan', 'revisi', 'disetujui', 'selesai', 'ditolak'] as $status) {
            $counts[$status] = (clone $query)->where('status', $status)->count();
        }

        return $counts;
    }

    private function generateNomorPengajuan(): string
    {
        $year = now()->year;
        $sequence = PengajuanSurat::whereYear('created_at', $year)->count() + 1;

        do {
            $nomor = sprintf('PGS/%d/%03d', $year, $sequence);
            $sequence++;
        } while (PengajuanSurat::where('nomor_pengajuan', $nomor)->exists());

        return $nomor;
    }

    private function authorizeView(Request $request, PengajuanSurat $pengajuan): void
    {
        abort_unless(
            app(DocumentWorkflowRules::class)->canView($request->user(), $pengajuan),
            403,
            'Anda tidak memiliki kewenangan untuk melihat pengajuan ini.',
        );
    }

    private function authorizeEmploymentArea(User $user, ?string $jenisDokumen, bool $manage = false): void
    {
        if ($jenisDokumen === null) {
            return;
        }

        abort_unless(in_array($jenisDokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true), 404);
        abort_unless(
            app(DocumentWorkflowRules::class)->isFoundationDocumentManager($user),
            403,
            'Modul SK dan Kontrak Guru hanya dapat diakses Pimpinan dan Admin Yayasan.',
        );

        if ($manage) {
            abort_unless(
                $user->isAdmin(),
                403,
                'Hanya Admin Yayasan yang dapat membuat dan mengelola SK/Kontrak Guru.',
            );
        }
    }

    private function authorizePengaju(Request $request, PengajuanSurat $pengajuan): void
    {
        $user = $request->user();

        abort_unless($this->canEdit($user, $pengajuan),
            403,
            'Anda tidak memiliki kewenangan untuk mengubah pengajuan ini.',
        );
    }

    private function canEdit(User $user, PengajuanSurat $pengajuan): bool
    {
        if ($pengajuan->pengaju_id === $user->id && $pengajuan->isEditable()) {
            return true;
        }

        return app(DocumentWorkflowRules::class)->canManage($user, $pengajuan)
            && in_array($pengajuan->status, [
                DocumentWorkflowStateMachine::DRAFT,
                DocumentWorkflowStateMachine::MENUNGGU_ADMIN,
            ], true);
    }

    private function canDelete(User $user, PengajuanSurat $pengajuan): bool
    {
        return $pengajuan->canBeDeleted()
            && ($pengajuan->pengaju_id === $user->id && $pengajuan->isEditable()
                || app(DocumentWorkflowRules::class)->canManage($user, $pengajuan)
                    && in_array($pengajuan->status, [
                        DocumentWorkflowStateMachine::DRAFT,
                        DocumentWorkflowStateMachine::MENUNGGU_ADMIN,
                    ], true));
    }

    private function classificationsFor(PengajuanSurat $pengajuan, User $user)
    {
        if ($pengajuan->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU) {
            return collect([$this->contractTeacherClassification()]);
        }

        if (
            app(DocumentWorkflowRules::class)->isEmploymentDocument($pengajuan)
            && (int) $user->unit_id !== (int) $pengajuan->unit_id
        ) {
            return KlasifikasiSurat::withoutGlobalScope('organizational_unit')
                ->where('unit_id', $pengajuan->unit_id)
                ->orderBy('kode')
                ->get(['id', 'kode', 'nama']);
        }

        return KlasifikasiSurat::orderBy('kode')->get(['id', 'kode', 'nama']);
    }

    private function contractTeacherClassification(): KlasifikasiSurat
    {
        return KlasifikasiSurat::withoutGlobalScope('organizational_unit')
            ->where('unit_id', OrganizationalUnit::foundationId())
            ->where('kode', 'KG')
            ->firstOrFail();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function jenisDokumenOptions(): array
    {
        return [
            ['value' => DocumentWorkflowRules::TYPE_SURAT, 'label' => 'Surat Umum'],
            ['value' => DocumentWorkflowRules::TYPE_SK, 'label' => 'Surat Keputusan (SK)'],
            ['value' => DocumentWorkflowRules::TYPE_KONTRAK_GURU, 'label' => 'Kontrak Guru'],
        ];
    }

    private function notifyAdmins(PengajuanSurat $pengajuan, string $judul, string $pesan, string $url): void
    {
        app(DocumentWorkflowRules::class)->adminRecipients($pengajuan)
            ->get()
            ->each(fn (User $user) => $user->notify(new AppNotification($judul, $pesan, $url)));
    }

    private function notifyReviewers(PengajuanSurat $pengajuan, string $judul, string $pesan, string $url): void
    {
        app(DocumentWorkflowRules::class)->reviewerRecipients($pengajuan)
            ->get()
            ->each(fn (User $user) => $user->notify(new AppNotification($judul, $pesan, $url)));
    }

    /**
     * @return array<string, mixed>
     */
    private function map(PengajuanSurat $p): array
    {
        return [
            'id' => $p->id,
            'nomor_pengajuan' => $p->nomor_pengajuan,
            'pengaju' => $p->pengaju?->name,
            'tujuan' => $p->tujuan,
            'tujuan_unit' => $p->tujuanUnit?->name,
            'perihal' => $p->perihal,
            'jenis_dokumen' => $p->jenis_dokumen,
            'sifat' => $p->sifat,
            'status' => $p->status,
            'status_label' => $p->statusLabel(),
            'klasifikasi' => $p->klasifikasi?->nama,
            'pemeriksa' => $p->pemeriksa?->name,
            'tanggal' => $p->created_at->format('d M Y'),
        ];
    }
}
