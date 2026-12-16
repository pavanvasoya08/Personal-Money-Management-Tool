<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Reminder;
use App\Services\Obligations\Clock;
use App\Services\Reminders\ReminderEngine;
use App\Services\Reminders\ReminderManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The Reminder System (REM; MRD Part 14, A1-07, D-14), permission reminders.*. */
class RemindersController extends Controller
{
    use HandlesFinanceRecords;

    public const TABS = ['active' => 'On', 'completed' => 'Done', 'cancelled' => 'Stopped'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'active';
        $kind = (string) $request->query('kind');
        $sources = array_flip(ReminderEngine::SOURCES);
        $reminders = ($bin ? Reminder::onlyTrashed() : Reminder::query())->ownedBy($user)
            ->when(! $bin, fn ($q) => $q->whereIn('status', $tab === 'active' ? ReminderEngine::ACTIVE : [$tab]))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $this->like((string) $request->query('q')))->orWhere('reference', 'like', $this->like((string) $request->query('q')))))
            ->when(isset($sources[$kind]), fn ($q) => $q->whereNotNull($sources[$kind]))
            ->when($kind === 'custom', fn ($q) => $q->whereNull(array_keys(ReminderEngine::SOURCES)))
            ->orderBy($tab === 'active' ? 'due_date' : 'updated_at', $tab === 'active' ? 'asc' : 'desc')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();
        $ids = $reminders->getCollection()->modelKeys();

        return view('workspace.reminders.index', [
            'reminders' => $reminders, 'bin' => $bin, 'tab' => $tab, 'today' => Clock::today((string) $user->getKey()),
            'lastSent' => DB::table('reminder_dispatches')->whereIn('reminder_id', $ids)->groupBy('reminder_id')->selectRaw('reminder_id, MAX(sent_at) AS at')->pluck('at', 'reminder_id'),
            'timing' => Clock::reminderTiming((string) $user->getKey()),
        ]);
    }

    public function create(Request $request): View
    {
        return view('workspace.reminders.form', ['reminder' => null, 'timing' => Clock::reminderTiming((string) $request->user()->getKey()), 'today' => Clock::today((string) $request->user()->getKey())]);
    }

    public function store(Request $request, ReminderManager $reminders): RedirectResponse
    {
        $this->cleanAmounts($request, ['amount_due']);
        $data = $request->validate($this->rules(true));

        return $this->attempt(fn () => $reminders->create($request->user(), $data),
            fn (Reminder $r) => $this->done('workspace.reminders.index', [], 'Reminder added', 'You will be reminded about '.$r->title.'.'));
    }

    public function edit(Request $request, string $reference): View
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'update');

        return view('workspace.reminders.form', ['reminder' => $reminder, 'timing' => Clock::reminderTiming((string) $request->user()->getKey()), 'today' => Clock::today((string) $request->user()->getKey())]);
    }

    public function update(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'update');
        $this->cleanAmounts($request, ['amount_due']);
        $data = $request->validate($this->rules(ReminderEngine::kind($reminder) === 'custom'));

        return $this->attempt(fn () => $reminders->update($request->user(), $reminder, $data),
            fn () => $this->done('workspace.reminders.index', [], 'Reminder saved'));
    }

    public function complete(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'update');

        return $this->attempt(fn () => $reminders->markDone($request->user(), $reminder),
            fn () => back()->with('toasts', [['title' => 'Marked done', 'message' => 'No more reminders will be sent for '.$reminder->title.'.', 'tone' => 'success']]));
    }

    public function stop(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'update');

        return $this->attempt(fn () => $reminders->stop($request->user(), $reminder),
            fn () => back()->with('toasts', [['title' => 'Reminder stopped', 'message' => 'You can resume it from the Stopped tab.', 'tone' => 'success']]));
    }

    public function resume(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'update');

        return $this->attempt(fn () => $reminders->resume($request->user(), $reminder),
            fn () => back()->with('toasts', [['title' => 'Reminder resumed', 'tone' => 'success']]));
    }

    public function destroy(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'delete');

        return $this->attempt(fn () => $reminders->delete($request->user(), $reminder),
            fn () => $this->done('workspace.reminders.index', [], 'Moved to the Recycle Bin'));
    }

    public function restore(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $reminders->restore($request->user(), $reminder),
            fn () => $this->done('workspace.reminders.index', [], 'Reminder restored'));
    }

    public function forceDelete(Request $request, ReminderManager $reminders, string $reference): RedirectResponse
    {
        $reminder = $this->owned($request, Reminder::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $reminders->forceDelete($request->user(), $reminder),
            fn () => $this->done('workspace.reminders.index', ['view' => 'deleted'], 'Deleted permanently'));
    }

    /** @return array<string, mixed> */
    private function rules(bool $custom): array
    {
        $timing = ['lead_days' => ['nullable', 'integer', 'between:0,60'], 'overdue_repeat_days' => ['nullable', 'integer', 'between:1,60']];

        return $custom ? $timing + [
            'title' => ['required', 'string', 'max:200'],
            'amount_due' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999999.99', 'decimal:0,2'],
            'due_date' => ['required', 'date_format:Y-m-d'],
        ] : $timing;
    }
}
