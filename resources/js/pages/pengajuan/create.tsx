import { Head, Link } from '@inertiajs/react';
import { AppShell } from '@/components/app-shell';
import { PageHeader } from '@/components/page-header';
import { PengajuanForm } from '@/components/forms/pengajuan-form';
import { Button } from '@/components/ui/button';
import type { SuratTemplate } from '@/lib/surat-templates';
import type { KlasifikasiOption } from '@/types';

export default function PengajuanCreate({
    klasifikasi,
    skTemplates,
    jenisDokumen,
    unitTujuan,
    jenisDokumenDefault,
    requiresUnitTujuan,
}: {
    klasifikasi: KlasifikasiOption[];
    skTemplates: SuratTemplate[];
    jenisDokumen: { value: string; label: string }[];
    unitTujuan: { id: number; name: string }[];
    jenisDokumenDefault: string;
    requiresUnitTujuan: boolean;
}) {
    const documentLabel = jenisDokumen.find((item) => item.value === jenisDokumenDefault)?.label ?? 'Dokumen';

    return (
        <AppShell title={requiresUnitTujuan ? `Buat ${documentLabel}` : 'Ajukan Dokumen'}>
            <Head title={requiresUnitTujuan ? `Buat ${documentLabel}` : 'Ajukan Dokumen'} />

            <PageHeader
                title={requiresUnitTujuan ? `Buat ${documentLabel}` : 'Ajukan Dokumen'}
                description={requiresUnitTujuan
                    ? 'Pilih unit tujuan dan jelaskan dokumen yang diperlukan.'
                    : 'Ajukan dokumen untuk diproses sesuai alur persetujuan.'}
            >
                <Button asChild variant="outline" size="sm">
                    <Link href={requiresUnitTujuan ? `/${jenisDokumenDefault === 'sk' ? 'sk' : 'kontrak-guru'}` : '/pengajuan'}>Kembali</Link>
                </Button>
            </PageHeader>

            <PengajuanForm
                klasifikasi={klasifikasi}
                skTemplates={skTemplates}
                jenisDokumen={jenisDokumen}
                unitTujuan={unitTujuan}
                initial={{
                    jenis_dokumen: jenisDokumenDefault,
                    klasifikasi_id: jenisDokumenDefault === 'kontrak_guru' ? String(klasifikasi[0]?.id ?? '') : '',
                }}
                requiresUnitTujuan={requiresUnitTujuan}
                submitUrl={requiresUnitTujuan ? `/${jenisDokumenDefault === 'sk' ? 'sk' : 'kontrak-guru'}` : '/pengajuan'}
                method="post"
                submitLabel={requiresUnitTujuan ? 'Kirim ke Admin Yayasan' : 'Ajukan Dokumen'}
            />
        </AppShell>
    );
}
