<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who blocked whom. Removing a block lets the two find and invite each other again (it doesn't re-friend them).
 */
class BlockController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim(ltrim((string) $request->query('search'), '@'));

        $blocks = DB::table('blocks')
            ->join('users as blocker', 'blocker.id', '=', 'blocks.blocker_id')
            ->join('users as blocked', 'blocked.id', '=', 'blocks.blocked_id')
            ->when($search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->whereLike('blocker.username', "%{$search}%")
                ->orWhereLike('blocked.username', "%{$search}%")))
            ->select('blocks.id', 'blocks.created_at', 'blocker.username as blocker', 'blocked.username as blocked')
            ->orderByDesc('blocks.id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (object $block) => [
                'id' => $block->id,
                'blocker' => $block->blocker,
                'blocked' => $block->blocked,
                'created_at' => $block->created_at ? Carbon::parse($block->created_at)->toIso8601String() : null,
            ]);

        return Inertia::render('Blocks', ['blocks' => $blocks, 'search' => $search]);
    }

    public function destroy(int $block): RedirectResponse
    {
        abort_unless(DB::table('blocks')->where('id', $block)->delete(), 404);

        return back()->with('success', 'Block removed.');
    }
}
