import { Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import Layout, { Badge, Pager, tones } from '../components/Layout';
import { date, type Paginated } from '../types';

type User = {
    id: number;
    username: string;
    email: string;
    joined_at: string;
    last_seen_at: string | null;
    games: number;
    friends: number;
    is_demo: boolean;
    is_admin: boolean;
    chat_enabled: boolean;
    banned_at: string | null;
    ban_reason: string | null;
};

type Props = {
    users: Paginated<User>;
    search: string;
    stats: { users: number; new_this_week: number; active_games: number; finished_games: number };
};

function ban(user: User) {
    const reason = prompt(
        `Ban @${user.username}? They're signed out everywhere and can't sign in again, their games in progress end as a resignation, ` +
            'and their friends and invitations are removed. The email and username stay taken.\n\nReason (only admins see it):',
    );
    if (reason !== null) router.post(`/admin/users/${user.id}/ban`, { reason: reason || null }, { preserveScroll: true });
}

function unban(user: User) {
    if (confirm(`Let @${user.username} sign in again? Their friends and ended games aren't restored.`)) {
        router.delete(`/admin/users/${user.id}/ban`, { preserveScroll: true });
    }
}

export default function Users({ users, search, stats }: Props) {
    const [query, setQuery] = useState(search);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/admin/users', query ? { search: query } : {}, { preserveState: true });
    };

    return (
        <Layout title="Users">
            <div className="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
                {[
                    ['Players', stats.users],
                    ['New this week', stats.new_this_week],
                    ['Games in progress', stats.active_games],
                    ['Games finished', stats.finished_games],
                ].map(([label, value]) => (
                    <div key={label} className="rounded-xl border border-white/10 bg-dusk p-4">
                        <div className="text-sm text-white/50">{label}</div>
                        <div className="mt-1 text-2xl font-semibold">{value}</div>
                    </div>
                ))}
            </div>

            <form onSubmit={submit} className="mb-4">
                <input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Search username or email"
                    className="w-full max-w-sm rounded-md border border-white/15 bg-white/5 px-3 py-2 text-sm outline-none focus:border-lilac"
                />
            </form>

            <div className="overflow-x-auto rounded-xl border border-white/10">
                <table className="w-full text-left text-sm">
                    <thead className="bg-dusk text-white/50">
                        <tr>
                            {['Player', 'Email', 'Games', 'Friends', 'Joined', 'Last seen', ''].map((h) => (
                                <th key={h} className="px-4 py-3 font-medium">{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-white/5">
                        {users.data.map((user) => (
                            <tr key={user.id} className="hover:bg-white/[0.03]">
                                <td className="px-4 py-3">
                                    <div className="flex items-center gap-2">
                                        @{user.username}
                                        {user.is_admin && <Badge tone={tones.lilac}>admin</Badge>}
                                        {user.is_demo && <Badge tone={tones.muted}>demo</Badge>}
                                        {user.chat_enabled && <Badge tone={tones.green}>chat</Badge>}
                                        {user.banned_at && <Badge tone={tones.red}>banned</Badge>}
                                    </div>
                                    {user.banned_at && (
                                        <p className="mt-1 text-xs text-white/50">
                                            Banned {date(user.banned_at)}
                                            {user.ban_reason && `: ${user.ban_reason}`}
                                        </p>
                                    )}
                                </td>
                                <td className="px-4 py-3 text-white/70">{user.email}</td>
                                <td className="px-4 py-3">
                                    {user.games > 0 ? (
                                        <Link href={`/admin/games?search=${user.username}`} className="text-lilac hover:underline">
                                            {user.games}
                                        </Link>
                                    ) : (
                                        0
                                    )}
                                </td>
                                <td className="px-4 py-3">{user.friends}</td>
                                <td className="px-4 py-3 whitespace-nowrap text-white/70">{date(user.joined_at)}</td>
                                <td className="px-4 py-3 whitespace-nowrap text-white/70">{date(user.last_seen_at)}</td>
                                <td className="px-4 py-3 text-right">
                                    {user.is_admin ? null : user.banned_at ? (
                                        <button onClick={() => unban(user)} className="text-white/50 hover:text-white">Unban</button>
                                    ) : (
                                        <button onClick={() => ban(user)} className="text-white/50 hover:text-red-300">Ban</button>
                                    )}
                                </td>
                            </tr>
                        ))}
                        {users.data.length === 0 && (
                            <tr>
                                <td colSpan={7} className="px-4 py-8 text-center text-white/50">No players found.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pager prev={users.prev_page_url} next={users.next_page_url} page={users.current_page} last={users.last_page} />
        </Layout>
    );
}
