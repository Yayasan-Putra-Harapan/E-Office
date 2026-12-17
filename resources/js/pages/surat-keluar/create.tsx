import { Head, Link } from '@inertiajs/react';
import { AppShell } from '@/components/app-shell';
import { PageHeader } from '@/components/page-header';
import { SuratKeluarForm, type SuratKeluarFormData } from '@/components/forms/surat-keluar-form';
import { Button } from '@/components/ui/button';
import type { SuratTemplate } from '@/lib/surat-templates';
import type { KlasifikasiOption } from '@/types';

interface SuratKeluarCreateProps {
    klasifikasi: KlasifikasiOption[];
    unitTujuan: { id: number; name: string }[];
    templates: SuratTemplate[];
    penerimaOptions: { id: number; name: string; unit_id: number; unit_name: string | null }[];
    defaults: Partial<SuratKeluarFormData>;
    signatory: { nama: string; jabatan: string; nip: string | null };
    documentType: string;
    submitUrl: string;
    backUrl: string;
}

export default function SuratKeluarCreate({
    klasifikasi,
    unitTujuan,
    templates,
    penerimaOptions,
    defaults,
    signatory,
    documentType,
    submitUrl,
    backUrl,
}: SuratKeluarCreateProps) {
    const isSk = documentType === 'sk';
    const isContract = documentType === 'kontrak_guru';
    const title = isSk ? 'Buat SK' : isContract ? 'Buat Kontrak Guru' : 'Buat Surat Keluar';

    return (
        <AppShell title={title}>
            <Head title={title} />

            <PageHeader
                title={title}
                description={isSk
                    ? 'Lengkapi isi keputusan, lalu ajukan draf untuk persetujuan pimpinan.'
                    : isContract
                      ? 'Pilih penerima dan lengkapi masa berlaku kontrak.'
                      : 'Pilih template dan lengkapi detail surat.'}
            >
                <Button asChild variant="outline" size="sm">
                    <Link href={backUrl}>Kembali</Link>
                </Button>
            </PageHeader>

            <SuratKeluarForm
                klasifikasi={klasifikasi}
                unitTujuan={unitTujuan}
                templates={templates}
                penerimaOptions={penerimaOptions}
                signatory={signatory}
                initial={defaults}
                documentType={documentType}
                submitUrl={submitUrl}
                method="post"
                submitLabel={isSk ? 'Simpan Draf SK' : isContract ? 'Simpan Draf Kontrak Guru' : 'Simpan Surat'}
            />
        </AppShell>
    );
}
