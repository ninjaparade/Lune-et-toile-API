import { router, usePoll } from '@inertiajs/react';
import Layout, { Pager } from '../components/Layout';
import { date, type Paginated } from '../types';

type Backup = {
    id: number;
    status: 'pending' | 'running' | 'completed' | 'failed';
    filename: string | null;
    requested_by: string | null;
    size_bytes: number | null;
    error: string | null;
    created_at: string;
    completed_at: string | null;
};

const size = (bytes: number | null) =>
    bytes === null ? '—' : bytes < 1024 * 1024 ? `${(bytes / 1024).toFixed(0)} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

const tones: Record<Backup['status'], string> = {
    pending: 'bg-amber-500/15 text-amber-300',
    running: 'bg-sky-500/15 text-sky-300',
    completed: 'bg-emerald-500/15 text-emerald-300',
    failed: 'bg-red-500/15 text-red-300',
};

function Watch() {
    usePoll(3000);
    return null;
}

export default function Backups({ backups, inProgress }: { backups: Paginated<Backup>; inProgress: boolean }) {
    return (
        <Layout title="Backups">
            {inProgress && <Watch />}
            <div className="mb-4 flex items-center justify-between gap-4">
                <p className="text-sm text-white/60">Gzipped Postgres dumps, stored privately in R2. One runs nightly at 3am Toronto time.</p>
                <button
                    disabled={inProgress}
                    onClick={() => router.post('/admin/backups')}
                    className="rounded-md bg-lilac px-4 py-2 text-sm font-medium text-night disabled:opacity-50"
                >
                    {inProgress ? 'Backup in progress…' : 'Back up now'}
                </button>
            </div>

            <div className="overflow-x-auto rounded-xl border border-white/10">
                <table className="w-full text-left text-sm">
                    <thead className="bg-dusk text-white/50">
                        <tr>
                            {['Requested', 'By', 'Status', 'Size', ''].map((h) => (
                                <th key={h} className="px-4 py-3 font-medium">{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-white/5">
                        {backups.data.map((backup) => (
                            <tr key={backup.id}>
                                <td className="px-4 py-3">{date(backup.created_at)}</td>
                                <td className="px-4 py-3 text-white/70">{backup.requested_by ?? '—'}</td>
                                <td className="px-4 py-3">
                                    <span className={`rounded px-1.5 py-0.5 text-xs ${tones[backup.status]}`}>{backup.status}</span>
                                    {backup.error && <p className="mt-1 max-w-md truncate text-xs text-red-300" title={backup.error}>{backup.error}</p>}
                                </td>
                                <td className="px-4 py-3 text-white/70">{size(backup.size_bytes)}</td>
                                <td className="px-4 py-3 text-right">
                                    <div className="flex justify-end gap-3">
                                        {backup.status === 'completed' && (
                                            <a href={`/admin/backups/${backup.id}/download`} className="text-lilac hover:underline">Download</a>
                                        )}
                                        {!['pending', 'running'].includes(backup.status) && (
                                            <button
                                                onClick={() => confirm('Delete this backup and its file?') && router.delete(`/admin/backups/${backup.id}`)}
                                                className="text-white/50 hover:text-red-300"
                                            >
                                                Delete
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                        {backups.data.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-8 text-center text-white/50">No backups yet.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pager prev={backups.prev_page_url} next={backups.next_page_url} page={backups.current_page} last={backups.last_page} />
        </Layout>
    );
}
