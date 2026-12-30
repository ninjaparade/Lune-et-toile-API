import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import Layout, { Pager, confirmThen } from '../components/Layout';
import { date, type Paginated } from '../types';

type Block = { id: number; blocker: string; blocked: string; created_at: string | null };

export default function Blocks({ blocks, search }: { blocks: Paginated<Block>; search: string }) {
    const [query, setQuery] = useState(search);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get('/admin/blocks', query ? { search: query } : {}, { preserveState: true });
    };

    return (
        <Layout title="Blocks">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-4">
                <form onSubmit={submit} className="w-full max-w-sm">
                    <input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search a username"
                        className="w-full rounded-md border border-white/15 bg-white/5 px-3 py-2 text-sm outline-none focus:border-lilac"
                    />
                </form>
                <p className="text-sm text-white/50">A block works both ways: neither player can friend, invite or message the other.</p>
            </div>

            <div className="overflow-x-auto rounded-xl border border-white/10">
                <table className="w-full text-left text-sm">
                    <thead className="bg-dusk text-white/50">
                        <tr>
                            {['Blocked by', 'Blocked', 'Since', ''].map((h) => (
                                <th key={h} className="px-4 py-3 font-medium">{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-white/5">
                        {blocks.data.map((block) => (
                            <tr key={block.id}>
                                <td className="px-4 py-3">@{block.blocker}</td>
                                <td className="px-4 py-3">@{block.blocked}</td>
                                <td className="px-4 py-3 text-white/70">{date(block.created_at)}</td>
                                <td className="px-4 py-3 text-right">
                                    <button
                                        onClick={() =>
                                            confirmThen(
                                                `Remove @${block.blocker}'s block on @${block.blocked}? They'll be able to find and invite each other again (they aren't re-friended).`,
                                                () => router.delete(`/admin/blocks/${block.id}`, { preserveScroll: true }),
                                            )
                                        }
                                        className="text-white/50 hover:text-red-300"
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        ))}
                        {blocks.data.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-4 py-8 text-center text-white/50">No blocks.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pager prev={blocks.prev_page_url} next={blocks.next_page_url} page={blocks.current_page} last={blocks.last_page} />
        </Layout>
    );
}
