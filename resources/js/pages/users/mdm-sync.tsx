import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, RefreshCw } from 'lucide-react';
import { AppShell } from '@/components/app-shell';
import { FormField, FormSelect } from '@/components/form-field';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { errorMessage } from '@/lib/errors';

interface MdmAccount {
    email: string;
    name: string;
    source: string;
    mdm_role: string | null;
    unit_name: string | null;
    unit_code: string | null;
    account_id: number | null;
    account_name: string | null;
    account_role: string | null;
    account_unit_name: string | null;
    unit_id: number | null;
    can_change_unit: boolean;
}

interface UnitOption {
    id: number;
    name: string;
}

interface MdmSyncProps {
    accounts: MdmAccount[];
    units: UnitOption[];
    skipped_without_email: number;
}

export default function MdmSync({ accounts, units, skipped_without_email }: MdmSyncProps) {
    const { data, setData, post, processing, errors } = useForm({
        accounts: accounts.map((account) => ({
            email: account.email,
            unit_id: account.unit_id ? String(account.unit_id) : '',
            password: '',
        })),
    });

    function updateAccount(index: number, field: 'unit_id' | 'password', value: string) {
        setData(
            'accounts',
            data.accounts.map((account, accountIndex) => (
                accountIndex === index ? { ...account, [field]: value } : account
            )),
        );
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/users/mdm-sync', { preserveScroll: true });
    }

    return (
        <AppShell title="Sinkronisasi Akun MDM">
            <Head title="Sinkronisasi Akun MDM" />

            <PageHeader
                title="Sinkronisasi Akun MDM"
                description="Data aktif karyawan dan guru dipakai untuk mencocokkan atau membuat akun lokal. Akun lokal tetap menggunakan password sistem ini, bukan login MDM."
            >
                <Button asChild size="sm" variant="outline">
                    <Link href="/users">
                        <ArrowLeft />
                        Kembali
                    </Link>
                </Button>
            </PageHeader>

            <Card>
                <CardContent className="space-y-2 p-4 text-sm text-muted-foreground">
                    <p>
                        {accounts.length} data dengan email valid akan diproses. Akun yang sudah ada hanya diperbarui nama dan jabatannya; peran serta password lokalnya tetap.
                    </p>
                    <p>
                        Akun baru dibuat sebagai Staf. Tentukan unit dan password sementara yang kuat serta berbeda untuk setiap akun baru, lalu bagikan password secara aman.
                    </p>
                    {skipped_without_email > 0 && (
                        <p className="font-medium text-amber-700">
                            {skipped_without_email} data aktif tidak memiliki email valid sehingga tidak dapat dibuat sebagai akun.
                        </p>
                    )}
                </CardContent>
            </Card>

            <form onSubmit={submit} className="space-y-4">
                {errors.accounts && (
                    <p role="alert" className="text-sm font-medium text-destructive">
                        {errorMessage(errors.accounts)}
                    </p>
                )}

                {accounts.length === 0 ? (
                    <Card>
                        <CardContent className="p-6 text-sm text-muted-foreground">
                            Tidak ada data aktif dengan email valid dari MDM.
                        </CardContent>
                    </Card>
                ) : (
                    accounts.map((account, index) => {
                        const unitError = errorMessage(errors[`accounts.${index}.unit_id`]);
                        const passwordError = errorMessage(errors[`accounts.${index}.password`]);

                        return (
                            <Card key={account.email}>
                                <CardContent className="grid gap-4 p-4 md:grid-cols-[minmax(0,1.2fr)_minmax(12rem,1fr)_minmax(14rem,1fr)] md:items-center">
                                    <div className="min-w-0">
                                        <div className="mb-1 flex flex-wrap items-center gap-2">
                                            <p className="font-medium">{account.name}</p>
                                            <Badge variant="outline">{account.source === 'guru' ? 'Guru' : 'Karyawan'}</Badge>
                                            <Badge variant={account.account_id ? 'secondary' : 'outline'}>
                                                {account.account_id ? `Akun ${account.account_role}` : 'Akun baru'}
                                            </Badge>
                                        </div>
                                        <p className="break-all text-sm text-muted-foreground">{account.email}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {account.mdm_role ?? 'Jabatan tidak tersedia'}
                                            {account.unit_name || account.unit_code
                                                ? ` · ${[account.unit_name, account.unit_code].filter(Boolean).join(' / ')}`
                                                : ''}
                                        </p>
                                    </div>

                                    {account.can_change_unit ? (
                                        <FormField
                                            label="Unit lokal"
                                            required
                                            error={unitError}
                                        >
                                            <FormSelect
                                                value={data.accounts[index].unit_id}
                                                onChange={(value) => updateAccount(index, 'unit_id', value)}
                                                placeholder="Pilih unit"
                                                options={units.map((unit) => ({
                                                    value: String(unit.id),
                                                    label: unit.name,
                                                }))}
                                            />
                                        </FormField>
                                    ) : (
                                        <FormField label="Unit akun saat ini">
                                            <Input value={account.account_unit_name ?? ''} disabled />
                                        </FormField>
                                    )}

                                    {account.account_id ? (
                                        <p className="text-sm text-muted-foreground">
                                            Password dan peran akun yang sudah ada tidak diubah.
                                        </p>
                                    ) : (
                                        <FormField
                                            label="Password sementara"
                                            required
                                            error={passwordError}
                                            hint="Minimal 8 karakter, huruf besar-kecil, angka, dan simbol. Harus unik."
                                        >
                                            <Input
                                                type="password"
                                                autoComplete="new-password"
                                                value={data.accounts[index].password}
                                                onChange={(event) => updateAccount(index, 'password', event.target.value)}
                                                placeholder="Password khusus akun ini"
                                            />
                                        </FormField>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })
                )}

                {accounts.length > 0 && (
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing}>
                            {processing ? <Loader2 className="animate-spin" /> : <RefreshCw />}
                            Sinkronkan {accounts.length} akun
                        </Button>
                    </div>
                )}
            </form>
        </AppShell>
    );
}
