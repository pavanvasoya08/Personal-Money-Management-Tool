<?php

namespace Tests\Unit\Support;

use App\Logging\RedactSensitiveContext;
use PHPUnit\Framework\TestCase;

class RedactSensitiveContextTest extends TestCase
{
    public function test_secrets_and_financial_details_never_reach_technical_logs(): void
    {
        $redacted = RedactSensitiveContext::redact([
            'user_reference' => 'USR-000004',
            'password' => 'fixture-secret',
            'otp' => '123456',
            'request' => ['amount' => '3245.60', 'description' => 'Weekly groceries', 'token' => 'abc', 'type' => 'expense'],
        ]);

        $this->assertSame('USR-000004', $redacted['user_reference']);
        $this->assertSame('[redacted]', $redacted['password']);
        $this->assertSame('[redacted]', $redacted['otp']);
        $this->assertSame('[redacted]', $redacted['request']['amount']);
        $this->assertSame('[redacted]', $redacted['request']['description']);
        $this->assertSame('[redacted]', $redacted['request']['token']);
        $this->assertSame('expense', $redacted['request']['type']);
    }
}
