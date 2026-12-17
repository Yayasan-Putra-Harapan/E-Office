import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, Building2, FileCheck2, KeyRound, Loader2, LockKeyhole, Mail } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Toaster } from '@/components/ui/sonner';
import { FlashMessages } from '@/components/flash-messages';
import { FieldError } from '@/components/form-field';
import { errorMessage } from '@/lib/errors';

interface LoginPageProps {
    email?: string;
    foundationLogoUrl: string | null;
}

function FoundationLogo({ logoUrl, className }: { logoUrl: string | null; className: string }) {
    const [imageFailed, setImageFailed] = useState(false);

    return (
        <span className={`flex shrink-0 items-center justify-center rounded-2xl bg-white p-2 shadow-sm ${className}`}>
            {logoUrl && !imageFailed ? (
                <img
                    src={logoUrl}
                    alt="Logo Yayasan"
                    className="size-full object-contain"
                    onError={() => setImageFailed(true)}
                />
            ) : (
                <Building2 className="size-full text-primary" aria-label="Logo Yayasan" />
            )}
        </span>
    );
}

export default function Login({ email: initialEmail, foundationLogoUrl }: LoginPageProps) {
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

            <div className="min-h-screen bg-white">
                <div className="grid min-h-screen grid-cols-1 lg:grid-cols-2">
                    <aside className="relative isolate flex min-h-[270px] flex-col overflow-hidden bg-gradient-to-br from-slate-950 via-slate-900 to-cyan-950 px-6 py-6 text-white sm:min-h-[310px] sm:px-10 lg:min-h-screen lg:px-14 lg:py-12">
                        <div aria-hidden="true" className="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-cyan-400/15 blur-3xl" />
                        <div aria-hidden="true" className="pointer-events-none absolute -bottom-32 -left-24 size-96 rounded-full bg-blue-400/10 blur-3xl" />

                        <div className="relative flex items-center gap-3">
                            <FoundationLogo logoUrl={foundationLogoUrl} className="size-12" />
                            <div>
                                <p className="text-sm font-semibold">E-Office</p>
                                <p className="text-xs text-blue-100/70">Yayasan Putra Harapan Purwokerto</p>
                            </div>
                        </div>

                        <div className="relative my-auto max-w-xl py-8 lg:py-12">
                            <div className="mb-5 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-cyan-100">
                                <Building2 className="size-3.5" />
                                E-OFFICE YAYASAN
                            </div>
                            <h2 className="max-w-lg text-3xl leading-tight font-semibold tracking-tight sm:text-4xl lg:text-5xl">
                                Sistem <span className="text-cyan-300">Administrasi Digital</span>
                            </h2>
                            <p className="mt-4 max-w-md text-justify text-sm leading-5 text-slate-200/75 sm:text-base sm:leading-7">
                               E-Office merupakan aplikasi administrasi digital Yayasan Putra Harapan Purwokerto untuk mengelola surat, pengajuan dokumen, persetujuan, disposisi, dan pengarsipan sesuai hak akses pengguna.
                            </p>

                            <div className="mt-8 hidden max-w-md rounded-2xl border border-white/15 bg-white/10 p-5 shadow-xl shadow-slate-950/15 backdrop-blur-sm lg:block">
                                <div className="flex items-center gap-3">
                                    <span className="rounded-xl bg-cyan-300/15 p-2.5 text-cyan-200">
                                        <FileCheck2 className="size-5" />
                                    </span>
                                    <div className="text-sm font-semibold">
                                        Tahapan surat
                                    </div>
                                </div>
                                <div className="relative mt-5 flex items-center justify-between before:absolute before:top-4 before:right-6 before:left-6 before:h-px before:bg-white/20">
                                    {['Ajukan', 'Tinjau', 'Selesai'].map((step, index) => (
                                        <div key={step} className="relative z-10 flex min-w-16 flex-col items-center gap-2">
                                            <span
                                                className={`flex size-8 items-center justify-center rounded-full text-xs font-semibold ${
                                                    index === 0
                                                        ? 'bg-cyan-300 text-slate-950'
                                                        : 'border border-white/20 bg-slate-900 text-white/80'
                                                }`}
                                            >
                                                {index + 1}
                                            </span>
                                            <span className="text-xs text-slate-200/75">{step}</span>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="mt-6 flex flex-wrap gap-2">
                                {['PAUD', 'TK', 'SD', 'SMP', 'SMA'].map((unit) => (
                                    <span
                                        key={unit}
                                        className="rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-slate-100/85"
                                    >
                                        {unit}
                                    </span>
                                ))}
                            </div>
                        </div>

                        <p className="relative hidden text-xs text-blue-100/55 lg:block">
                            Yayasan Putra Harapan Purwokerto
                        </p>
                    </aside>

                    <main className="flex min-h-[520px] items-center justify-center bg-slate-50 px-5 py-10 sm:min-h-[560px] sm:px-8 lg:min-h-screen lg:px-12">
                        <div className="motion-stagger relative isolate w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-900/10 sm:p-8">
                            <div className="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-primary via-blue-600 to-cyan-400" aria-hidden="true" />
                            <div className="relative">
                                <div className="mb-8 text-center">
                                    <span className="mx-auto mb-5 inline-flex size-11 items-center justify-center rounded-xl bg-slate-100 text-primary">
                                        <LockKeyhole className="size-5" />
                                    </span>
                                    <p className="text-center text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                                        Portal E-Office
                                    </p>
                                    <h1 className="mt-2 text-3xl font-semibold tracking-tight text-slate-950">
                                        Masuk ke akun Anda
                                    </h1>
                                    <p className="mt-2 text-sm text-slate-500">Masukkan email dan password akun E-Office Anda.</p>
                                </div>

                                <form onSubmit={submit} className="space-y-5">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="email">Email</Label>
                                        <div className="relative">
                                            <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <Input
                                                id="email"
                                                type="email"
                                                value={data.email}
                                                onChange={(event) => setData('email', event.target.value)}
                                                placeholder="nama@contoh.com"
                                                className="h-12 border-blue-100 bg-white pl-10 focus-visible:bg-white"
                                                autoComplete="username"
                                            />
                                        </div>
                                        <FieldError message={errorMessage(errors.email)} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="password">Password</Label>
                                        <div className="relative">
                                            <KeyRound className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                            <Input
                                                id="password"
                                                type="password"
                                                value={data.password}
                                                onChange={(event) => setData('password', event.target.value)}
                                                placeholder="••••••••"
                                                className="h-12 border-blue-100 bg-white pl-10 focus-visible:bg-white"
                                                autoComplete="current-password"
                                            />
                                        </div>
                                        <FieldError message={errorMessage(errors.password)} />
                                    </div>

                                    <div className="flex items-center justify-between gap-3">
                                        <div className="flex items-center gap-2">
                                            <Checkbox
                                                id="remember"
                                                checked={data.remember}
                                                onCheckedChange={(checked) => setData('remember', checked === true)}
                                            />
                                            <Label htmlFor="remember" className="text-sm font-normal text-slate-600">
                                                Ingat saya
                                            </Label>
                                        </div>
                                        <Link
                                            href="/forgot-password"
                                            className="text-sm font-medium text-primary hover:underline"
                                        >
                                            Lupa password?
                                        </Link>
                                    </div>

                                    <Button
                                        type="submit"
                                        className="group relative h-12 w-full justify-center bg-gradient-to-r from-primary to-primary/80 px-4 text-primary-foreground shadow-md shadow-primary/15"
                                        disabled={processing}
                                    >
                                        <span className="flex items-center gap-2">
                                            {processing && <Loader2 className="animate-spin" />}
                                            {processing ? 'Memproses...' : 'Masuk'}
                                        </span>
                                        {!processing && (
                                            <ArrowRight className="absolute right-4 transition-transform group-hover:translate-x-1" />
                                        )}
                                    </Button>
                                </form>

                                <p className="mt-8 text-center text-xs text-slate-500">
                                    Butuh bantuan? Hubungi admin unit.
                                </p>
                            </div>
                        </div>
                    </main>
                </div>
            </div>
        </>
    );
}
