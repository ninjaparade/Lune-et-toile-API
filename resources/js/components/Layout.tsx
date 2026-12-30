import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '../types';

const nav = [
    { href: '/admin/users', label: 'Users' },
    { href: '/admin/games', label: 'Games' },
    { href: '/admin/reports', label: 'Reports' },
    { href: '/admin/blocks', label: 'Blocks' },
    { href: '/admin/backups', label: 'Backups' },
];

export default function Layout({ title, children }: { title: string; children: ReactNode }) {
    const { admin, flash, openReports } = usePage<SharedProps>().props;
    const path = usePage().url;

    return (
        <div className="min-h-full bg-night">
            <Head title={title} />
            <header className="border-b border-white/10 bg-dusk/60">
                <div className="mx-auto flex max-w-6xl items-center gap-8 px-6 py-4">
                    <span className="font-semibold">Lune et Étoile</span>
                    <nav className="flex gap-1">
                        {nav.map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                className={`rounded-md px-3 py-1.5 text-sm ${path.startsWith(item.href) ? 'bg-white/10 text-white' : 'text-white/60 hover:text-white'}`}
                            >
                                {item.label}
                                {item.href === '/admin/reports' && openReports > 0 && (
                                    <span className="ml-1.5 rounded-full bg-ember px-1.5 text-xs font-medium text-night">{openReports}</span>
                                )}
                            </Link>
                        ))}
                    </nav>
                    <div className="ml-auto flex items-center gap-4 text-sm text-white/60">
                        @{admin?.username}
                        <button onClick={() => router.post('/admin/logout')} className="hover:text-white">
                            Sign out
                        </button>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-6xl px-6 py-8">
                <h1 className="mb-6 text-2xl font-semibold">{title}</h1>
                {flash.success && <p className="mb-4 rounded-md bg-emerald-500/15 px-4 py-2 text-sm text-emerald-300">{flash.success}</p>}
                {flash.error && <p className="mb-4 rounded-md bg-red-500/15 px-4 py-2 text-sm text-red-300">{flash.error}</p>}
                {children}
            </main>
        </div>
    );
}

export function Pager({ prev, next, page, last }: { prev: string | null; next: string | null; page: number; last: number }) {
    if (last <= 1) return null;
    const cls = 'rounded-md px-3 py-1.5 text-sm bg-white/5 hover:bg-white/10';
    return (
        <div className="mt-4 flex items-center justify-end gap-3 text-sm text-white/60">
            {prev && <Link href={prev} className={cls}>Previous</Link>}
            Page {page} of {last}
            {next && <Link href={next} className={cls}>Next</Link>}
        </div>
    );
}

export const Badge = ({ children, tone }: { children: ReactNode; tone: string }) => (
    <span className={`rounded px-1.5 py-0.5 text-xs whitespace-nowrap ${tone}`}>{children}</span>
);

export const tones = {
    muted: 'bg-white/10 text-white/60',
    lilac: 'bg-lilac/20 text-lilac',
    green: 'bg-emerald-500/15 text-emerald-300',
    amber: 'bg-amber-500/15 text-amber-300',
    sky: 'bg-sky-500/15 text-sky-300',
    red: 'bg-red-500/15 text-red-300',
};

/** Asks for confirmation, then sends the request (the page reloads with the flash message). */
export function confirmThen(message: string, send: () => void) {
    if (confirm(message)) send();
}
