import { Head, Link } from '@inertiajs/react';
import { AppShell } from '@/components/app-shell';
import { PageHeader } from '@/components/page-header';
import { PengajuanForm, type PengajuanFormData } from '@/components/forms/pengajuan-form';
import { Button } from '@/components/ui/button';
import type { SuratTemplate } from '@/lib/surat-templates';
import type { KlasifikasiOption } from '@/types';

interface PengajuanEditProps {
    pengajuan: PengajuanFormData & {
        id: number;
        nomor_pengajuan: string;
        lampiran: { url: string; nama: string } | null;
    };
    klasifikasi: KlasifikasiOption[];
    skTemplates: SuratTemplate[];
    jenisDokumen: { value: string; label: string }[];
    unitTujuan: { id: number; name: string }[];
    requiresUnitTujuan: boolean;
}

export default function PengajuanEdit({
    pengajuan,
    klasifikasi,
    skTemplates,
    jenisDokumen,
    unitTujuan,
    requiresUnitTujuan,
}: PengajuanEditProps) {
    const title = requiresUnitTujuan
        ? pengajuan.jenis_dokumen === 'sk' ? 'Edit SK' : 'Edit Kontrak Guru'
        : 'Edit Pengajuan';

    return (
        <AppShell title={title}>
            <Head title={title} />

            <PageHeader
                title={title}
                description={`Perbarui pengajuan ${pengajuan.nomor_pengajuan}.`}
            >
                <Button asChild variant="outline" size="sm">
                    <Link href={`/pengajuan/${pengajuan.id}`}>Kembali</Link>
                </Button>
            </PageHeader>

            <PengajuanForm
                klasifikasi={klasifikasi}
                skTemplates={skTemplates}
                jenisDokumen={jenisDokumen}
                unitTujuan={unitTujuan}
                requiresUnitTujuan={requiresUnitTujuan}
                initial={pengajuan}
                existingLampiran={pengajuan.lampiran}
                submitUrl={`/pengajuan/${pengajuan.id}`}
                method="put"
                submitLabel="Ajukan Dokumen"
            />
        </AppShell>
    );
}
