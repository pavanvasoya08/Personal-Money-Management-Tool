<?php

namespace App\Services\Logging;

use App\Http\Controllers\Account\HistoryController;
use App\Models\User;
use App\Services\Obligations\Clock;
use App\Support\UserTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The log queries shared by the screens and their exports (Phase 14), so a file always holds exactly what the
 * screen shows:
 *
 * - myActivity(): the owner's own activity_logs (MRD Part 24, my_activity.*), with area, result and date filters.
 * - adminActivity() / adminLogins(): the approved admin views only — event, user, time, safe reference
 *   (A1-14); an Admin sees Regular Users only (N-1).
 * - adminAudit(): audit_logs; an Admin sees rows about Regular Users only.
 *
 * Dates are the reader's local days (from and to inclusive). Filters take only codes and dates.
 */
final class LogQueries
{
    /** @param  array<string, mixed>  $f */
    public function myActivity(User $user, array $f): Builder
    {
        $q = DB::table('activity_logs')->where('user_id', $user->getKey())
            ->when(self::code($f['area'] ?? null), fn ($w, $area) => $w->where('module', $area))
            ->when(in_array($f['result'] ?? null, ['success', 'failed'], true), fn ($w) => $w->where('result', $f['result']))
            ->when(is_string($f['q'] ?? null) && trim($f['q']) !== '', fn ($w) => $w->where(fn ($s) => $s->where('description', 'like', self::like($f['q']))->orWhere('reference', 'like', self::like($f['q']))->orWhere('record_reference', 'like', self::like($f['q']))));

        return $this->dates($q, 'created_at', $user, $f);
    }

    /** @return array<string, string> module code => label, for the user's own log */
    public function myAreas(User $user): array
    {
        return DB::table('activity_logs')->where('user_id', $user->getKey())->distinct()->orderBy('module')->pluck('module')
            ->mapWithKeys(fn ($m) => [$m => ucfirst(str_replace(['_', '.'], ' ', (string) $m))])->all();
    }

    /** @param  array<string, mixed>  $f */
    public function adminActivity(User $actor, array $f): Builder
    {
        $q = DB::table('admin_activity_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')
            ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at', 'v.safe_reference')
            ->when(! $actor->isSuperAdmin(), fn ($w) => $w->where('u.user_type', 'regular'))
            ->when(self::code($f['event'] ?? null), fn ($w, $event) => $w->where('v.event', $event));
        $this->people($q, $f);

        return $this->dates($q, 'v.created_at', $actor, $f);
    }

    /** @param  array<string, mixed>  $f */
    public function adminLogins(User $actor, array $f): Builder
    {
        $q = DB::table('admin_login_view as v')->leftJoin('users as u', 'u.reference', '=', 'v.user_reference')
            ->select('v.event', 'v.user_reference', 'v.user_full_name', 'v.created_at')
            ->when(! $actor->isSuperAdmin(), fn ($w) => $w->where('u.user_type', 'regular'))
            ->when(array_key_exists((string) ($f['event'] ?? ''), HistoryController::LOGIN_EVENTS), fn ($w) => $w->where('v.event', $f['event']));
        $this->people($q, $f);

        return $this->dates($q, 'v.created_at', $actor, $f);
    }

    /** @param  array<string, mixed>  $f */
    public function adminAudit(User $actor, array $f): Builder
    {
        $q = DB::table('audit_logs as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('users as subject', 'subject.id', '=', 'a.subject_user_id')
            ->select('a.reference', 'a.event', 'a.actor_type', 'a.metadata', 'a.record_reference', 'a.created_at',
                'actor.full_name as actor_name', 'actor.reference as actor_reference', 'subject.full_name as subject_name', 'subject.reference as subject_reference', 'subject.user_type as subject_type')
            ->when(! $actor->isSuperAdmin(), fn ($w) => $w->where('subject.user_type', 'regular'))
            ->when(self::code($f['event'] ?? null), fn ($w, $event) => $w->where('a.event', $event))
            ->when(is_string($f['q'] ?? null) && trim($f['q']) !== '', fn ($w) => $w->where(fn ($s) => $s->where('a.event', 'like', self::like($f['q']))->orWhere('a.reference', 'like', self::like($f['q']))
                ->orWhere('subject.full_name', 'like', self::like($f['q']))->orWhere('subject.reference', 'like', self::like($f['q']))));

        return $this->dates($q, 'a.created_at', $actor, $f);
    }

    /**
     * Event counts for the last $days local days (User activity and security dashboard): admin-visible activity
     * and sign-in events, by event code, within the reader's scope.
     *
     * @return array{activity: array<string, int>, logins: array<string, int>, from: string}
     */
    public function summary(User $actor, int $days, bool $activity, bool $logins): array
    {
        $from = Clock::addDays(Clock::today((string) $actor->getKey()), -($days - 1));
        $f = ['from' => $from];
        $count = fn (Builder $q, string $column) => $q->select(DB::raw($column.' AS event'), DB::raw('COUNT(*) AS n'))->groupBy($column)->pluck('n', 'event')->map(fn ($n) => (int) $n)->sortDesc()->all();

        return [
            'activity' => $activity ? $count($this->adminActivity($actor, $f), 'v.event') : [],
            'logins' => $logins ? $count($this->adminLogins($actor, $f), 'v.event') : [],
            'from' => $from,
        ];
    }

    private function people(Builder $q, array $f): void
    {
        if (is_string($f['q'] ?? null) && trim($f['q']) !== '') {
            $q->where(fn ($s) => $s->where('v.user_full_name', 'like', self::like($f['q']))->orWhere('v.user_reference', 'like', self::like($f['q']))->orWhere('v.event', 'like', self::like($f['q'])));
        }
    }

    private function dates(Builder $q, string $column, User $reader, array $f): Builder
    {
        $tz = Clock::timezone((string) $reader->getKey());
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
        if ($from = $date($f['from'] ?? null)) {
            $q->where($column, '>=', UserTime::toUtc($from.' 00:00', $tz)->format('Y-m-d H:i:s'));
        }
        if ($to = $date($f['to'] ?? null)) {
            $q->where($column, '<', UserTime::toUtc(Clock::addDays($to, 1).' 00:00', $tz)->format('Y-m-d H:i:s'));
        }

        return $q;
    }

    private static function code(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z0-9_.]{1,60}$/', $value) === 1 ? $value : null;
    }

    private static function like(string $term): string
    {
        return '%'.addcslashes(trim($term), '\\%_').'%';
    }
}
