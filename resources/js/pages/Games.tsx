import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import Layout, { Badge, Pager, confirmThen, tones } from '../components/Layout';
import { date, type Paginated } from '../types';

export type GameRow = {
    uid: string;
    type: 'chess' | 'cribbage';
    status: 'waiting' | 'active' | 'finished';
    result: string | null;
    termination: string | null;
    white: string | null;
    black: string | null;
    invited: string | null;
    progress: string | null;
    messages: number;
    created_at: string;
    updated_at: string;
};

type Filters = { search: string; type: string | null; status: string | null };

export const statusTone = { waiting: tones.amber, active: tones.sky, finished: tones.muted };

/** "1-0 · resignation", "ended (admin)", or nothing while it's being played. */
export function outcome(game: GameRow) {
    if (game.status !== 'finished') return null;
    if (game.result === '*') return `no result${game.termination ? ` (${game.termination})` : ''}`;
    return [game.result, game.termination].filter(Boolean).join(' · ');
}

export const handle = (username: string | null) => (username ? `@${username}` : '—');

export default function Games({ games, filters }: { games: Paginated<GameRow>; filters: Filters }) {
    const [query, setQuery] = useState(filters.search);
    const apply = (changes: Partial<Filters>) => {
        const next = { ...filters, search: query, ...changes };
        router.get('/admin/games', Object.fromEntries(Object.entries(next).filter(([, value]) => value)), { preserveState: true });
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        apply({});
    };
    const select = 'rounded-md border border-white/15 bg-white/5 px-3 py-2 text-sm outline-none focus:border-lilac';

    return (
        <Layout title="Games">
            <form onSubmit={submit} className="mb-4 flex flex-wrap gap-3">
                <input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Search a player or game ID"
                    className="w-full max-w-sm rounded-md border border-white/15 bg-white/5 px-3 py-2 text-sm outline-none focus:border-lilac"
                />
                <select value={filters.type ?? ''} onChange={(e) => apply({ type: e.target.value || null })} className={select}>
                    <option value="">Chess and cribbage</option>
                    <option value="chess">Chess</option>
                    <option value="cribbage">Cribbage</option>
                </select>
                <select value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || null })} className={select}>
                    <option value="">Any status</option>
                    <option value="waiting">Waiting</option>
                    <option value="active">In progress</option>
                    <option value="finished">Finished</option>
                </select>
            </form>

            <div className="overflow-x-auto rounded-xl border border-white/10">
                <table className="w-full text-left text-sm">
                    <thead className="bg-dusk text-white/50">
                        <tr>
                            {['Game', 'Players', 'Status', 'Progress', 'Chat', 'Started', 'Last change', ''].map((h) => (
                                <th key={h} className="px-4 py-3 font-medium">{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-white/5">
                        {games.data.map((game) => (
                            <tr key={game.uid} className="hover:bg-white/[0.03]">
                                <td className="px-4 py-3">
                                    <Link href={`/admin/games/${game.uid}`} className="text-lilac hover:underline">
                                        {game.type === 'chess' ? 'Chess' : 'Cribbage'}
                                    </Link>
                                    <div className="font-mono text-xs text-white/40">{game.uid.slice(-8)}</div>
                                </td>
                                <td className="px-4 py-3">
                                    {handle(game.white)} <span className="text-white/40">vs</span> {handle(game.black)}
                                    {game.invited && <div className="text-xs text-white/50">invited {handle(game.invited)}</div>}
                                </td>
                                <td className="px-4 py-3">
                                    <Badge tone={statusTone[game.status]}>{game.status}</Badge>
                                    {outcome(game) && <div className="mt-1 text-xs text-white/50">{outcome(game)}</div>}
                                </td>
                                <td className="px-4 py-3 whitespace-nowrap text-white/70">{game.progress ?? '—'}</td>
                                <td className="px-4 py-3 text-white/70">{game.messages || '—'}</td>
                                <td className="px-4 py-3 whitespace-nowrap text-white/70">{date(game.created_at)}</td>
                                <td className="px-4 py-3 whitespace-nowrap text-white/70">{date(game.updated_at)}</td>
                                <td className="px-4 py-3 text-right">
                                    <button
                                        onClick={() =>
                                            confirmThen(`Delete this ${game.type} game and its chat for both players? This can't be undone.`, () =>
                                                router.delete(`/admin/games/${game.uid}`, { preserveScroll: true }),
                                            )
                                        }
                                        className="text-white/50 hover:text-red-300"
                                    >
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {games.data.length === 0 && (
                            <tr>
                                <td colSpan={8} className="px-4 py-8 text-center text-white/50">No games found.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pager prev={games.prev_page_url} next={games.next_page_url} page={games.current_page} last={games.last_page} />
        </Layout>
    );
}
