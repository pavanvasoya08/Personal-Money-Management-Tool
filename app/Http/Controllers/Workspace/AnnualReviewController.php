<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Reporting\AnnualReview;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Annual financial review (annual_review.view), calculated live for a financial or calendar year; own records only. */
class AnnualReviewController extends Controller
{
    public function __invoke(Request $request, AnnualReview $review): View
    {
        $user = $request->user();
        $year = $review->year($request->query(), (string) $user->getKey());

        return view('workspace.annual-review.index', ['year' => $year, 'r' => $review->for($user, $year['period'])]);
    }
}
