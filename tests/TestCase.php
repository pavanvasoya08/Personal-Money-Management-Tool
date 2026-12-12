<?php

namespace Tests;

use App\Support\AppSettings;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The account the previous actingAs() signed in, so a change of person starts a fresh session. */
    private mixed $lastActor = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lastActor = null;

        // Settings are cached per process; every test starts from the database values.
        AppSettings::flush();

        // Tests never depend on built front-end assets.
        $this->withoutVite();
    }

    /**
     * Sign in as $user. When a test switches to a different person, the session is flushed first, as a real
     * second sign-in would do: otherwise AuthenticateSession correctly signs out a session whose stored
     * password fingerprint belongs to the previous account, and the request ends in a redirect to login.
     */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $id = $user->getAuthIdentifier();
        if ($this->lastActor !== null && $this->lastActor !== $id) {
            $this->flushSession();
        }
        $this->lastActor = $id;

        return parent::actingAs($user, $guard);
    }
}
