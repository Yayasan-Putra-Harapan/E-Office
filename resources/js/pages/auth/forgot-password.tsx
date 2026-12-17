import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Loader2, Mail } from 'lucide-react';
import { FlashMessages } from '@/components/flash-messages';
import { FieldError } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Toaster } from '@/components/ui/sonner';
import { errorMessage } from '@/lib/errors';

export default function ForgotPassword() {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        post('/forgot-password');
    }

    return (
        <>
            <Head title="Lupa Password" />
            <Toaster position="top-right" richColors closeButton />
            <FlashMessages />
            <main className="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-4 py-10">
                <div aria-hidden="true" className="pointer-events-none absolute -top-32 left-1/3 size-96 rounded-full bg-primary/10 blur-3xl" />
                <Card className="relative w-full max-w-md overflow-hidden rounded-3xl border-slate-200 bg-white shadow-xl shadow-slate-900/10">
                    <div className="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-primary via-blue-600 to-cyan-400" aria-hidden="true" />
                    <CardHeader className="items-center px-6 pt-10 text-center sm:px-8">
                        <span className="mx-auto mb-5 inline-flex size-12 items-center justify-center rounded-xl bg-slate-100 text-primary">
                            <Mail className="size-5" />
                        </span>
                        <p className="text-xs font-semibold tracking-[0.16em] text-primary uppercase">Pemulihan akun</p>
                        <CardTitle className="mt-2 text-2xl">Lupa password?</CardTitle>
                        <CardDescription className="max-w-sm text-center leading-6">
                            Masukkan email akun Anda. Jika terdaftar, kami akan mengirimkan tautan untuk mengatur ulang password.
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
                                        placeholder="nama@contoh.com"
                                        className="h-12 border-slate-200 bg-slate-50 pl-10 focus-visible:bg-white"
                                        autoComplete="email"
                                        required
                                    />
                                </div>
                                <FieldError message={errorMessage(errors.email)} />
                            </div>
                            <Button
                                type="submit"
                                className="group relative h-12 w-full justify-center bg-gradient-to-r from-primary to-primary/80 px-4 text-primary-foreground shadow-md shadow-primary/15"
                                disabled={processing}
                            >
                                <span className="flex items-center gap-2">
                                    {processing && <Loader2 className="animate-spin" />}
                                    {processing ? 'Mengirim...' : 'Kirim tautan reset'}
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
