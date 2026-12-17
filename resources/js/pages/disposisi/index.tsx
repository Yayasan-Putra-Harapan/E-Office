import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Eye, FileSignature, Trash2 } from 'lucide-react';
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
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { applyFilter } from '@/lib/filter';
import { cn } from '@/lib/utils';
import { errorMessage } from '@/lib/errors';
import type { DisposisiRow, Paginated, SharedProps } from '@/types';

interface DisposisiIndexProps {
    disposisi: Paginated<DisposisiRow>;
    tabs: string[];
    tab: string;
    tabCounts: Record<string, number>;
    filters: {
        q?: string;
        status?: string;
    };
}

const tabLabels: Record<string, string> = {
    diterima: 'Diterima',
    diberikan: 'Diberikan',
    semua: 'Semua',
};

export default function DisposisiIndex({ disposisi, tabs, tab, tabCounts, filters }: DisposisiIndexProps) {
    const { auth } = usePage<SharedProps>().props;
    const role = auth.user?.role;
    const canCreateDisposisi = role === 'pimpinan';

    const [deleting, setDeleting] = useState<DisposisiRow | null>(null);
    const [processing, setProcessing] = useState(false);
    const [completing, setCompleting] = useState<DisposisiRow | null>(null);
    const [completionNote, setCompletionNote] = useState('');
    const [completionError, setCompletionError] = useState<string | null>(null);

    const hasFilter = Boolean(filters.q || filters.status);

    function handleStatusChange(item: DisposisiRow, status: string) {
        if (status === 'selesai') {
            setCompleting(item);
            setCompletionNote('');
            setCompletionError(null);
            return;
        }

        router.patch(
            `/disposisi/${item.id}`,
            { status },
            { preserveScroll: true, preserveState: true },
        );
    }

    function completeDisposisi() {
        if (!completing) return;
        if (!completionNote.trim()) {
            setCompletionError('Catatan tindak lanjut wajib diisi.');
            return;
        }

        setProcessing(true);
        router.patch(
            `/disposisi/${completing.id}`,
            { status: 'selesai', catatan_tindak_lanjut: completionNote },
            {
                preserveScroll: true,
                onSuccess: () => setCompleting(null),
                onError: (errors) => setCompletionError(
                    errorMessage(errors.catatan_tindak_lanjut) ?? 'Catatan tindak lanjut tidak valid.',
                ),
                onFinish: () => {
                    setProcessing(false);
                },
            },
        );
    }

    function handleDelete() {
        if (!deleting) return;

        setProcessing(true);
        router.delete(`/disposisi/${deleting.id}`, {
            onFinish: () => {
                setProcessing(false);
                setDeleting(null);
            },
        });
    }

    return (
        <AppShell title="Disposisi">
            <Head title="Disposisi" />

            <PageHeader
                title="Disposisi Surat"
                description="Pantau disposisi yang Anda terima dan yang Anda berikan."
            >
                {canCreateDisposisi && (
                    <Button asChild variant="outline" size="sm">
                        <Link href="/surat-masuk">Pilih Surat untuk Didisposisikan</Link>
                    </Button>
                )}
            </PageHeader>

            <nav aria-label="Modul surat masuk" className="flex flex-wrap gap-2">
                <Button asChild size="sm" variant="outline">
                    <Link href="/surat-masuk">Surat Masuk</Link>
                </Button>
                <Button asChild size="sm" variant="secondary">
                    <Link href="/disposisi" aria-current="page">Disposisi</Link>
                </Button>
            </nav>

            <div className="flex flex-wrap items-center gap-2">
                <FilterSelect
                    value={tab}
                    onChange={(value) => applyFilter('/disposisi', { ...filters, tab: value })}
                    placeholder="Jenis disposisi"
                    options={tabs.map((item) => ({
                        value: item,
                        label: `${tabLabels[item] ?? item} (${tabCounts[item] ?? 0})`,
                    }))}
                />
                <SearchInput
                    value={filters.q ?? ''}
                    onSubmit={(value) => applyFilter('/disposisi', { ...filters, q: value })}
                    placeholder="Cari perihal atau nomor agenda..."
                />
                <FilterSelect
                    value={filters.status ?? ''}
                    onChange={(value) => applyFilter('/disposisi', { ...filters, status: value })}
                    placeholder="Status"
                    options={[
                        { value: 'pending', label: 'Menunggu' },
                        { value: 'diproses', label: 'Diproses' },
                        { value: 'selesai', label: 'Selesai' },
                    ]}
                />
                {hasFilter && (
                    <Button variant="ghost" size="sm" onClick={() => router.get('/disposisi', { tab })}>
                        Reset Filter
                    </Button>
                )}
            </div>

            <Card>
                <CardContent className="p-0">
                    {disposisi.data.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                icon={FileSignature}
                                title="Tidak ada disposisi ditemukan"
                                description="Disposisi yang diberikan kepada Anda akan muncul di sini."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Surat</TableHead>
                                        <TableHead className="hidden md:table-cell">
                                            {tab === 'diterima' ? 'Dari' : tab === 'diberikan' ? 'Kepada' : 'Alur'}
                                        </TableHead>
                                        <TableHead>Catatan</TableHead>
                                        <TableHead className="hidden lg:table-cell">Batas Waktu</TableHead>
                                        <TableHead>Sifat</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="w-10 text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {disposisi.data.map((item) => {
                                        const canUpdateStatus = item.status !== 'selesai' && tab === 'diterima';
                                        const canDelete = tab === 'diberikan' && item.status !== 'selesai';

                                        return (
                                            <TableRow key={item.id}>
                                                <TableCell>
                                                    <Link
                                                        href={`/surat-masuk/${item.surat_masuk_id}`}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {item.perihal}
                                                    </Link>
                                                    <p className="text-xs text-muted-foreground">
                                                        {item.nomor_agenda}
                                                        {item.klasifikasi ? ` · ${item.klasifikasi}` : ''}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="hidden md:table-cell">
                                                    <span className="text-sm">
                                                        {item.dari} → {item.kepada}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="max-w-64">
                                                    <p className="line-clamp-2 text-sm text-muted-foreground">
                                                        {item.catatan}
                                                    </p>
                                                    {item.catatan_tindak_lanjut && (
                                                        <p className="mt-1 line-clamp-2 text-xs">
                                                            Tindak lanjut: {item.catatan_tindak_lanjut}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell className="hidden whitespace-nowrap lg:table-cell">
                                                    <span
                                                        className={cn(
                                                            'text-sm',
                                                            item.terlambat ? 'font-medium text-destructive' : 'text-muted-foreground',
                                                        )}
                                                    >
                                                        {item.batas_waktu ?? '-'}
                                                        {item.terlambat && ' (Terlambat)'}
                                                    </span>
                                                </TableCell>
                                                <TableCell>
                                                    <SifatBadge sifat={item.sifat} />
                                                </TableCell>
                                                <TableCell>
                                                    {canUpdateStatus ? (
                                                        <Select
                                                            value={item.status}
                                                            onValueChange={(value) => handleStatusChange(item, value)}
                                                        >
                                                            <SelectTrigger className="h-7 w-[125px] text-xs">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value="pending">Menunggu</SelectItem>
                                                                <SelectItem value="diproses">Diproses</SelectItem>
                                                                <SelectItem value="selesai">Selesai</SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                    ) : (
                                                        <StatusBadge status={item.status} label={item.status_label} />
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex items-center justify-end gap-1">
                                                        <Button asChild variant="ghost" size="icon-sm" aria-label="Lihat surat">
                                                            <Link href={`/surat-masuk/${item.surat_masuk_id}`}>
                                                                <Eye className="opacity-60" />
                                                            </Link>
                                                        </Button>
                                                        {canDelete && (
                                                            <Button
                                                                variant="ghost"
                                                                size="icon-sm"
                                                                aria-label="Hapus disposisi"
                                                                onClick={() => setDeleting(item)}
                                                            >
                                                                <Trash2 className="text-destructive opacity-60" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <PaginationLinks meta={disposisi} />

            <Dialog open={Boolean(completing)} onOpenChange={(open) => !open && setCompleting(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Laporkan Tindak Lanjut</DialogTitle>
                        <DialogDescription>
                            Surat akan otomatis ditandai selesai dan dimasukkan ke arsip setelah laporan disimpan.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-2 py-2">
                        <label htmlFor="catatan_tindak_lanjut" className="text-sm font-medium">
                            Catatan Tindak Lanjut <span className="text-destructive">*</span>
                        </label>
                        <Textarea
                            id="catatan_tindak_lanjut"
                            value={completionNote}
                            onChange={(event) => {
                                setCompletionNote(event.target.value);
                                setCompletionError(null);
                            }}
                            rows={4}
                            placeholder="Tuliskan hasil tindak lanjut."
                        />
                        {completionError && <p className="text-sm text-destructive">{errorMessage(completionError)}</p>}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCompleting(null)}>Batal</Button>
                        <Button onClick={completeDisposisi} disabled={processing}>
                            {processing ? 'Menyimpan...' : 'Selesaikan Disposisi'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={Boolean(deleting)}
                onOpenChange={(open) => !open && setDeleting(null)}
                title="Hapus disposisi?"
                description={`Disposisi untuk surat "${deleting?.perihal}" akan dihapus permanen.`}
                processing={processing}
                onConfirm={handleDelete}
            />
        </AppShell>
    );
}
