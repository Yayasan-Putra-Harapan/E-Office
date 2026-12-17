import { useForm } from '@inertiajs/react';
import { FileText, Loader2, Wand2 } from 'lucide-react';
import { FormField, FormSelect } from '@/components/form-field';
import { errorMessage } from '@/lib/errors';
import {
    buildTemplateBody,
    formatTanggalIndo,
    getTemplateFields,
    humanizeTemplateField,
    type SuratTemplate,
} from '@/lib/surat-templates';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { KlasifikasiOption } from '@/types';

export interface SuratKeluarFormData {
    tanggal_surat: string;
    tempat_surat: string;
    tujuan: string;
    tujuan_unit_id: string | null;
    perihal: string;
    jumlah_lampiran: string;
    template: string;
    details: Record<string, string>;
    penerima_user_id: string | null;
    klasifikasi_id: string;
    sifat: string;
    status?: string;
    penandatangan_nama: string;
    penandatangan_jabatan: string;
    tembusan: string;
    lampiran: File | null;
}

interface SuratKeluarFormProps {
    klasifikasi: KlasifikasiOption[];
    unitTujuan: { id: number; name: string }[];
    templates: SuratTemplate[];
    penerimaOptions?: { id: number; name: string; unit_id: number; unit_name: string | null }[];
    signatory?: { nama: string; jabatan: string; nip: string | null };
    initial?: Partial<SuratKeluarFormData>;
    existingLampiran?: { url: string; nama: string } | null;
    submitUrl: string;
    method: 'post' | 'put';
    submitLabel: string;
    documentType?: string;
}

const sifatOptions = [
    { value: 'biasa', label: 'Biasa' },
    { value: 'penting', label: 'Penting' },
    { value: 'segera', label: 'Segera' },
];

export function SuratKeluarForm({
    klasifikasi,
    unitTujuan,
    templates,
    penerimaOptions = [],
    signatory,
    initial,
    existingLampiran,
    submitUrl,
    method,
    submitLabel,
    documentType = 'surat',
}: SuratKeluarFormProps) {
    const alreadyDelivered = initial?.status === 'dikirim' && Boolean(initial.tujuan_unit_id);
    const isSk = documentType === 'sk';
    const isContract = documentType === 'kontrak_guru';
    const isEmploymentDocument = isSk || isContract;
    const { data, setData, post, transform, processing, errors } = useForm<SuratKeluarFormData>({
        tanggal_surat: initial?.tanggal_surat ?? new Date().toISOString().slice(0, 10),
        tempat_surat: initial?.tempat_surat ?? '',
        tujuan: initial?.tujuan ?? '',
        tujuan_unit_id: initial?.tujuan_unit_id ? String(initial.tujuan_unit_id) : 'external',
        perihal: initial?.perihal ?? '',
        jumlah_lampiran: initial?.jumlah_lampiran ?? '',
        template: initial?.template ?? 'umum',
        details: initial?.details ?? {},
        penerima_user_id: initial?.penerima_user_id ?? '',
        klasifikasi_id: initial?.klasifikasi_id ?? '',
        sifat: initial?.sifat ?? 'biasa',
        penandatangan_nama: initial?.penandatangan_nama ?? '',
        penandatangan_jabatan: initial?.penandatangan_jabatan ?? '',
        tembusan: initial?.tembusan ?? '',
        lampiran: null,
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();

        const transformData = (formData: SuratKeluarFormData) => ({
            ...formData,
            tujuan_unit_id: formData.tujuan_unit_id === 'external' ? null : formData.tujuan_unit_id,
        });
        const options = { forceFormData: true as const };

        if (method === 'post') {
            transform(transformData);
            post(submitUrl, options);
        } else {
            transform((formData) => ({ ...transformData(formData), _method: 'put' }));
            post(submitUrl, options);
        }
    }

    const selectedTemplate = templates.find((template) => template.value === data.template) ?? templates[0];
    const templateFields = getTemplateFields(selectedTemplate);
    const formFields = isContract
        ? [...new Set([...templateFields, 'tanggal_mulai', 'tanggal_berakhir'])]
        : templateFields;
    const preview = buildTemplateBody(
        data.template,
        {
            perihal: data.perihal,
            tujuan: data.tujuan,
            tanggal: formatTanggalIndo(data.tanggal_surat),
            tempat: data.tempat_surat,
            ...data.details,
            tanggal_mulai: formatTanggalIndo(data.details.tanggal_mulai ?? ''),
            tanggal_berakhir: formatTanggalIndo(data.details.tanggal_berakhir ?? ''),
            unit_tujuan: unitTujuan.find((unit) => String(unit.id) === data.tujuan_unit_id)?.name ?? '',
        },
        templates,
    );

    function applyTemplate(value: string) {
        setData('template', value);
    }

    function setDetail(key: string, value: string) {
        setData('details', { ...data.details, [key]: value });
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            <Card>
                <CardHeader className="border-b bg-muted/20">
                    <CardTitle>{isSk ? 'Susun SK' : isContract ? 'Susun Kontrak Guru' : 'Susun Surat'}</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label={isSk ? 'Template SK' : isContract ? 'Template Kontrak Guru' : 'Template Surat'}
                        error={errorMessage(errors.template)}
                        hint="Field isi mengikuti template yang dipilih."
                        className="space-y-1.5 sm:col-span-2"
                    >
                        <FormSelect
                            value={data.template}
                            onChange={applyTemplate}
                            placeholder="Pilih template"
                            options={templates.map((template) => ({
                                value: template.value,
                                label: template.label,
                            }))}
                        />
                    </FormField>

                    <FormField label="Tanggal Surat" htmlFor="tanggal_surat" required error={errorMessage(errors.tanggal_surat)}>
                        <Input
                            id="tanggal_surat"
                            type="date"
                            value={data.tanggal_surat}
                            onChange={(event) => setData('tanggal_surat', event.target.value)}
                        />
                    </FormField>

                    <FormField
                        label="Tempat Surat"
                        htmlFor="tempat_surat"
                        error={errorMessage(errors.tempat_surat)}
                        hint="Kosongkan untuk memakai kota dari pengaturan."
                    >
                        <Input
                            id="tempat_surat"
                            value={data.tempat_surat}
                            onChange={(event) => setData('tempat_surat', event.target.value)}
                            placeholder="cth. Bandung"
                        />
                    </FormField>

                    {!isEmploymentDocument && (
                        <FormField label="Tujuan" htmlFor="tujuan" required error={errorMessage(errors.tujuan)}>
                            <Input
                                id="tujuan"
                                value={data.tujuan}
                                onChange={(event) => setData('tujuan', event.target.value)}
                                placeholder="cth. Dinas Kesehatan"
                            />
                        </FormField>
                    )}

                    {isEmploymentDocument && (
                        <FormField
                            label="Guru/Staf Penerima"
                            required
                            error={errorMessage(errors.penerima_user_id)}
                            hint={`Penerima MDM dicocokkan melalui email akun lokal. Salinan ${isSk ? 'SK' : 'kontrak'} tersedia setelah disahkan.`}
                        >
                            <FormSelect
                                value={data.penerima_user_id ?? ''}
                                onChange={(value) => {
                                    const recipient = penerimaOptions.find((item) => String(item.id) === value);
                                    setData('penerima_user_id', value);
                                    setData('tujuan_unit_id', recipient ? String(recipient.unit_id) : 'external');
                                    setData('tujuan', recipient?.name ?? '');
                                }}
                                placeholder="Pilih akun Guru/Staf"
                                options={penerimaOptions.map((recipient) => ({
                                    value: String(recipient.id),
                                    label: `${recipient.unit_name ?? 'Unit'} — ${recipient.name}`,
                                }))}
                            />
                        </FormField>
                    )}

                    {!isEmploymentDocument && (
                        <FormField
                            label="Unit Tujuan"
                            error={errorMessage(errors.tujuan_unit_id)}
                            hint={data.tujuan_unit_id !== 'external' && alreadyDelivered
                            ? 'Surat masuk ke unit tujuan saat dikirim.'
                            : 'Pilih unit internal atau tujuan luar.'}
                        >
                            <FormSelect
                                value={data.tujuan_unit_id ?? 'external'}
                                onChange={(value) => setData('tujuan_unit_id', value)}
                                placeholder="Pilih unit tujuan"
                                disabled={alreadyDelivered}
                                options={[
                                    { value: 'external', label: 'Instansi luar / tidak ada' },
                                    ...unitTujuan.map((unit) => ({ value: String(unit.id), label: unit.name })),
                                ]}
                            />
                        </FormField>
                    )}

                    <FormField label="Perihal" htmlFor="perihal" required error={errorMessage(errors.perihal)}>
                        <Input
                            id="perihal"
                            value={data.perihal}
                            onChange={(event) => setData('perihal', event.target.value)}
                            placeholder="cth. Permohonan Data Statistik"
                        />
                    </FormField>

                    <FormField
                        label={isContract ? 'Klasifikasi Arsip' : 'Klasifikasi'}
                        required
                        error={errorMessage(errors.klasifikasi_id)}
                    >
                        <FormSelect
                            value={data.klasifikasi_id}
                            onChange={(value) => setData('klasifikasi_id', value)}
                            placeholder={isEmploymentDocument ? (isSk ? 'SK' : 'Kontrak Guru') : 'Pilih klasifikasi'}
                            disabled={isEmploymentDocument}
                            options={klasifikasi.map((item) => ({
                                value: String(item.id),
                                label: isEmploymentDocument
                                    ? (isSk ? 'SK' : 'Kontrak Guru')
                                    : `${item.kode} — ${item.nama}`,
                            }))}
                        />
                    </FormField>

                    <FormField label="Sifat Surat" required error={errorMessage(errors.sifat)}>
                        <FormSelect
                            value={data.sifat}
                            onChange={(value) => setData('sifat', value)}
                            placeholder="Pilih sifat"
                            options={sifatOptions}
                        />
                    </FormField>

                    <FormField
                        label="Jumlah Lampiran"
                        htmlFor="jumlah_lampiran"
                        error={errorMessage(errors.jumlah_lampiran)}
                    >
                        <Input
                            id="jumlah_lampiran"
                            value={data.jumlah_lampiran}
                            onChange={(event) => setData('jumlah_lampiran', event.target.value)}
                            placeholder="1 (satu) berkas"
                        />
                    </FormField>

                    {isContract && (
                        <p className="text-xs text-muted-foreground sm:col-span-2">
                            Tanggal mulai dan akhir masa berlaku wajib diisi.
                        </p>
                    )}

                    {formFields.map((key) => {
                        const requiredContractDate = isContract && ['tanggal_mulai', 'tanggal_berakhir'].includes(key);

                        return (
                            <FormField
                                key={key}
                                label={humanizeTemplateField(key)}
                                htmlFor={`detail_${key}`}
                                error={errorMessage(errors[`details.${key}`])}
                                required={requiredContractDate}
                            >
                                <Input
                                    id={`detail_${key}`}
                                    type={requiredContractDate ? 'date' : 'text'}
                                    value={data.details[key] ?? ''}
                                    onChange={(event) => setDetail(key, event.target.value)}
                                    placeholder={humanizeTemplateField(key)}
                                    required={requiredContractDate}
                                />
                            </FormField>
                        );
                    })}

                    <FormField
                        label="Pratinjau Isi Surat"
                        hint="Dibuat dari template dan detail surat."
                        className="space-y-1.5 sm:col-span-2"
                    >
                        <div className="min-h-40 rounded-lg border bg-muted/30 p-4 font-serif text-sm leading-relaxed [&_ol]:my-2 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:my-2 [&_ul]:my-2 [&_ul]:list-disc [&_ul]:pl-6">
                            {preview ? (
                                <div dangerouslySetInnerHTML={{ __html: preview }} />
                            ) : (
                                'Pilih template untuk melihat pratinjau isi surat.'
                            )}
                        </div>
                    </FormField>

                    <FormField label="Lampiran Berkas" htmlFor="lampiran" error={errorMessage(errors.lampiran)} className="space-y-1.5 sm:col-span-2">
                        <Input
                            id="lampiran"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx"
                            onChange={(event) => setData('lampiran', event.target.files?.[0] ?? null)}
                        />
                        <p className="text-xs text-muted-foreground">
                            PDF, JPG, PNG, DOC, DOCX, XLS, XLSX · maks. 5 MB.
                            {existingLampiran && (
                                <>
                                    {' '}
                                    Lampiran: {' '}
                                    <a
                                        href={existingLampiran.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-foreground underline underline-offset-2"
                                    >
                                        {existingLampiran.nama}
                                    </a>
                                    . Pilih file baru untuk mengganti.
                                </>
                            )}
                        </p>
                    </FormField>
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="border-b bg-muted/20">
                    <CardTitle>Tanda Tangan & Tembusan</CardTitle>
                    <CardDescription>Penandatangan mengikuti pimpinan unit.</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Nama Penandatangan"
                        htmlFor="penandatangan_nama"
                    >
                        <Input
                            id="penandatangan_nama"
                            value={signatory?.nama ?? data.penandatangan_nama}
                            readOnly
                        />
                    </FormField>

                    <FormField
                        label="Jabatan Penandatangan"
                        htmlFor="penandatangan_jabatan"
                    >
                        <Input
                            id="penandatangan_jabatan"
                            value={signatory?.jabatan ?? data.penandatangan_jabatan}
                            readOnly
                        />
                    </FormField>

                    <FormField label="NIP Penandatangan">
                        <Input value={signatory?.nip ?? ''} readOnly placeholder="Belum diatur" />
                    </FormField>

                    <FormField
                        label="Tembusan"
                        htmlFor="tembusan"
                        error={errorMessage(errors.tembusan)}
                        hint="Satu penerima per baris (opsional)."
                        className="space-y-1.5 sm:col-span-2"
                    >
                        <Textarea
                            id="tembusan"
                            rows={3}
                            value={data.tembusan}
                            onChange={(event) => setData('tembusan', event.target.value)}
                            placeholder={'1. Arsip\n2. ...'}
                        />
                    </FormField>
                </CardContent>
            </Card>

            <div className="rounded-lg border bg-muted/40 p-4 text-sm text-muted-foreground">
                <div className="flex items-start gap-2">
                    <FileText className="mt-0.5 size-4 shrink-0" />
                    <p>Cetak atau simpan sebagai PDF dari halaman detail surat.</p>
                </div>
            </div>

            <div className="flex flex-col gap-2 sm:flex-row sm:justify-end">
                <Button className="w-full sm:w-auto" type="button" variant="outline" onClick={() => window.history.back()}>
                    Batal
                </Button>
                <Button className="w-full sm:w-auto" type="submit" disabled={processing}>
                    {processing ? <Loader2 className="animate-spin" /> : <Wand2 />}
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}
