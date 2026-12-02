import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useRef } from 'react';
import { FormField, FormSelect } from '@/components/form-field';
import { errorMessage } from '@/lib/errors';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { KlasifikasiOption } from '@/types';

export interface PengajuanFormData {
    tujuan: string;
    tujuan_unit_id: string | null;
    perihal: string;
    isi: string;
    klasifikasi_id: string;
    sifat: string;
    jenis_dokumen: string;
    catatan_pengaju: string;
    lampiran: File | null;
    status?: string;
}

interface PengajuanFormProps {
    klasifikasi: KlasifikasiOption[];
    jenisDokumen: { value: string; label: string }[];
    unitTujuan: { id: number; name: string }[];
    initial?: Partial<PengajuanFormData>;
    existingLampiran?: { url: string; nama: string } | null;
    submitUrl: string;
    method: 'post' | 'put';
    submitLabel: string;
    requiresUnitTujuan?: boolean;
}

const sifatOptions = [
    { value: 'biasa', label: 'Biasa' },
    { value: 'penting', label: 'Penting' },
    { value: 'segera', label: 'Segera' },
];

export function PengajuanForm({
    klasifikasi,
    jenisDokumen,
    unitTujuan,
    initial,
    existingLampiran,
    submitUrl,
    method,
    submitLabel,
    requiresUnitTujuan = false,
}: PengajuanFormProps) {
    const action = useRef<'draft' | 'ajukan'>('ajukan');
    const { data, setData, post, transform, processing, errors } = useForm<PengajuanFormData>({
        tujuan: initial?.tujuan ?? '',
        tujuan_unit_id: initial?.tujuan_unit_id
            ? String(initial.tujuan_unit_id)
            : requiresUnitTujuan ? '' : 'external',
        perihal: initial?.perihal ?? '',
        isi: initial?.isi ?? '',
        klasifikasi_id: initial?.klasifikasi_id ?? '',
        sifat: initial?.sifat ?? 'biasa',
        jenis_dokumen: initial?.jenis_dokumen ?? 'surat',
        catatan_pengaju: initial?.catatan_pengaju ?? '',
        lampiran: null,
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();

        const transformData = (formData: PengajuanFormData) => ({
            ...formData,
            action: action.current,
            tujuan_unit_id: formData.tujuan_unit_id === 'external' || formData.tujuan_unit_id === ''
                ? null
                : formData.tujuan_unit_id,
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

    return (
        <form onSubmit={submit} className="space-y-4">
            <Card>
                <CardHeader>
                    <CardTitle>Data Pengajuan Dokumen</CardTitle>
                    <CardDescription>
                        {requiresUnitTujuan
                            ? 'Pilih unit penerima. Admin Yayasan akan memilih karyawan dan membuat dokumen untuk diperiksa Pimpinan Yayasan.'
                            : 'Jelaskan dokumen yang dibutuhkan. Admin akan membuat surat resminya dan pimpinan akan memeriksa.'}
                    </CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    {!requiresUnitTujuan && (
                        <FormField label="Tujuan / Penerima" htmlFor="tujuan" required error={errorMessage(errors.tujuan)}>
                            <Input
                                id="tujuan"
                                value={data.tujuan}
                                onChange={(event) => setData('tujuan', event.target.value)}
                                placeholder="cth. Dinas Kesehatan"
                            />
                        </FormField>
                    )}

                    <FormField
                        label="Unit Tujuan"
                        error={errorMessage(errors.tujuan_unit_id)}
                        hint={requiresUnitTujuan
                            ? 'Dokumen akan diteruskan ke Admin unit ini setelah disetujui Pimpinan Yayasan.'
                            : 'Pengajuan tetap diteruskan ke Admin unit Anda. Jika suratnya untuk unit lain, pilih tujuan internal di sini.'}
                    >
                        <FormSelect
                            value={data.tujuan_unit_id ?? 'external'}
                            onChange={(value) => setData('tujuan_unit_id', value)}
                            placeholder="Pilih unit tujuan"
                            options={[
                                ...(!requiresUnitTujuan ? [{ value: 'external', label: 'Instansi luar / tidak ada' }] : []),
                                ...unitTujuan.map((unit) => ({ value: String(unit.id), label: unit.name })),
                            ]}
                        />
                    </FormField>

                    {jenisDokumen.length > 1 && (
                        <FormField
                            label="Jenis Dokumen"
                            error={errorMessage(errors.jenis_dokumen)}
                            hint="Pengajuan jenis ini diproses melalui modul dan alur masing-masing."
                        >
                            <FormSelect
                                value={data.jenis_dokumen}
                                onChange={(value) => setData('jenis_dokumen', value)}
                                placeholder="Pilih jenis dokumen"
                                options={jenisDokumen}
                            />
                        </FormField>
                    )}

                    <FormField label="Klasifikasi" required error={errorMessage(errors.klasifikasi_id)}>
                        <FormSelect
                            value={data.klasifikasi_id}
                            onChange={(value) => setData('klasifikasi_id', value)}
                            placeholder="Pilih klasifikasi"
                            options={klasifikasi.map((item) => ({
                                value: String(item.id),
                                label: `${item.kode} — ${item.nama}`,
                            }))}
                        />
                    </FormField>

                    <FormField label="Perihal" htmlFor="perihal" required error={errorMessage(errors.perihal)} className="space-y-1.5 sm:col-span-2">
                        <Input
                            id="perihal"
                            value={data.perihal}
                            onChange={(event) => setData('perihal', event.target.value)}
                            placeholder="cth. Permohonan Data Statistik"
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

                    <FormField label="Lampiran Pendukung" htmlFor="lampiran" error={errorMessage(errors.lampiran)}>
                        <Input
                            id="lampiran"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx"
                            onChange={(event) => setData('lampiran', event.target.files?.[0] ?? null)}
                        />
                        <p className="text-xs text-muted-foreground">
                            Format: PDF, JPG, PNG, DOC, DOCX, XLS, XLSX. Maks 5 MB.
                            {existingLampiran && (
                                <>
                                    {' '}
                                    Lampiran saat ini:{' '}
                                    <a
                                        href={existingLampiran.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-foreground underline underline-offset-2"
                                    >
                                        {existingLampiran.nama}
                                    </a>
                                    . Pilih file baru untuk menggantinya.
                                </>
                            )}
                        </p>
                    </FormField>

                    <FormField
                        label="Isi / Ringkasan yang Diminta"
                        htmlFor="isi"
                        error={errorMessage(errors.isi)}
                        className="space-y-1.5 sm:col-span-2"
                    >
                        <Textarea
                            id="isi"
                            rows={5}
                            value={data.isi}
                            onChange={(event) => setData('isi', event.target.value)}
                            placeholder="Jelaskan isi atau maksud dokumen yang diajukan (opsional)"
                        />
                    </FormField>

                    <FormField
                        label="Catatan untuk Admin"
                        htmlFor="catatan_pengaju"
                        error={errorMessage(errors.catatan_pengaju)}
                        className="space-y-1.5 sm:col-span-2"
                    >
                        <Textarea
                            id="catatan_pengaju"
                            rows={3}
                            value={data.catatan_pengaju}
                            onChange={(event) => setData('catatan_pengaju', event.target.value)}
                            placeholder="cth. Mohon diterbitkan sebelum tanggal 20 (opsional)"
                        />
                    </FormField>
                </CardContent>
            </Card>

            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={() => window.history.back()}>
                    Batal
                </Button>
                {initial?.status !== 'revisi' && (
                    <Button type="submit" variant="outline" disabled={processing} onClick={() => { action.current = 'draft'; }}>
                        {processing && <Loader2 className="animate-spin" />}
                        Simpan Draft
                    </Button>
                )}
                <Button type="submit" disabled={processing} onClick={() => { action.current = 'ajukan'; }}>
                    {processing && <Loader2 className="animate-spin" />}
                    {initial?.status === 'revisi' ? 'Ajukan Revisi' : submitLabel}
                </Button>
            </div>
        </form>
    );
}
