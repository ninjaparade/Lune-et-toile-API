<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Player reports from the apps, with the chat as it was when reported. Open ones first.
 */
class ReportController extends Controller
{
    private const FILTERS = ['open', 'resolved', 'all'];

    public function index(Request $request): Response
    {
        $filter = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'open';

        $reports = Report::query()
            ->with(['reporter:id,username', 'reported:id,username,banned_at,deleted_at', 'game:id,uid'])
            ->when($filter === 'open', fn (Builder $q) => $q->whereNull('resolved_at'))
            ->when($filter === 'resolved', fn (Builder $q) => $q->whereNotNull('resolved_at'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Report $report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'details' => $report->details,
                'reporter' => $report->reporter?->username,
                'reported' => [
                    'id' => $report->reported?->id,
                    // As reported; the player may have changed it or deleted the account since.
                    'username' => $report->reported_username,
                    'current' => $report->reported?->username,
                    'banned' => (bool) $report->reported?->isBanned(),
                    'deleted' => (bool) $report->reported?->trashed(),
                ],
                'game' => $report->game?->uid,
                'messages' => $report->messages ?? [],
                'created_at' => $report->created_at?->toIso8601String(),
                'resolved_at' => $report->resolved_at?->toIso8601String(),
            ]);

        return Inertia::render('Reports', ['reports' => $reports, 'show' => $filter]);
    }

    public function update(Request $request, Report $report): RedirectResponse
    {
        $resolved = $request->validate(['resolved' => ['required', 'boolean']])['resolved'];
        $report->forceFill(['resolved_at' => $resolved ? now() : null])->save();

        return back()->with('success', $resolved ? 'Report resolved.' : 'Report reopened.');
    }

    public function destroy(Report $report): RedirectResponse
    {
        $report->delete();

        return back()->with('success', 'Report deleted.');
    }
}
