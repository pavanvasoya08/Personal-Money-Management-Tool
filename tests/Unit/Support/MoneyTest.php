<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            'hundreds' => ['999', '₹999.00'],
            'thousand' => ['1000', '₹1,000.00'],
            'lakh' => ['112500', '₹1,12,500.00'],
            'ten lakh with paise' => ['1968700.5', '₹19,68,700.50'],
            'crore and beyond' => ['123456789012.34', '₹1,23,45,67,89,012.34'],
            'integer rupees' => [2500, '₹2,500.00'],
            'paise only' => ['0.5', '₹0.50'],
            'negative' => ['-500.00', "\u{2212}₹500.00"],
            'negative zero' => ['-0.00', '₹0.00'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_formats_inr_with_indian_grouping(string|int $amount, string $expected): void
    {
        $this->assertSame($expected, Money::format($amount));
    }

    public function test_signed_format_marks_direction_without_colour(): void
    {
        $this->assertSame('+₹250.00', Money::format('250', signed: true));
        $this->assertSame('₹0.00', Money::format('0', signed: true));
    }

    public function test_normalises_to_two_decimals(): void
    {
        $this->assertSame('7.10', Money::normalize('007.1'));
        $this->assertTrue(Money::isNegative('-0.01'));
    }

    public function test_rejects_values_that_are_not_exact_inr_decimals(): void
    {
        foreach (['1.005', '1e3', '12,500', 'abc', ''] as $bad) {
            try {
                Money::format($bad);
                $this->fail("Accepted {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
