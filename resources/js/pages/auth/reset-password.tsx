import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, KeyRound, Loader2, Mail } from 'lucide-react';
import { FlashMessages } from '@/components/flash-messages';
import { FieldError } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Toaster } from '@/components/ui/sonner';
import { errorMessage } from '@/lib/errors';

interface ResetPasswordPageProps {
    token: string;
    email: string;
}

export default function ResetPassword({ token, email }: ResetPasswordPageProps) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/reset-password');
    }

    return (
        <>
            <Head title="Atur Ulang Password" />
            <Toaster position="top-right" richColors closeButton />
            <FlashMessages />
            <main className="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-4 py-10">
                <div aria-hidden="true" className="pointer-events-none absolute -top-32 left-1/3 size-96 rounded-full bg-primary/10 blur-3xl" />
                <Card className="relative w-full max-w-md overflow-hidden rounded-3xl border-slate-200 bg-white shadow-xl shadow-slate-900/10">
                    <div className="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-primary via-blue-600 to-cyan-400" aria-hidden="true" />
                    <CardHeader className="items-center px-6 pt-10 text-center sm:px-8">
                        <span className="mx-auto mb-5 inline-flex size-12 items-center justify-center rounded-xl bg-slate-100 text-primary">
                            <KeyRound className="size-5" />
                        </span>
                        <p className="text-xs font-semibold tracking-[0.16em] text-primary uppercase">Keamanan akun</p>
                        <CardTitle className="mt-2 text-2xl">Buat password baru</CardTitle>
                        <CardDescription className="max-w-sm text-center leading-6">
                            Gunakan minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5 px-6 pb-8 sm:px-8">
                        <form onSubmit={submit} className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="email">Email</Label>
                                <div className="relative">
                                    <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        className="h-12 border-slate-200 bg-slate-50 pl-10 focus-visible:bg-white"
                                        autoComplete="email"
                                        required
                                    />
                                </div>
                                <FieldError message={errorMessage(errors.email)} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="password">Password baru</Label>
                                <div className="relative">
                                    <KeyRound className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        id="password"
                                        type="password"
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        className="h-12 border-slate-200 bg-slate-50 pl-10 focus-visible:bg-white"
                                        autoComplete="new-password"
                                        required
                                    />
                                </div>
                                <FieldError message={errorMessage(errors.password)} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="password_confirmation">Konfirmasi password baru</Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(event) => setData('password_confirmation', event.target.value)}
                                    className="h-12 border-slate-200 bg-slate-50 focus-visible:bg-white"
                                    autoComplete="new-password"
                                    required
                                />
                            </div>
                            <Button
                                type="submit"
                                className="group relative h-12 w-full justify-center bg-gradient-to-r from-primary to-primary/80 px-4 text-primary-foreground shadow-md shadow-primary/15"
                                disabled={processing}
                            >
                                <span className="flex items-center gap-2">
                                    {processing && <Loader2 className="animate-spin" />}
                                    {processing ? 'Menyimpan...' : 'Simpan password baru'}
                                </span>
                                {!processing && <ArrowRight className="absolute right-4 transition-transform group-hover:translate-x-1" />}
                            </Button>
                        </form>
                        <Link
                            href="/login"
                            className="flex items-center justify-center gap-2 text-sm text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="size-4" />
                            Kembali ke halaman masuk
                        </Link>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
