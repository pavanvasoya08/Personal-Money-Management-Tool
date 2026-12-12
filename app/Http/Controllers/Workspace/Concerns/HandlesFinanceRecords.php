<?php

namespace App\Http\Controllers\Workspace\Concerns;

use App\Services\Finance\FinanceRuleViolation;
use App\Support\MoneyInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shared controller behaviour for the private financial workspace.
 *
 * - Records are always loaded through ->ownedBy($request->user()): another user's record, or a reference that
 *   does not exist, is simply "not found" (404). No role, user type or admin grant changes that.
 * - Financial rules raised by the services come back to the form as validation messages.
 */
trait HandlesFinanceRecords
{
    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T
     */
    protected function owned(Request $request, string $model, string $key, string $ability = 'view', bool $trashed = false, string $column = 'reference'): Model
    {
        /** @var Builder $query */
        $query = $trashed ? $model::onlyTrashed() : $model::query();
        $record = $query->ownedBy($request->user())->where($column, $key)->firstOrFail();

        // Defence in depth: the record Policy checks the permission key and ownership again.
        Gate::forUser($request->user())->authorize($ability, $record);

        return $record;
    }

    /** Run a change; a broken rule returns to the form with the message next to its field. */
    protected function attempt(Closure $work, Closure $onSuccess): RedirectResponse
    {
        try {
            $result = $work();
        } catch (FinanceRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return $onSuccess($result);
    }

    /** Redirect with a toast. */
    protected function done(string $route, array|string $parameters, string $title, string $message = '', string $tone = 'success'): RedirectResponse
    {
        return redirect()->route($route, $parameters)->with('toasts', [['title' => $title, 'message' => $message, 'tone' => $tone]]);
    }

    /** Strip ₹, grouping commas and spaces from amount fields before validation. */
    protected function cleanAmounts(Request $request, array $fields): void
    {
        $clean = [];
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $clean[$field] = MoneyInput::clean($request->input($field));
            }
        }
        $request->merge($clean);
    }

    protected function perPage(Request $request): int
    {
        return in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;
    }

    /** A LIKE pattern for a search box, with wildcards escaped. */
    protected function like(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($term)).'%';
    }

    protected function inBin(Request $request): bool
    {
        return $request->query('view') === 'deleted';
    }
}
