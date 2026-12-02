import { Head, useForm } from '@inertiajs/react';
import { Building2, CheckCircle2, KeyRound, Loader2, Mail } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Toaster } from '@/components/ui/sonner';
import { FlashMessages } from '@/components/flash-messages';
import { FieldError } from '@/components/form-field';
import { errorMessage } from '@/lib/errors';

interface LoginPageProps {
    email?: string;
}

const demoAccounts = [
    { role: 'Admin · Pembuat Dokumen', email: 'admin@surat.test' },
    { role: 'Pimpinan · Pemeriksa & Pengaju', email: 'pimpinan@surat.test' },
    { role: 'Staf · Pengaju Dokumen', email: 'staf@surat.test' },
];

export default function Login({ email: initialEmail }: LoginPageProps) {
    const { data, setData, post, processing, errors } = useForm({
        email: initialEmail ?? '',
        password: '',
        remember: false as boolean,
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/login');
    }

    return (
        <>
            <Head title="Masuk" />
            <Toaster position="top-right" richColors closeButton />
            <FlashMessages />

            <div className="relative min-h-screen overflow-hidden bg-background">
                <div aria-hidden="true" className="pointer-events-none absolute -top-32 left-1/4 size-96 rounded-full bg-primary/10 blur-3xl" />
                <div className="mx-auto grid min-h-screen max-w-7xl items-center gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:px-8">
                    <aside className="relative hidden min-h-[620px] flex-col justify-between overflow-hidden rounded-[2rem] bg-gradient-to-br from-slate-950 via-slate-900 to-cyan-950 p-10 text-white shadow-2xl shadow-slate-950/15 lg:flex">
                        <div aria-hidden="true" className="pointer-events-none absolute -right-20 -top-24 size-80 rounded-full bg-cyan-400/15 blur-3xl" />
                        <div aria-hidden="true" className="pointer-events-none absolute -bottom-24 -left-20 size-72 rounded-full bg-blue-400/10 blur-3xl" />
                        <div className="relative flex items-center gap-3">
                            <span className="flex size-12 items-center justify-center rounded-2xl border border-white/15 bg-white/10">
                                <Mail className="size-6 text-cyan-100" />
                            </span>
                            <div>
                                <p className="text-sm font-semibold">SIA Surat</p>
                                <p className="text-xs text-white/65">Yayasan Putra Harapan Banyumas</p>
                            </div>
                        </div>

                        <div className="relative max-w-lg space-y-7">
                            <div className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-cyan-100">
                                <Building2 className="size-3.5" />
                                Satu sistem untuk seluruh unit
                            </div>
                            <div className="space-y-3">
                                <h2 className="text-4xl leading-tight font-semibold tracking-tight">
                                    Administrasi surat, lebih teratur.
                                </h2>
                                <p className="text-sm leading-6 text-slate-200/75">
                                    Kelola pengajuan, pemeriksaan, pengiriman antarunit, dan arsip dalam satu alur yang mudah dipantau.
                                </p>
                            </div>
                            <div className="space-y-3 text-sm text-slate-100/85">
                                {[
                                    'Alur persetujuan tercatat dan jelas',
                                    'Akses dokumen sesuai peran dan unit',
                                    'Riwayat surat tersimpan dalam satu tempat',
                                ].map((item) => (
                                    <div key={item} className="flex items-center gap-2.5">
                                        <CheckCircle2 className="size-4 shrink-0 text-cyan-300" />
                                        <span>{item}</span>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <p className="relative text-xs text-white/55">Sistem Informasi Administrasi Surat · 2026</p>
                    </aside>

                    <main className="mx-auto w-full max-w-md space-y-4">
                        <div className="mb-6 flex items-center justify-center gap-3 lg:hidden">
                            <span className="flex size-11 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-sm">
                                <Mail className="size-5" />
                            </span>
                            <div>
                                <h1 className="text-lg font-semibold tracking-tight">SIA Surat</h1>
                                <p className="text-xs text-muted-foreground">Yayasan Putra Harapan Banyumas</p>
                            </div>
                        </div>

                        <Card className="border-border/70 shadow-xl shadow-slate-900/5">
                            <CardHeader className="space-y-1.5 pb-5">
                                <CardTitle className="text-xl">Masuk ke akun Anda</CardTitle>
                                <CardDescription>Gunakan email dan password yang terdaftar.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="email">Email</Label>
                                    <div className="relative">
                                        <Mail className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(event) => setData('email', event.target.value)}
                                            placeholder="nama@contoh.com"
                                            className="h-11 pl-8"
                                            autoComplete="username"
                                            autoFocus
                                        />
                                    </div>
                                    <FieldError message={errorMessage(errors.email)} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="password">Password</Label>
                                    <div className="relative">
                                        <KeyRound className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                        <Input
                                            id="password"
                                            type="password"
                                            value={data.password}
                                            onChange={(event) => setData('password', event.target.value)}
                                            placeholder="••••••••"
                                            className="h-11 pl-8"
                                            autoComplete="current-password"
                                        />
                                    </div>
                                    <FieldError message={errorMessage(errors.password)} />
                                </div>

                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="remember"
                                        checked={data.remember}
                                        onCheckedChange={(checked) => setData('remember', checked === true)}
                                    />
                                    <Label htmlFor="remember" className="text-sm font-normal">
                                        Ingat saya
                                    </Label>
                                </div>

                                <Button type="submit" className="h-11 w-full" disabled={processing}>
                                    {processing && <Loader2 className="animate-spin" />}
                                    Masuk
                                </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="border-border/70 bg-card/80 shadow-sm">
                            <CardHeader className="pb-2">
                                <CardDescription>Akun demo · password: password</CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                {demoAccounts.map((account) => (
                                    <button
                                        key={account.email}
                                        type="button"
                                        onClick={() => {
                                            setData('email', account.email);
                                            setData('password', 'password');
                                        }}
                                        className="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-border/70 px-3.5 py-3 text-left transition-colors hover:border-primary/30 hover:bg-accent/70"
                                    >
                                        <span className="min-w-0">
                                            <span className="block text-sm font-medium">{account.role}</span>
                                            <span className="block truncate text-xs text-muted-foreground">{account.email}</span>
                                        </span>
                                        <span className="shrink-0 text-xs font-medium text-primary">Pilih</span>
                                    </button>
                                ))}
                            </CardContent>
                        </Card>

                        <p className="text-center text-xs leading-5 text-muted-foreground">
                            Lupa password? Hubungi administrator sistem.
                        </p>
                    </main>
                </div>
            </div>
        </>
    );
}
