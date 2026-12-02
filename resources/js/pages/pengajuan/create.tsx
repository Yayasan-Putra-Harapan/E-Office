import { Head, Link } from '@inertiajs/react';
import { AppShell } from '@/components/app-shell';
import { PageHeader } from '@/components/page-header';
import { PengajuanForm } from '@/components/forms/pengajuan-form';
import { Button } from '@/components/ui/button';
import type { KlasifikasiOption } from '@/types';

export default function PengajuanCreate({
    klasifikasi,
    jenisDokumen,
    unitTujuan,
    jenisDokumenDefault,
    requiresUnitTujuan,
}: {
    klasifikasi: KlasifikasiOption[];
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
                    ? 'Catat kebutuhan dokumen untuk unit tujuan. Admin Yayasan akan menyusun dokumen dan mengirimkannya untuk persetujuan.'
                    : 'Isi kebutuhan dokumen. Pengajuan akan diproses admin lalu diperiksa pimpinan.'}
            >
                <Button asChild variant="outline" size="sm">
                    <Link href={requiresUnitTujuan ? `/${jenisDokumenDefault === 'sk' ? 'sk' : 'kontrak-guru'}` : '/pengajuan'}>Kembali</Link>
                </Button>
            </PageHeader>

            <PengajuanForm
                klasifikasi={klasifikasi}
                jenisDokumen={jenisDokumen}
                unitTujuan={unitTujuan}
                initial={{ jenis_dokumen: jenisDokumenDefault }}
                requiresUnitTujuan={requiresUnitTujuan}
                submitUrl={requiresUnitTujuan ? `/${jenisDokumenDefault === 'sk' ? 'sk' : 'kontrak-guru'}` : '/pengajuan'}
                method="post"
                submitLabel={requiresUnitTujuan ? 'Kirim ke Admin Yayasan' : 'Ajukan Dokumen'}
            />
        </AppShell>
    );
}
