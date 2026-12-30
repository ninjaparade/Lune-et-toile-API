export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type SharedProps = {
    admin: { id: number; username: string } | null;
    openReports: number;
    flash: { success: string | null; error: string | null };
};

/** Admin times are always shown in Pacific time (PST/PDT), whatever the browser's zone. */
const pacific = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Vancouver',
    dateStyle: 'medium',
    timeStyle: 'short',
});
const zone = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Vancouver', timeZoneName: 'short' });

export const date = (iso: string | null) => {
    if (!iso) return '—';
    const when = new Date(iso);
    const label = zone.formatToParts(when).find((part) => part.type === 'timeZoneName')?.value ?? '';
    return `${pacific.format(when)} ${label}`.trim();
};
