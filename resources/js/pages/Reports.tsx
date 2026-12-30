import { Link, router } from '@inertiajs/react';
import Layout, { Badge, Pager, confirmThen, tones } from '../components/Layout';
import { date, type Paginated } from '../types';

type Report = {
    id: number;
    reason: string;
    details: string | null;
    reporter: string | null;
    reported: { id: number | null; username: string; current: string | null; banned: boolean; deleted: boolean };
    game: string | null;
    messages: { from: string | null; body: string; at: string | null }[];
    created_at: string;
    resolved_at: string | null;
};

const filters = [
    ['open', 'Open'],
    ['resolved', 'Resolved'],
    ['all', 'All'],
] as const;

function ban(report: Report) {
    const reason = prompt(
        `Ban @${report.reported.current}? They're signed out everywhere and can't sign in again, their games in progress end as a resignation, ` +
            'and their friends and invitations are removed. The email and username stay taken.\n\nReason (only admins see it):',
        `Report #${report.id}: ${report.reason.replace(/_/g, ' ')}`,
    );
    if (reason !== null) router.post(`/admin/users/${report.reported.id}/ban`, { reason: reason || null }, { preserveScroll: true });
}

export default function Reports({ reports, show }: { reports: Paginated<Report>; show: string }) {
    const link = 'rounded-md px-3 py-1.5 text-sm';

    return (
        <Layout title="Reports">
            <div className="mb-4 flex gap-1">
                {filters.map(([value, label]) => (
                    <Link
                        key={value}
                        href={`/admin/reports?show=${value}`}
                        className={`${link} ${show === value ? 'bg-white/10 text-white' : 'text-white/60 hover:text-white'}`}
                    >
                        {label}
                    </Link>
                ))}
            </div>

            <div className="space-y-3">
                {reports.data.map((report) => (
                    <article key={report.id} className="rounded-xl border border-white/10 bg-dusk/40 p-5">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-white/40">#{report.id}</span>
                                    <span className="font-medium">@{report.reported.username}</span>
                                    {report.reported.current && report.reported.current !== report.reported.username && (
                                        <span className="text-sm text-white/50">(now @{report.reported.current})</span>
                                    )}
                                    <Badge tone={tones.amber}>{report.reason.replace(/_/g, ' ')}</Badge>
                                    {report.reported.banned && <Badge tone={tones.red}>banned</Badge>}
                                    {report.reported.deleted && <Badge tone={tones.muted}>account deleted</Badge>}
                                    {report.resolved_at && <Badge tone={tones.green}>resolved</Badge>}
                                </div>
                                <p className="text-sm text-white/50">
                                    Reported by {report.reporter ? `@${report.reporter}` : 'a deleted player'} on {date(report.created_at)}
                                    {report.game && (
                                        <>
                                            {' · '}
                                            <Link href={`/admin/games/${report.game}`} className="text-lilac hover:underline">
                                                View game
                                            </Link>
                                        </>
                                    )}
                                </p>
                            </div>
                            <div className="flex gap-3 text-sm">
                                {report.reported.id && !report.reported.banned && !report.reported.deleted && (
                                    <button onClick={() => ban(report)} className="text-white/50 hover:text-red-300">
                                        Ban @{report.reported.current}
                                    </button>
                                )}
                                <button
                                    onClick={() => router.patch(`/admin/reports/${report.id}`, { resolved: !report.resolved_at }, { preserveScroll: true })}
                                    className="text-lilac hover:underline"
                                >
                                    {report.resolved_at ? 'Reopen' : 'Resolve'}
                                </button>
                                <button
                                    onClick={() => confirmThen(`Delete report #${report.id}?`, () => router.delete(`/admin/reports/${report.id}`, { preserveScroll: true }))}
                                    className="text-white/50 hover:text-red-300"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>

                        {report.details && <p className="mt-3 whitespace-pre-wrap text-sm">{report.details}</p>}

                        {report.messages.length > 0 && (
                            <details className="mt-3">
                                <summary className="cursor-pointer text-sm text-white/50 hover:text-white">
                                    Chat when reported ({report.messages.length})
                                </summary>
                                <ul className="mt-2 space-y-1.5 rounded-md bg-night p-3 text-sm">
                                    {report.messages.map((message, i) => (
                                        <li key={i}>
                                            <span className={message.from === report.reported.username ? 'text-ember' : 'text-white/50'}>
                                                @{message.from ?? 'deleted'}
                                            </span>{' '}
                                            <span className="whitespace-pre-wrap">{message.body}</span>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </article>
                ))}
                {reports.data.length === 0 && (
                    <p className="rounded-xl border border-white/10 px-4 py-8 text-center text-sm text-white/50">
                        {show === 'open' ? 'No open reports.' : 'No reports.'}
                    </p>
                )}
            </div>
            <Pager prev={reports.prev_page_url} next={reports.next_page_url} page={reports.current_page} last={reports.last_page} />
        </Layout>
    );
}
