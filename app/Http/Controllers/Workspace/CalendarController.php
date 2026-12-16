<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Reporting\FinancialCalendar;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The financial calendar: one month of the signed-in user's transactions and dates to watch (?month=YYYY-MM,
 * ?day=YYYY-MM-DD for the day panel). Read only: nothing here creates or changes a record.
 */
class CalendarController extends Controller
{
    public function __invoke(Request $request, FinancialCalendar $calendar): View
    {
        $user = $request->user();
        $month = FinancialCalendar::month($request->query('month'), (string) $user->getKey());
        $data = $calendar->for($user, $month);
        $day = (string) $request->query('day', '');
        if (! isset($data['days'][$day])) {
            $day = isset($data['days'][$data['today']]) ? $data['today'] : $month.'-01';
        }

        return view('workspace.calendar.index', ['cal' => $data, 'day' => $day]);
    }
}
