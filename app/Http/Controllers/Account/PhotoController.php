<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Profile photos live on the private disk and are served only to their owner, or to an administrator who may
 * view that account's profile (I-7). Never cached by shared caches.
 */
class PhotoController extends Controller
{
    public function show(Request $request, string $reference): Response
    {
        $user = User::query()->where('reference', $reference)->firstOrFail();
        $viewer = $request->user();

        abort_unless($viewer->is($user) || Gate::forUser($viewer)->allows('view', $user), 404);
        abort_if($user->profile_photo_path === null || ! Storage::disk('local')->exists($user->profile_photo_path), 404);

        return Storage::disk('local')->response($user->profile_photo_path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
