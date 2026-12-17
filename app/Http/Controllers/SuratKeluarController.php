<?php

namespace App\Http\Controllers;

use App\Models\KlasifikasiSurat;
use App\Models\OrganizationalUnit;
use App\Models\PengajuanSurat;
use App\Models\Pengaturan;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\TemplateSurat;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\DocumentWorkflowRules;
use App\Support\DocumentWorkflowService;
use App\Support\DocumentWorkflowStateMachine;
use App\Support\EmploymentDocumentRecipients;
use App\Support\OutgoingLetterNumber;
use App\Support\StoreUpload;
use App\Support\TemplateContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class SuratKeluarController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['q', 'status', 'klasifikasi_id', 'sifat']);
        $visibleLetters = app(DocumentWorkflowRules::class)->visibleOutgoingLetters($request->user());

        $query = (clone $visibleLetters)->with(['klasifikasi', 'user', 'tujuanUnit'])
            ->when(
                ! $request->filled('status'),
                fn ($q) => $q->whereNull('archived_at'),
            )
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';

                return $q->where(fn ($w) => $w
                    ->where('nomor_surat', 'like', $term)
                    ->orWhere('perihal', 'like', $term)
                    ->orWhere('tujuan', 'like', $term));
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

        return Inertia::render('surat-keluar/index', [
            'surat' => $query->paginate(10)->withQueryString()->through(fn (SuratKeluar $s) => $this->map($s)),
            'filters' => $filters,
            'klasifikasi' => KlasifikasiSurat::orderBy('kode')->get(['id', 'kode', 'nama']),
            'statusCounts' => [
                'semua' => (clone $visibleLetters)->whereNull('archived_at')->count(),
                'draft' => (clone $visibleLetters)->where('status', 'draft')->whereNull('archived_at')->count(),
                'dikirim' => (clone $visibleLetters)->where('status', 'dikirim')->whereNull('archived_at')->count(),
                'diterima' => (clone $visibleLetters)->where('status', 'diterima')->whereNull('archived_at')->count(),
                'diarsipkan' => (clone $visibleLetters)->whereNotNull('archived_at')->count(),
            ],
        ]);
    }

    public function create(Request $request, ?string $jenisDokumen = null): Response
    {
        $unitId = (int) $request->user()->unit_id;
        $isSk = $jenisDokumen === DocumentWorkflowRules::TYPE_SK;
        $isContract = $jenisDokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU;
        $isEmploymentDocument = $isSk || $isContract;
        abort_unless(
            ! $isEmploymentDocument || (
                $request->user()->isAdmin()
                && $unitId === OrganizationalUnit::foundationId()
            ),
            403,
            'SK dan Kontrak Guru hanya dapat dibuat oleh Admin Yayasan.',
        );

        $pengaturan = Pengaturan::current($unitId);
        $signatory = $pengaturan->signatory();
        $classificationCode = $isSk ? 'SK' : ($isContract ? 'KG' : null);
        $klasifikasi = KlasifikasiSurat::query()
            ->when($classificationCode, fn ($query) => $query->where('kode', $classificationCode))
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama']);

        return Inertia::render('surat-keluar/create', [
            'klasifikasi' => $klasifikasi,
            'unitTujuan' => $isEmploymentDocument
                ? OrganizationalUnit::orderBy('name')->get(['id', 'name'])
                : OrganizationalUnit::where('id', '!=', $unitId)->orderBy('name')->get(['id', 'name']),
            'penerimaOptions' => $isEmploymentDocument
                ? app(EmploymentDocumentRecipients::class)->options($isContract)
                : [],
            'templates' => TemplateSurat::options(true, $jenisDokumen ?? DocumentWorkflowRules::TYPE_SURAT),
            'defaults' => [
                'template' => $isSk ? 'sk-dasar' : ($isContract ? 'kontrak-guru-dasar' : 'umum'),
                'tempat_surat' => $pengaturan->kota,
                'tujuan_unit_id' => null,
                'penerima_user_id' => null,
                'klasifikasi_id' => $isEmploymentDocument ? (string) $klasifikasi->firstOrFail()->id : null,
                'penandatangan_nama' => $signatory['nama'],
                'penandatangan_jabatan' => $signatory['jabatan'],
            ],
            'signatory' => $signatory,
            'documentType' => $jenisDokumen ?? DocumentWorkflowRules::TYPE_SURAT,
            'submitUrl' => $isSk
                ? '/sk/dokumen'
                : ($isContract ? '/kontrak-guru/dokumen' : '/surat-keluar'),
            'backUrl' => $isEmploymentDocument ? ($isSk ? '/sk' : '/kontrak-guru') : '/surat-keluar',
        ]);
    }

    public function store(Request $request, ?string $jenisDokumen = null): RedirectResponse
    {
        $jenisDokumen ??= DocumentWorkflowRules::TYPE_SURAT;
        abort_unless(in_array($jenisDokumen, [
            DocumentWorkflowRules::TYPE_SURAT,
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true), 404);
        $isEmploymentDocument = in_array($jenisDokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true);
        $isContract = $jenisDokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU;
        abort_unless(
            ! $isEmploymentDocument
            || (
                $request->user()->isAdmin()
                && (int) $request->user()->unit_id === OrganizationalUnit::foundationId()
            ),
            403,
            'SK dan Kontrak Guru hanya dapat dibuat oleh Admin Yayasan.',
        );
        $data = $this->validated($request, $jenisDokumen);
        $unitId = (int) $request->user()->unit_id;

        if ($isEmploymentDocument) {
            $recipient = User::query()
                ->where('role', User::ROLE_STAF)
                ->findOrFail($data['penerima_user_id']);
            $apiRecipient = app(EmploymentDocumentRecipients::class)
                ->findForAccount($recipient, $isContract);

            if (! $apiRecipient) {
                throw ValidationException::withMessages([
                    'penerima_user_id' => 'Email akun ini tidak cocok dengan data Guru/Staf aktif di MDM.',
                ]);
            }

            if ((int) $data['tujuan_unit_id'] !== (int) $recipient->unit_id) {
                throw ValidationException::withMessages([
                    'tujuan_unit_id' => 'Unit tujuan harus sesuai dengan Guru/Staf penerima.',
                ]);
            }

            $data['tujuan'] = $apiRecipient['name'];
            $data['penerima_user_id'] = $recipient->id;
            $data['penerima_nama'] = $apiRecipient['name'];
            $data['penerima_role'] = $apiRecipient['jabatan'];
            $data['penerima_karyawan_id'] = $apiRecipient['external_id'];
            $data['penerima_nip'] = $apiRecipient['nip'];
        }

        $pengaturan = Pengaturan::current($unitId);

        $data['template'] = ($data['template'] ?? null) ?: 'umum';
        $data['tempat_surat'] = ($data['tempat_surat'] ?? null) ?: $pengaturan->kota;
        $signatory = $pengaturan->signatory();
        $data['penandatangan_nama'] = $signatory['nama'];
        $data['penandatangan_jabatan'] = $signatory['jabatan'];

        $klasifikasi = KlasifikasiSurat::findOrFail($data['klasifikasi_id']);
        $data['nomor_surat'] = app(OutgoingLetterNumber::class)->generate($unitId, $jenisDokumen);
        $data = $this->renderTemplateBody($data, $pengaturan);
        $data['user_id'] = $request->user()->id;
        $data['status'] = 'draft';
        $data['jenis_dokumen'] = $jenisDokumen;
        $data['unit_id'] = $unitId;
        $data['archived_at'] = null;

        unset($data['lampiran']);

        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/surat-keluar');
        }

        [$surat] = DB::transaction(function () use ($data, $request, $jenisDokumen, $unitId): array {
            $surat = SuratKeluar::create($data);
            $pengajuan = PengajuanSurat::create([
                'nomor_pengajuan' => $this->generateNomorPengajuan(),
                'pengaju_id' => $request->user()->id,
                'klasifikasi_id' => $data['klasifikasi_id'],
                'tujuan' => $data['tujuan'],
                'perihal' => $data['perihal'],
                'isi' => $data['isi'],
                'sifat' => $data['sifat'],
                'lampiran' => $data['lampiran'] ?? null,
                'status' => DocumentWorkflowStateMachine::DRAFT,
                'jenis_dokumen' => $jenisDokumen,
                'template_sk' => $jenisDokumen === DocumentWorkflowRules::TYPE_SK ? $data['template'] : null,
                'surat_keluar_id' => $surat->id,
                'tujuan_unit_id' => $data['tujuan_unit_id'] ?? null,
                'unit_id' => $unitId,
            ]);
            app(DocumentWorkflowService::class)->record(
                $pengajuan,
                $request->user(),
                'simpan_draft',
                null,
                DocumentWorkflowStateMachine::DRAFT,
                'Surat keluar disimpan sebagai draf.',
            );
            app(DocumentWorkflowService::class)->record(
                $surat,
                $request->user(),
                'buat_dokumen',
                null,
                'draft',
                'Admin membuat surat dalam status draf.',
            );

            return [$surat, $pengajuan];
        });

        return redirect()->route('surat-keluar.show', $surat)
            ->with('success', match ($jenisDokumen) {
                DocumentWorkflowRules::TYPE_SK => 'Draf SK berhasil dibuat. Ajukan untuk pemeriksaan pimpinan sebelum diterbitkan.',
                DocumentWorkflowRules::TYPE_KONTRAK_GURU => 'Draf Kontrak Guru berhasil dibuat. Ajukan untuk pemeriksaan pimpinan sebelum diterbitkan.',
                default => 'Surat keluar disimpan sebagai draf. Ajukan untuk pemeriksaan sebelum diterbitkan.',
            });
    }

    public function submitForApproval(Request $request, SuratKeluar $surat): RedirectResponse
    {
        $this->authorizeSurat($request, $surat);
        $pengajuan = $surat->pengajuan;

        abort_unless($pengajuan, 422, 'Surat ini belum memiliki data alur persetujuan.');
        abort_unless(
            $pengajuan->status === DocumentWorkflowStateMachine::DRAFT,
            422,
            'Surat ini tidak lagi berada dalam status draf.',
        );

        $rules = app(DocumentWorkflowRules::class);
        $workflow = app(DocumentWorkflowService::class);
        $pengajuan->load('klasifikasi');
        $reviewerRole = $rules->reviewerRole($pengajuan);
        $completionEvent = in_array($reviewerRole, [
            User::ROLE_WAKA_KESISWAAN,
            User::ROLE_WAKA_KURIKULUM,
        ], true) ? 'selesai_buat_waka' : 'selesai_buat';

        DB::transaction(function () use ($pengajuan, $request, $workflow, $completionEvent): void {
            $workflow->transition($pengajuan, 'ajukan', $request->user());
            $pengajuan->update(['diajukan_at' => now()]);
            $workflow->transition($pengajuan, 'proses', $request->user());
            $workflow->transition($pengajuan, $completionEvent, $request->user());
        });

        $rules->reviewerRecipients($pengajuan)->get()
            ->each(fn (User $reviewer) => $reviewer->notify(new AppNotification(
                'Surat Menunggu Pemeriksaan',
                'Surat "'.$surat->perihal.'" menunggu pemeriksaan '.$reviewerRole.'.',
                route('pengajuan.show', $pengajuan),
            )));

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', 'Surat dikirim ke tahap pemeriksaan.');
    }

    public function show(Request $request, SuratKeluar $surat): Response
    {
        abort_unless(
            app(DocumentWorkflowRules::class)->canViewOutgoing($request->user(), $surat),
            403,
            'Anda tidak memiliki kewenangan untuk melihat surat ini.',
        );

        $surat->load(['user', 'signedBy', 'penerima', 'pengajuan.pengaju', 'pengajuan.workflowHistory.actor', 'tujuanUnit']);
        $klasifikasi = in_array($surat->jenis_dokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true)
            ? KlasifikasiSurat::withoutGlobalScope('organizational_unit')->find($surat->klasifikasi_id)
            : $surat->klasifikasi;
        $surat->setRelation('klasifikasi', $klasifikasi);
        $canManage = app(DocumentWorkflowRules::class)->canManageOutgoing($request->user(), $surat);
        $requestWorkflow = $surat->pengajuan;
        $canEdit = $canManage && (
            $requestWorkflow?->status === DocumentWorkflowStateMachine::DRAFT
            || (! $requestWorkflow && $surat->status === 'draft')
        );
        $nomorAgendaTujuan = $surat->tujuan_unit_id
            ? SuratMasuk::withoutGlobalScope('organizational_unit')
                ->where('surat_keluar_id', $surat->id)
                ->value('nomor_agenda')
            : null;

        return Inertia::render('surat-keluar/show', [
            'surat' => [
                'id' => $surat->id,
                'nomor_surat' => $surat->nomor_surat,
                'tanggal_surat' => $surat->tanggal_surat->format('Y-m-d'),
                'tempat_surat' => $surat->tempat_surat,
                'tujuan' => $surat->tujuan,
                'tujuan_unit' => $surat->tujuanUnit?->name,
                'nomor_agenda_tujuan' => $nomorAgendaTujuan,
                'perihal' => $surat->perihal,
                'jumlah_lampiran' => $surat->jumlah_lampiran,
                'isi' => TemplateContent::sanitize((string) $surat->isi),
                'template' => $surat->template,
                'template_label' => $surat->templateLabel(),
                'sifat' => $surat->sifat,
                'status' => $surat->status,
                'status_label' => $surat->statusLabel(),
                'signed_at' => $surat->signed_at?->format('d M Y H:i'),
                'signed_by' => $surat->signedBy?->name,
                'penerima' => $surat->penerima?->name,
                'workflow_state' => $requestWorkflow?->status,
                'workflow_state_label' => $requestWorkflow?->statusLabel(),
                'is_archived' => $surat->isArsip(),
                'can_edit' => $canEdit,
                'can_submit_for_approval' => $canEdit && $requestWorkflow?->status === DocumentWorkflowStateMachine::DRAFT,
                'can_delete' => $canEdit && $nomorAgendaTujuan === null,
                'penandatangan_nama' => $surat->penandatangan_nama,
                'penandatangan_jabatan' => $surat->penandatangan_jabatan,
                'tembusan' => $surat->tembusan,
                'lampiran' => $surat->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'surat_keluar', 'id' => $surat->id]),
                    'nama' => basename($surat->lampiran),
                ] : null,
                'klasifikasi' => $surat->klasifikasi,
                'dicatat_oleh' => $surat->user->name,
                'created_at' => $surat->created_at->format('d M Y H:i'),
                'pengajuan' => $surat->pengajuan ? [
                    'id' => $surat->pengajuan->id,
                    'nomor_pengajuan' => $surat->pengajuan->nomor_pengajuan,
                    'pengaju' => $surat->pengajuan->pengaju?->name,
                    'workflow_history' => $surat->pengajuan->workflowHistory->map(fn ($history) => [
                        'event' => $history->event,
                        'from_state' => $history->from_state,
                        'to_state' => $history->to_state,
                        'output' => $history->output,
                        'actor' => $history->actor?->name ?? 'Sistem',
                        'created_at' => $history->created_at->format('d M Y H:i'),
                    ])->values(),
                ] : null,
            ],
        ]);
    }

    public function cetak(SuratKeluar $surat): View
    {
        abort_unless(
            app(DocumentWorkflowRules::class)->canViewOutgoing(request()->user(), $surat),
            403,
            'Anda tidak memiliki kewenangan untuk mencetak surat ini.',
        );

        $surat->load(['user', 'signedBy', 'pengajuan.pengaju']);
        if (in_array($surat->jenis_dokumen, [
            DocumentWorkflowRules::TYPE_SK,
            DocumentWorkflowRules::TYPE_KONTRAK_GURU,
        ], true)) {
            $surat->setRelation(
                'klasifikasi',
                KlasifikasiSurat::withoutGlobalScope('organizational_unit')->find($surat->klasifikasi_id),
            );
        } else {
            $surat->load('klasifikasi');
        }
        $pengaturan = Pengaturan::current((int) $surat->unit_id);

        return view('surat.cetak', [
            'surat' => $surat,
            'isiHtml' => TemplateContent::sanitize((string) $surat->isi),
            'pengaturan' => $pengaturan,
            'logoUrl' => $pengaturan->logo ? url('/storage/'.$pengaturan->logo) : null,
        ]);
    }

    public function edit(Request $request, SuratKeluar $surat): Response
    {
        $this->authorizeSurat($request, $surat);
        $signatory = Pengaturan::current((int) $surat->unit_id)->signatory();
        $isSk = $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_SK;
        $isContract = $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU;
        $isEmploymentDocument = $isSk || $isContract;
        abort_unless(
            ! $isEmploymentDocument || (
                $request->user()->isAdmin()
                && (int) $request->user()->unit_id === OrganizationalUnit::foundationId()
            ),
            403,
            'SK dan Kontrak Guru hanya dapat dikelola oleh Admin Yayasan.',
        );
        $classificationCode = $isSk ? 'SK' : ($isContract ? 'KG' : null);
        $klasifikasi = KlasifikasiSurat::query()
            ->when($classificationCode, fn ($query) => $query->where('kode', $classificationCode))
            ->orderBy('kode')
            ->get(['id', 'kode', 'nama']);

        return Inertia::render('surat-keluar/edit', [
            'surat' => [
                ...$surat->only([
                    'id',
                    'nomor_surat',
                    'tujuan_unit_id',
                    'tempat_surat',
                    'tujuan',
                    'perihal',
                    'jumlah_lampiran',
                    'template',
                    'sifat',
                    'status',
                    'penandatangan_nama',
                    'penandatangan_jabatan',
                    'tembusan',
                ]),
                'tanggal_surat' => $surat->tanggal_surat->format('Y-m-d'),
                'klasifikasi_id' => $isEmploymentDocument
                    ? (string) $klasifikasi->firstOrFail()->id
                    : $surat->klasifikasi_id,
                'penerima_user_id' => $surat->penerima_user_id
                    ? (string) $surat->penerima_user_id
                    : null,
                'tujuan_unit_id' => $surat->tujuan_unit_id ? (string) $surat->tujuan_unit_id : null,
                'details' => $surat->template_data ?? [],
                'lampiran' => $surat->lampiran ? [
                    'url' => route('documents.attachment', ['jenis' => 'surat_keluar', 'id' => $surat->id]),
                    'nama' => basename($surat->lampiran),
                ] : null,
            ],
            'klasifikasi' => $klasifikasi,
            'unitTujuan' => $isEmploymentDocument
                ? OrganizationalUnit::orderBy('name')->get(['id', 'name'])
                : OrganizationalUnit::where('id', '!=', $request->user()->unit_id)->orderBy('name')->get(['id', 'name']),
            'penerimaOptions' => $isEmploymentDocument
                ? app(EmploymentDocumentRecipients::class)->options($isContract)
                : [],
            'templates' => TemplateSurat::options(false, $surat->jenis_dokumen),
            'signatory' => $signatory,
            'documentType' => $surat->jenis_dokumen,
        ]);
    }

    public function update(Request $request, SuratKeluar $surat): RedirectResponse
    {
        $this->authorizeSurat($request, $surat);

        $data = $this->validated($request, $surat->jenis_dokumen);
        $isSk = $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_SK;
        $isContract = $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU;
        $isEmploymentDocument = $isSk || $isContract;

        if ($isEmploymentDocument) {
            abort_unless(
                $request->user()->isAdmin()
                && (int) $request->user()->unit_id === OrganizationalUnit::foundationId(),
                403,
                'SK dan Kontrak Guru hanya dapat dikelola oleh Admin Yayasan.',
            );
            $recipient = User::query()
                ->where('role', User::ROLE_STAF)
                ->findOrFail($data['penerima_user_id']);
            $apiRecipient = app(EmploymentDocumentRecipients::class)
                ->findForAccount($recipient, $isContract);

            if (! $apiRecipient) {
                throw ValidationException::withMessages([
                    'penerima_user_id' => 'Email akun ini tidak cocok dengan data Guru/Staf aktif di MDM.',
                ]);
            }

            if ((int) $data['tujuan_unit_id'] !== (int) $recipient->unit_id) {
                throw ValidationException::withMessages([
                    'tujuan_unit_id' => 'Unit tujuan harus sesuai dengan Guru/Staf penerima.',
                ]);
            }

            $data['tujuan'] = $apiRecipient['name'];
            $data['penerima_user_id'] = $recipient->id;
            $data['penerima_nama'] = $apiRecipient['name'];
            $data['penerima_role'] = $apiRecipient['jabatan'];
            $data['penerima_karyawan_id'] = $apiRecipient['external_id'];
            $data['penerima_nip'] = $apiRecipient['nip'];
        }
        $requestWorkflow = $surat->pengajuan;
        abort_unless(
            $surat->status === 'draft'
            && (! $requestWorkflow || $requestWorkflow->status === DocumentWorkflowStateMachine::DRAFT),
            422,
            'Surat yang sudah masuk tahap pemeriksaan tidak dapat diedit langsung.',
        );
        $existingDelivery = SuratMasuk::withoutGlobalScope('organizational_unit')
            ->where('surat_keluar_id', $surat->id)
            ->first();

        if ($existingDelivery && (
            (int) ($data['tujuan_unit_id'] ?? 0) !== (int) ($surat->tujuan_unit_id ?? 0)
            || ($data['status'] ?? $surat->status) !== 'dikirim'
        )) {
            throw ValidationException::withMessages([
                'tujuan_unit_id' => 'Surat yang sudah dikirim antarunit tidak dapat diarahkan ulang atau dijadikan draft.',
            ]);
        }

        $pengaturan = Pengaturan::current((int) $surat->unit_id);

        $data['template'] = ($data['template'] ?? null) ?: $surat->template;
        $data['tempat_surat'] = ($data['tempat_surat'] ?? null) ?: $pengaturan->kota;
        $signatory = $pengaturan->signatory();
        $data['penandatangan_nama'] = $signatory['nama'];
        $data['penandatangan_jabatan'] = $signatory['jabatan'];
        $data = $this->renderTemplateBody($data, $pengaturan, $surat);

        unset($data['lampiran']);

        $oldLampiran = $surat->lampiran;
        $lampiranDiganti = $request->hasFile('lampiran');

        if ($request->hasFile('lampiran')) {
            $data['lampiran'] = StoreUpload::document($request->file('lampiran'), 'lampiran/surat-keluar');
        }

        DB::transaction(function () use ($surat, $data, $requestWorkflow): void {
            $surat->update($data);

            if ($requestWorkflow) {
                $requestWorkflow->update([
                    'tujuan' => $surat->tujuan,
                    'tujuan_unit_id' => $surat->tujuan_unit_id,
                    'perihal' => $surat->perihal,
                    'isi' => $surat->isi,
                    'klasifikasi_id' => $surat->klasifikasi_id,
                    'sifat' => $surat->sifat,
                    'lampiran' => $surat->lampiran,
                    'template_sk' => $surat->jenis_dokumen === DocumentWorkflowRules::TYPE_SK
                        ? $surat->template
                        : null,
                ]);
                app(DocumentWorkflowService::class)->record(
                    $requestWorkflow,
                    request()->user(),
                    'ubah_draft',
                    DocumentWorkflowStateMachine::DRAFT,
                    DocumentWorkflowStateMachine::DRAFT,
                    'Admin memperbarui draf surat.',
                );
            }
        });

        if ($lampiranDiganti && $oldLampiran) {
            Storage::disk('documents')->delete($oldLampiran);
        }

        return redirect()->route('surat-keluar.show', $surat)->with('success', 'Surat keluar berhasil diperbarui.');
    }

    public function destroy(Request $request, SuratKeluar $surat): RedirectResponse
    {
        $this->authorizeSurat($request, $surat);
        $requestWorkflow = $surat->pengajuan;
        abort_unless(
            ! $requestWorkflow || $requestWorkflow->status === DocumentWorkflowStateMachine::DRAFT,
            422,
            'Surat yang sudah diajukan untuk pemeriksaan tidak dapat dihapus.',
        );
        abort_if(
            SuratMasuk::withoutGlobalScope('organizational_unit')
                ->where('surat_keluar_id', $surat->id)
                ->exists(),
            422,
            'Surat yang sudah dikirim ke unit lain tidak dapat dihapus.',
        );

        if ($surat->lampiran) {
            Storage::disk('documents')->delete($surat->lampiran);
        }

        if ($requestWorkflow) {
            $requestWorkflow->workflowHistory()->delete();
            $requestWorkflow->delete();
        }

        $surat->delete();

        return redirect()->route('surat-keluar.index')->with('success', 'Surat keluar berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $jenisDokumen = DocumentWorkflowRules::TYPE_SURAT): array
    {
        $isSk = $jenisDokumen === DocumentWorkflowRules::TYPE_SK;
        $isContract = $jenisDokumen === DocumentWorkflowRules::TYPE_KONTRAK_GURU;
        $isEmploymentDocument = $isSk || $isContract;
        $templateRule = Rule::exists('template_surat', 'slug')->where('jenis_dokumen', $jenisDokumen);

        if ($isEmploymentDocument) {
            $templateRule->where('is_active', true);
        }
        $klasifikasiRule = Rule::exists('klasifikasi_surat', 'id')
            ->where('unit_id', $request->user()->unit_id);

        if ($isEmploymentDocument) {
            $klasifikasiRule->where('kode', $isSk ? 'SK' : 'KG');
        }

        return $request->validate([
            'tanggal_surat' => ['required', 'date'],
            'tempat_surat' => ['nullable', 'string', 'max:100'],
            'tujuan' => [$isEmploymentDocument ? 'nullable' : 'required', 'string', 'max:255'],
            'tujuan_unit_id' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                'integer',
                Rule::exists('organizational_units', 'id'),
                ...($isEmploymentDocument
                    ? []
                    : [Rule::notIn([$request->user()->unit_id])]),
            ],
            'perihal' => ['required', 'string', 'max:255'],
            'jumlah_lampiran' => ['nullable', 'string', 'max:50'],
            'template' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                $templateRule,
            ],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'string', 'max:2000'],
            'penerima_user_id' => [
                $isEmploymentDocument ? 'required' : 'nullable',
                'integer',
                Rule::exists('users', 'id')->where('role', User::ROLE_STAF),
            ],
            'klasifikasi_id' => ['required', $klasifikasiRule],
            'sifat' => ['required', Rule::in(['biasa', 'penting', 'segera'])],
            'tembusan' => ['nullable', 'string', 'max:2000'],
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:5120'],
            'details.tanggal_mulai' => $isContract ? ['required', 'date'] : ['nullable'],
            'details.tanggal_berakhir' => $isContract
                ? ['required', 'date', 'after_or_equal:details.tanggal_mulai']
                : ['nullable'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function renderTemplateBody(array $data, Pengaturan $pengaturan, ?SuratKeluar $existing = null): array
    {
        $details = $data['details'] ?? $existing?->template_data ?? [];
        unset($data['details']);

        $details = collect($details)
            ->filter(fn ($value) => is_scalar($value))
            ->map(fn ($value) => (string) $value)
            ->all();
        $templateData = $details;
        foreach (['tanggal_mulai', 'tanggal_berakhir'] as $dateField) {
            if (isset($details[$dateField]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $details[$dateField])) {
                $details[$dateField] = Carbon::parse($details[$dateField])->translatedFormat('d F Y');
            }
        }

        $context = [
            'perihal' => $data['perihal'] ?? '',
            'tujuan' => $data['tujuan'] ?? '',
            'tanggal' => isset($data['tanggal_surat'])
                ? Carbon::parse($data['tanggal_surat'])->translatedFormat('d F Y')
                : '',
            'tempat' => ($data['tempat_surat'] ?? null) ?: $pengaturan->kota,
            ...$details,
            'nomor_surat' => $data['nomor_surat'] ?? $existing?->nomor_surat ?? '',
            'penerima' => $data['penerima_nama'] ?? $data['tujuan'] ?? '',
            'nip' => $data['penerima_nip'] ?? '',
            'jabatan' => $data['penerima_role'] ?? '',
            'unit_tujuan' => isset($data['tujuan_unit_id'])
                ? OrganizationalUnit::find($data['tujuan_unit_id'])?->name ?? ''
                : '',
        ];

        $data['isi'] = TemplateSurat::render($data['template'] ?? 'umum', $context);
        $data['template_data'] = $templateData;

        return $data;
    }

    private function generateNomorPengajuan(): string
    {
        $year = now()->year;
        $sequence = PengajuanSurat::whereYear('created_at', $year)->count() + 1;

        do {
            $nomor = sprintf('PGS/%d/%03d', $year, $sequence++);
        } while (PengajuanSurat::where('nomor_pengajuan', $nomor)->exists());

        return $nomor;
    }

    private function authorizeSurat(Request $request, SuratKeluar $surat): void
    {
        abort_unless(
            app(DocumentWorkflowRules::class)->canManageOutgoing($request->user(), $surat),
            403,
            'Admin unit ini tidak berwenang mengubah surat tersebut.',
        );
    }

    private function map(SuratKeluar $s): array
    {
        return [
            'id' => $s->id,
            'nomor_surat' => $s->nomor_surat,
            'tanggal_surat' => $s->tanggal_surat->format('d M Y'),
            'tujuan' => $s->tujuan,
            'tujuan_unit' => $s->tujuanUnit?->name,
            'can_delete' => ! ($s->status === 'dikirim' && $s->tujuan_unit_id !== null),
            'perihal' => $s->perihal,
            'sifat' => $s->sifat,
            'status' => $s->status,
            'status_label' => $s->statusLabel(),
            'klasifikasi' => $s->klasifikasi?->nama,
            'dicatat_oleh' => $s->user?->name,
        ];
    }
}
