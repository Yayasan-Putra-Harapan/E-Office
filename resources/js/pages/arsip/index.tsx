import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, ClipboardList, Eye, Inbox, Send } from 'lucide-react';
import { AppShell } from '@/components/app-shell';
import { EmptyState } from '@/components/empty-state';
import { FilterSelect } from '@/components/filter-select';
import { PageHeader } from '@/components/page-header';
import { PaginationLinks } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { applyFilter } from '@/lib/filter';
import type { KlasifikasiOption, Paginated, SharedProps } from '@/types';

interface ArsipRow {
    id: number;
    nomor: string;
    tanggal: string;
    perihal: string;
    pihak: string;
    klasifikasi: string | null;
    dicatat_oleh: string | null;
    detail_url: string;
}

interface ArsipIndexProps {
    arsip: Paginated<ArsipRow>;
    filters: {
        q?: string;
        jenis?: 'surat_masuk' | 'surat_keluar' | 'pengajuan';
        klasifikasi_id?: string;
    };
    klasifikasi: KlasifikasiOption[];
    jumlahArsip: {
        surat_masuk: number;
        surat_keluar: number;
        pengajuan: number;
    };
}

export default function ArsipIndex({ arsip, filters, klasifikasi, jumlahArsip }: ArsipIndexProps) {
    const { auth } = usePage<SharedProps>().props;
    const isAdmin = auth.user?.role === 'admin';
    const jenis = filters.jenis ?? 'surat_masuk';
    const hasFilter = Boolean(filters.q || filters.klasifikasi_id);
    const archiveTypes = [
        {
            value: 'surat_masuk' as const,
            label: 'Surat Masuk',
            description: 'Surat diterima yang sudah selesai ditindaklanjuti.',
            icon: Inbox,
        },
        {
            value: 'surat_keluar' as const,
            label: 'Surat Keluar',
            description: 'Surat resmi yang sudah disahkan.',
            icon: Send,
        },
        {
            value: 'pengajuan' as const,
            label: 'Pengajuan',
            description: 'Pengajuan yang sudah selesai diproses.',
            icon: ClipboardList,
        },
    ];
    const selectedArchiveType = archiveTypes.find((type) => type.value === jenis) ?? archiveTypes[0];
    const searchPlaceholder = jenis === 'surat_masuk'
        ? 'Nomor agenda, perihal, atau asal surat'
        : jenis === 'surat_keluar'
          ? 'Nomor surat, perihal, atau tujuan'
          : 'Nomor pengajuan, perihal, atau pengaju';

    function restore(row: ArsipRow) {
        router.patch(`/arsip/${jenis}/${row.id}`, {}, { preserveScroll: true });
    }

    return (
        <AppShell title="Arsip Surat">
            <Head title="Arsip Surat" />

            <PageHeader
                title="Arsip Surat"
                description="Temukan kembali dokumen yang sudah selesai diproses. Pilih jenis arsip, lalu gunakan pencarian atau klasifikasi untuk mempersempit hasil."
            />

            <section aria-labelledby="archive-type-heading" className="space-y-3">
                <div>
                    <h2 id="archive-type-heading" className="text-sm font-semibold">Pilih jenis arsip</h2>
                    <p className="mt-1 text-sm text-muted-foreground">Jumlah menunjukkan total dokumen selesai pada tiap kategori.</p>
                </div>
                <div className="grid gap-3 md:grid-cols-3">
                    {archiveTypes.map((type) => {
                        const Icon = type.icon;
                        const active = jenis === type.value;

                        return (
                            <Button
                                key={type.value}
                                type="button"
                                variant="outline"
                                aria-pressed={active}
                                onClick={() => applyFilter('/arsip', { jenis: type.value })}
                                className={`h-auto min-h-20 w-full justify-start gap-3 whitespace-normal rounded-xl px-4 py-3 text-left hover:translate-y-0 ${
                                    active ? 'border-primary/50 bg-primary/5 ring-1 ring-primary/20' : 'bg-card'
                                }`}
                            >
                                <span className={`flex size-10 shrink-0 items-center justify-center rounded-lg ${
                                    active ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'
                                }`}>
                                    <Icon className="size-5" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center justify-between gap-2">
                                        <span className="font-semibold">{type.label}</span>
                                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium tabular-nums">
                                            {jumlahArsip[type.value]}
                                        </span>
                                    </span>
                                    <span className="mt-1 block text-xs font-normal leading-4 text-muted-foreground">
                                        {type.description}
                                    </span>
                                </span>
                            </Button>
                        );
                    })}
                </div>
            </section>

            <Card size="sm">
                <CardContent className="grid gap-3 p-4 md:grid-cols-[minmax(0,1fr)_minmax(12rem,16rem)_auto] md:items-end">
                    <div className="min-w-0 space-y-1.5">
                        <label htmlFor="archive-search" className="text-sm font-medium">
                            Cari {selectedArchiveType.label.toLowerCase()}
                        </label>
                        <SearchInput
                            id="archive-search"
                            value={filters.q ?? ''}
                            onSubmit={(value) => applyFilter('/arsip', { ...filters, q: value })}
                            placeholder={searchPlaceholder}
                            className="relative w-full max-w-none"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="archive-classification" className="text-sm font-medium">Klasifikasi</label>
                        <FilterSelect
                            id="archive-classification"
                            value={filters.klasifikasi_id ?? ''}
                            onChange={(value) => applyFilter('/arsip', { ...filters, klasifikasi_id: value })}
                            placeholder="Semua klasifikasi"
                            className="w-full"
                            options={klasifikasi.map((item) => ({ value: String(item.id), label: `${item.kode} — ${item.nama}` }))}
                        />
                    </div>
                    {hasFilter ? (
                        <Button variant="outline" onClick={() => applyFilter('/arsip', { jenis })}>
                            Hapus filter
                        </Button>
                    ) : (
                        <span className="hidden md:block" aria-hidden="true" />
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader className="flex flex-row items-center justify-between gap-4 border-b pb-4">
                    <div className="space-y-1">
                        <CardTitle>{selectedArchiveType.label}</CardTitle>
                        <CardDescription>{selectedArchiveType.description}</CardDescription>
                    </div>
                    <span className="shrink-0 rounded-full bg-muted px-3 py-1 text-xs font-medium tabular-nums">
                        {arsip.total} dokumen
                    </span>
                </CardHeader>
                <CardContent className="p-0">
                    {arsip.data.length === 0 ? (
                        <div className="p-4 sm:p-6">
                            <EmptyState
                                icon={Archive}
                                title={hasFilter ? 'Tidak ada dokumen yang cocok' : `Belum ada ${selectedArchiveType.label.toLowerCase()}`}
                                description={hasFilter
                                    ? 'Coba ubah kata kunci atau klasifikasi, atau hapus filter untuk melihat semua arsip.'
                                    : selectedArchiveType.description}
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nomor</TableHead>
                                        <TableHead>Perihal</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            {jenis === 'surat_masuk' ? 'Asal' : jenis === 'surat_keluar' ? 'Tujuan' : 'Tujuan'}
                                        </TableHead>
                                        <TableHead className="hidden lg:table-cell">Tanggal</TableHead>
                                        <TableHead className="hidden lg:table-cell">Klasifikasi</TableHead>
                                        <TableHead className="hidden xl:table-cell">
                                            {jenis === 'pengajuan' ? 'Pengaju' : 'Dicatat Oleh'}
                                        </TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {arsip.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-medium">{row.nomor}</TableCell>
                                            <TableCell className="max-w-56">
                                                <p className="truncate">{row.perihal}</p>
                                                <p className="mt-1 truncate text-xs text-muted-foreground md:hidden">
                                                    {row.pihak} · {row.tanggal}
                                                </p>
                                            </TableCell>
                                            <TableCell className="hidden max-w-40 truncate md:table-cell">
                                                {row.pihak}
                                            </TableCell>
                                            <TableCell className="hidden whitespace-nowrap lg:table-cell">
                                                {row.tanggal}
                                            </TableCell>
                                            <TableCell className="hidden lg:table-cell">{row.klasifikasi}</TableCell>
                                            <TableCell className="hidden xl:table-cell">{row.dicatat_oleh}</TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    <Button asChild variant="ghost" size="icon-sm" aria-label="Lihat surat">
                                                        <Link href={row.detail_url}>
                                                            <Eye className="opacity-60" />
                                                        </Link>
                                                    </Button>
                                                    {isAdmin && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() => restore(row)}
                                                            title="Keluarkan dari arsip"
                                                        >
                                                            <ArchiveRestore />
                                                            Keluarkan dari arsip
                                                        </Button>
                                                    )}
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

            {arsip.total > 0 && <PaginationLinks meta={arsip} />}
        </AppShell>
    );
}
