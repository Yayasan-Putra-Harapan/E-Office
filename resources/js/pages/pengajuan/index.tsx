import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, Eye, FilePlus2, Pencil, Plus, Trash2 } from 'lucide-react';
import { AppShell } from '@/components/app-shell';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { EmptyState } from '@/components/empty-state';
import { FilterSelect } from '@/components/filter-select';
import { PageHeader } from '@/components/page-header';
import { PaginationLinks } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { SifatBadge, StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { applyFilter } from '@/lib/filter';
import type { Paginated, PengajuanRow } from '@/types';

interface PengajuanIndexProps {
    pengajuan: Paginated<PengajuanRow>;
    filters: {
        q?: string;
        tab?: string;
    };
    tabs: string[];
    tabLabels: Record<string, string>;
    tab: string;
    tabCounts: Record<string, number>;
    role: 'admin' | 'pimpinan' | 'staf' | 'waka_kesiswaan' | 'waka_kurikulum';
    jenisDokumenView: string | null;
    indexUrl: string;
    createUrl: string;
}

const descriptions: Record<string, string> = {
    staf: 'Ajukan kebutuhan dokumen Anda dan pantau proses pembuatannya.',
    pimpinan: 'Periksa dokumen yang diajukan serta kelola pengajuan Anda sendiri.',
    waka_kesiswaan: 'Periksa dokumen kategori kesiswaan dan pantau pengajuan Anda sendiri.',
    waka_kurikulum: 'Periksa dokumen kategori kurikulum dan pantau pengajuan Anda sendiri.',
    admin: 'Proses pengajuan dokumen menjadi surat resmi yang siap diperiksa pimpinan.',
};

export default function PengajuanIndex({
    pengajuan,
    filters,
    tabs,
    tabLabels,
    tab,
    tabCounts,
    role,
    jenisDokumenView,
    indexUrl,
    createUrl,
}: PengajuanIndexProps) {
    const [deleting, setDeleting] = useState<PengajuanRow | null>(null);
    const [processing, setProcessing] = useState(false);
    const title = jenisDokumenView === 'sk'
        ? 'Surat Keputusan (SK)'
        : jenisDokumenView === 'kontrak_guru' ? 'Kontrak Guru' : 'Pengajuan Dokumen';
    const description = jenisDokumenView
        ? `Kelola alur ${title} yang dibuat Admin Yayasan dan disetujui Pimpinan Yayasan.`
        : descriptions[role];
    const emptyTitle = jenisDokumenView === 'sk'
        ? 'Belum ada pengajuan SK'
        : jenisDokumenView === 'kontrak_guru'
          ? 'Belum ada pengajuan Kontrak Guru'
          : 'Belum ada pengajuan dokumen';
    const emptyDescription = jenisDokumenView
        ? `Pengajuan ${jenisDokumenView === 'sk' ? 'SK' : 'Kontrak Guru'} yang masuk akan tampil di sini.`
        : 'Pengajuan yang masuk akan tampil di sini.';

    function handleDelete() {
        if (!deleting) return;

        setProcessing(true);
        router.delete(`/pengajuan/${deleting.id}`, {
            onFinish: () => {
                setProcessing(false);
                setDeleting(null);
            },
        });
    }

    return (
        <AppShell title={title}>
            <Head title={title} />

            <PageHeader title={title} description={description}>
                {(!jenisDokumenView || role === 'admin') && (
                    <Button asChild>
                        <Link href={createUrl}>
                            <Plus />
                            {jenisDokumenView ? `Buat ${jenisDokumenView === 'sk' ? 'SK' : 'Kontrak Guru'}` : 'Ajukan Dokumen'}
                        </Link>
                    </Button>
                )}
            </PageHeader>

            <div className="flex flex-wrap items-center gap-2">
                <FilterSelect
                    value={tab}
                    onChange={(value) => applyFilter(indexUrl, { ...filters, tab: value })}
                    placeholder="Filter pengajuan"
                    options={tabs.map((item) => ({
                        value: item,
                        label: `${tabLabels[item] ?? item} (${tabCounts[item] ?? 0})`,
                    }))}
                />
                <SearchInput
                    value={filters.q ?? ''}
                    onSubmit={(value) => applyFilter(indexUrl, { ...filters, q: value, tab })}
                    placeholder="Cari nomor, perihal, tujuan, pengaju..."
                />
                {filters.q && (
                    <Button variant="ghost" size="sm" onClick={() => router.get(indexUrl, { tab })}>
                        Reset Pencarian
                    </Button>
                )}
            </div>

            <Card>
                <CardContent className="p-0">
                    {pengajuan.data.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={FilePlus2}
                                title={emptyTitle}
                                description={emptyDescription}
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nomor Pengajuan</TableHead>
                                        <TableHead>Perihal</TableHead>
                                        <TableHead className="hidden md:table-cell">Pengaju</TableHead>
                                        <TableHead className="hidden lg:table-cell">Tujuan</TableHead>
                                        <TableHead className="hidden lg:table-cell">Klasifikasi</TableHead>
                                        <TableHead>Sifat</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="hidden xl:table-cell">Tanggal</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pengajuan.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell>
                                                <Link href={`/pengajuan/${row.id}`} className="font-medium hover:underline">
                                                    {row.nomor_pengajuan}
                                                </Link>
                                            </TableCell>
                                            <TableCell className="max-w-56">
                                                <p className="truncate">{row.perihal}</p>
                                            </TableCell>
                                            <TableCell className="hidden md:table-cell">{row.pengaju ?? '-'}</TableCell>
                                            <TableCell className="hidden max-w-40 truncate lg:table-cell">
                                                {row.tujuan}
                                            </TableCell>
                                            <TableCell className="hidden lg:table-cell">{row.klasifikasi ?? '-'}</TableCell>
                                            <TableCell>
                                                <SifatBadge sifat={row.sifat} />
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge status={row.status} label={row.status_label} />
                                            </TableCell>
                                            <TableCell className="hidden whitespace-nowrap xl:table-cell">
                                                {row.tanggal}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    {row.can_review && (
                                                        <Button asChild size="sm" variant="outline">
                                                            <Link href={`/pengajuan/${row.id}`}>
                                                                <ClipboardCheck />
                                                                Periksa
                                                            </Link>
                                                        </Button>
                                                    )}
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button variant="ghost" size="icon-sm" aria-label="Aksi">
                                                                <Eye className="opacity-60" />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            <DropdownMenuItem asChild>
                                                                <Link href={`/pengajuan/${row.id}`}>
                                                                    <Eye /> Lihat detail
                                                                </Link>
                                                            </DropdownMenuItem>
                                                            {row.can_edit && (
                                                                <DropdownMenuItem asChild>
                                                                    <Link href={`/pengajuan/${row.id}/edit`}>
                                                                        <Pencil /> Edit
                                                                    </Link>
                                                                </DropdownMenuItem>
                                                            )}
                                                            {row.can_delete && (
                                                                <DropdownMenuItem
                                                                    onClick={() => setDeleting(row)}
                                                                    className="text-destructive focus:text-destructive"
                                                                >
                                                                    <Trash2 /> Hapus
                                                                </DropdownMenuItem>
                                                            )}
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <PaginationLinks meta={pengajuan} />

            <ConfirmDialog
                open={Boolean(deleting)}
                onOpenChange={(open) => !open && setDeleting(null)}
                title="Hapus pengajuan?"
                description={`Pengajuan "${deleting?.perihal}" akan dihapus permanen.`}
                processing={processing}
                onConfirm={handleDelete}
            />
        </AppShell>
    );
}
