import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

export default function Login() {
    const form = useForm({ email: '', password: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/login', { onFinish: () => form.reset('password') });
    };

    const input = 'w-full rounded-md border border-white/15 bg-white/5 px-3 py-2 outline-none focus:border-lilac';

    return (
        <div className="flex min-h-full items-center justify-center bg-night px-6">
            <Head title="Sign in" />
            <form onSubmit={submit} className="w-full max-w-sm space-y-4 rounded-xl border border-white/10 bg-dusk p-8">
                <h1 className="text-xl font-semibold">Lune et Étoile admin</h1>
                <input className={input} type="email" placeholder="Email" autoFocus value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                <input className={input} type="password" placeholder="Password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                {form.errors.email && <p className="text-sm text-red-300">{form.errors.email}</p>}
                <button disabled={form.processing} className="w-full rounded-md bg-lilac px-4 py-2 font-medium text-night disabled:opacity-50">
                    Sign in
                </button>
            </form>
        </div>
    );
}
