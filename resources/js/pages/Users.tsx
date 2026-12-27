import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import Layout, { Pager } from '../components/Layout';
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
};

type Props = {
    users: Paginated<User>;
    search: string;
    stats: { users: number; new_this_week: number; active_games: number; finished_games: number };
};

const Badge = ({ children, tone }: { children: string; tone: string }) => (
    <span className={`rounded px-1.5 py-0.5 text-xs ${tone}`}>{children}</span>
);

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
                            {['Player', 'Email', 'Games', 'Friends', 'Joined', 'Last seen'].map((h) => (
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
                                        {user.is_admin && <Badge tone="bg-lilac/20 text-lilac">admin</Badge>}
                                        {user.is_demo && <Badge tone="bg-white/10 text-white/60">demo</Badge>}
                                        {user.chat_enabled && <Badge tone="bg-emerald-500/15 text-emerald-300">chat</Badge>}
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-white/70">{user.email}</td>
                                <td className="px-4 py-3">{user.games}</td>
                                <td className="px-4 py-3">{user.friends}</td>
                                <td className="px-4 py-3 text-white/70">{date(user.joined_at)}</td>
                                <td className="px-4 py-3 text-white/70">{date(user.last_seen_at)}</td>
                            </tr>
                        ))}
                        {users.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-8 text-center text-white/50">No players found.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pager prev={users.prev_page_url} next={users.next_page_url} page={users.current_page} last={users.last_page} />
        </Layout>
    );
}
