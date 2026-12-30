import { Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Layout, { Badge, confirmThen, tones } from '../components/Layout';
import { date } from '../types';
import { handle, outcome, statusTone, type GameRow } from './Games';

type CribbageState = {
    target?: number;
    phase?: string;
    round?: number;
    dealer?: 'white' | 'black';
    scores?: { white: number; black: number };
    starter?: string | null;
    hands?: { white?: string[]; black?: string[] };
    /** The four cards each player kept after the discard (their hand empties as they peg). */
    kept?: { white?: string[]; black?: string[] };
    crib?: string[];
    [key: string]: unknown;
};

type Props = {
    game: GameRow & { created_by: string | null; moves: string[]; state: CribbageState | null };
    messages: { id: number; from: string | null; body: string; at: string }[];
    reports: { id: number; reason: string; reported: string; at: string; resolved: boolean }[];
};

const Card = ({ title, children }: { title: string; children: ReactNode }) => (
    <section className="rounded-xl border border-white/10 bg-dusk/40 p-5">
        <h2 className="mb-3 text-sm font-medium text-white/50">{title}</h2>
        {children}
    </section>
);

const Row = ({ label, children }: { label: string; children: ReactNode }) => (
    <div className="flex gap-4 py-1 text-sm">
        <dt className="w-28 shrink-0 text-white/50">{label}</dt>
        <dd>{children}</dd>
    </div>
);

const Player = ({ username }: { username: string | null }) =>
    username ? (
        <Link href={`/admin/users?search=${username}`} className="text-lilac hover:underline">
            @{username}
        </Link>
    ) : (
        <span className="text-white/40">—</span>
    );

/** "1. e2e4 e7e5  2. g1f3 …" */
function MoveList({ moves }: { moves: string[] }) {
    if (moves.length === 0) return <p className="text-sm text-white/50">No moves yet.</p>;
    const pairs = Array.from({ length: Math.ceil(moves.length / 2) }, (_, i) => moves.slice(i * 2, i * 2 + 2));
    return (
        <ol className="grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-sm sm:grid-cols-4">
            {pairs.map((pair, i) => (
                <li key={i}>
                    <span className="text-white/40">{i + 1}.</span> {pair.join(' ')}
                </li>
            ))}
        </ol>
    );
}

function CribbageSummary({ state, game }: { state: CribbageState; game: Props['game'] }) {
    const seat = (s: 'white' | 'black') => handle(game[s]);
    return (
        <>
            <dl>
                <Row label="Playing to">{state.target ?? 121}</Row>
                {state.phase && <Row label="Phase">{state.phase}{state.round ? `, hand ${state.round}` : ''}</Row>}
                {state.scores && (
                    <Row label="Score">
                        {seat('white')} {state.scores.white}, {seat('black')} {state.scores.black}
                    </Row>
                )}
                {state.dealer && <Row label="Dealer">{seat(state.dealer)}</Row>}
                {state.starter && <Row label="Starter">{state.starter}</Row>}
                {(['white', 'black'] as const).map((s) => {
                    const cards = state.hands?.[s]?.length ? state.hands[s] : state.kept?.[s];
                    return cards ? <Row key={s} label={`${seat(s)} hand`}>{cards.join(' ') || '—'}</Row> : null;
                })}
                {state.crib && <Row label="Crib">{state.crib.join(' ') || '—'}</Row>}
            </dl>
            <details className="mt-4">
                <summary className="cursor-pointer text-sm text-white/50 hover:text-white">Full state</summary>
                <pre className="mt-2 max-h-96 overflow-auto rounded-md bg-night p-3 text-xs text-white/70">{JSON.stringify(state, null, 2)}</pre>
            </details>
        </>
    );
}

export default function Game({ game, messages, reports }: Props) {
    const name = game.type === 'chess' ? 'Chess' : 'Cribbage';

    return (
        <Layout title={`${name} game`}>
            <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                <Link href="/admin/games" className="text-sm text-white/60 hover:text-white">← All games</Link>
                <div className="flex gap-3">
                    {game.status === 'active' && (
                        <button
                            onClick={() =>
                                confirmThen('End this game with no result? Both players see "Game ended" and it won\'t count in their records.', () =>
                                    router.post(`/admin/games/${game.uid}/end`, {}, { preserveScroll: true }),
                                )
                            }
                            className="rounded-md bg-white/10 px-4 py-2 text-sm hover:bg-white/15"
                        >
                            End game
                        </button>
                    )}
                    <button
                        onClick={() =>
                            confirmThen('Delete this game and its chat for both players? This can\'t be undone.', () =>
                                router.delete(`/admin/games/${game.uid}`),
                            )
                        }
                        className="rounded-md bg-red-500/15 px-4 py-2 text-sm text-red-300 hover:bg-red-500/25"
                    >
                        Delete game
                    </button>
                </div>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card title="Game">
                    <dl>
                        <Row label="Status">
                            <Badge tone={statusTone[game.status]}>{game.status}</Badge>
                            {outcome(game) && <span className="ml-2 text-white/70">{outcome(game)}</span>}
                        </Row>
                        <Row label={game.type === 'chess' ? 'White' : 'Seat 1'}><Player username={game.white} /></Row>
                        <Row label={game.type === 'chess' ? 'Black' : 'Seat 2'}><Player username={game.black} /></Row>
                        {game.invited && <Row label="Invited"><Player username={game.invited} /></Row>}
                        <Row label="Created by"><Player username={game.created_by} /></Row>
                        <Row label="Started">{date(game.created_at)}</Row>
                        <Row label="Last change">{date(game.updated_at)}</Row>
                        <Row label="Game ID"><span className="font-mono text-xs">{game.uid}</span></Row>
                    </dl>
                </Card>

                <Card title={game.type === 'chess' ? `Moves (${game.moves.length})` : 'Cards'}>
                    {game.type === 'chess' ? (
                        <MoveList moves={game.moves} />
                    ) : game.state ? (
                        <CribbageSummary state={game.state} game={game} />
                    ) : (
                        <p className="text-sm text-white/50">Not dealt yet.</p>
                    )}
                </Card>

                <Card title={`Chat (${messages.length})`}>
                    {messages.length === 0 ? (
                        <p className="text-sm text-white/50">No messages.</p>
                    ) : (
                        <ul className="max-h-96 space-y-2 overflow-auto text-sm">
                            {messages.map((message) => (
                                <li key={message.id}>
                                    <span className="text-white/50">{handle(message.from)}</span>{' '}
                                    <span className="text-xs text-white/30">{date(message.at)}</span>
                                    <p className="whitespace-pre-wrap">{message.body}</p>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card title={`Reports (${reports.length})`}>
                    {reports.length === 0 ? (
                        <p className="text-sm text-white/50">Nobody has reported this game.</p>
                    ) : (
                        <ul className="space-y-2 text-sm">
                            {reports.map((report) => (
                                <li key={report.id} className="flex flex-wrap items-center gap-2">
                                    <Link href="/admin/reports?show=all" className="text-lilac hover:underline">#{report.id}</Link>
                                    @{report.reported} for {report.reason.replace(/_/g, ' ')}
                                    <Badge tone={report.resolved ? tones.muted : tones.amber}>{report.resolved ? 'resolved' : 'open'}</Badge>
                                    <span className="text-xs text-white/40">{date(report.at)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </Layout>
    );
}
