<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Obligations\Clock;
use App\Services\Records\RecycleBin;
use App\Support\UserTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The central Recycle Bin (recycle_bin.*; MRD Part 25). Lists only the signed-in user's own deleted records of
 * modules they may view; every action is re-checked per record in RecycleBin (ownership, recycle_bin.* and
 * the module's own restore / permanent-delete key). Bulk permanent deletion and Empty Recycle Bin need the
 * typed word DELETE (matrix note 7).
 */
class RecycleBinController extends Controller
{
    public const SORTS = ['deleted_desc' => 'Most recently deleted', 'deleted_asc' => 'Expiring soonest', 'name' => 'Name'];

    public function index(Request $request, RecycleBin $bin): View
    {
        $user = $request->user();
        [$type, $from, $to] = $this->filters($request);
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'deleted_desc';
        $query = $bin->query($user, $type, (string) $request->query('q'), $from, $to);
        $total = (clone $query)->count();
        match ($sort) {
            'deleted_asc' => $query->orderBy('deleted_at'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('deleted_at'),
        };
        $rows = $query->orderBy('id')->paginate(in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25)->withQueryString();

        return view('workspace.recycle-bin.index', [
            'rows' => $rows, 'total' => $total, 'sort' => $sort,
            'types' => array_intersect_key(array_map(fn ($t) => $t[1], RecycleBin::TYPES), array_flip($bin->visibleTypes($user))),
            'today' => Clock::today((string) $user->getKey()),
            'timezone' => Clock::timezone((string) $user->getKey()),
        ]);
    }

    public function restore(Request $request, RecycleBin $bin): RedirectResponse
    {
        return $this->report($request, $bin->restore($request->user(), $this->keys($request, $bin)), 'restored');
    }

    public function destroy(Request $request, RecycleBin $bin): RedirectResponse
    {
        $keys = $this->keys($request, $bin);
        if (count($keys) > 1 && $request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'Type DELETE to delete several records permanently.']);
        }

        return $this->report($request, $bin->forceDelete($request->user(), $keys), 'deleted permanently');
    }

    public function empty(Request $request, RecycleBin $bin): RedirectResponse
    {
        if ($request->input('confirmation') !== 'DELETE') {
            return back()->withErrors(['confirmation' => 'Type DELETE to empty the Recycle Bin.']);
        }

        return $this->report($request, $bin->forceDelete($request->user(), $bin->allKeys($request->user())), 'deleted permanently');
    }

    /** The selected keys, or every record matching the filters ("Select all"). @return list<string> */
    private function keys(Request $request, RecycleBin $bin): array
    {
        if ($request->boolean('all')) {
            [$type, $from, $to] = $this->filters($request);

            return $bin->query($request->user(), $type, (string) $request->input('q'), $from, $to)->get(['type', 'id'])->map(fn ($r) => $r->type.':'.$r->id)->all();
        }
        $keys = array_values(array_filter((array) $request->input('keys', []), 'is_string'));
        abort_if($keys === [] || count($keys) > 500, 422, 'Choose up to 500 records.');

        return $keys;
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} type and the deleted-date range in UTC */
    private function filters(Request $request): array
    {
        $type = array_key_exists((string) $request->input('type'), RecycleBin::TYPES) ? (string) $request->input('type') : null;
        $tz = Clock::timezone((string) $request->user()->getKey());
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input($key)) === 1 ? (string) $request->input($key) : null;
        $from = $date('from') ? UserTime::toUtc($date('from').' 00:00', $tz)->format('Y-m-d H:i:s') : null;
        $to = $date('to') ? UserTime::toUtc(Clock::addDays((string) $date('to'), 1).' 00:00', $tz)->format('Y-m-d H:i:s') : null;

        return [$type, $from, $to];
    }

    /** @param  array{done: list<string>, failed: list<array{0: string, 1: string}>}  $result */
    private function report(Request $request, array $result, string $verb): RedirectResponse
    {
        $toasts = [];
        if ($result['done'] !== []) {
            $toasts[] = ['title' => count($result['done']).' '.(count($result['done']) === 1 ? 'record' : 'records').' '.$verb, 'message' => implode(', ', array_slice($result['done'], 0, 5)).(count($result['done']) > 5 ? '…' : ''), 'tone' => 'success'];
        }
        $redirect = redirect()->route('workspace.recycle-bin', $request->only(['type', 'q', 'from', 'to', 'sort']));
        if ($result['failed'] !== []) {
            return $redirect->with('toasts', $toasts)->with('binFailures', $result['failed']);
        }

        return $redirect->with('toasts', $toasts);
    }
}
