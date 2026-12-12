<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Logging\LoginHistoryRecorder;
use Illuminate\Auth\Events\Logout;

class RecordLogout
{
    public function __construct(private readonly LoginHistoryRecorder $logins) {}

    public function handle(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->logins->record('logout', $event->user);
        }
    }
}
