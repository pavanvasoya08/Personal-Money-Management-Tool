<?php

namespace Tests\Unit\Support;

use App\Support\UserTime;
use PHPUnit\Framework\TestCase;

class UserTimeTest extends TestCase
{
    public function test_utc_storage_is_shown_in_the_users_timezone(): void
    {
        $this->assertSame('2026-02-05 02:00', UserTime::toLocal('2026-02-04 20:30:00', 'Asia/Kolkata')->format('Y-m-d H:i'));
        $this->assertSame('09 Dec 2026, 09:30 AM', UserTime::formatDateTime('2026-12-09 04:00:00', 'Asia/Kolkata'));
        $this->assertSame('12 Dec 2026, 02:21 PM', UserTime::formatDateTime('2026-12-12 08:51:00', 'Asia/Kolkata'));
    }

    public function test_user_input_is_stored_as_utc(): void
    {
        $this->assertSame('2026-02-04 20:30', UserTime::toUtc('2026-02-05 02:00', 'Asia/Kolkata')->format('Y-m-d H:i'));
        $this->assertSame('UTC', UserTime::toUtc('2026-02-05 02:00', 'Asia/Kolkata')->getTimezone()->getName());
    }

    public function test_local_day_bounds_in_utc(): void
    {
        $this->assertSame('2026-11-30 18:30:00', UserTime::localDayStartUtc('2026-12-01', 'Asia/Kolkata')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 23:59:59', UserTime::localDayEndUtc('2026-12-31', 'Europe/London')->format('Y-m-d H:i:s'));
    }
}
