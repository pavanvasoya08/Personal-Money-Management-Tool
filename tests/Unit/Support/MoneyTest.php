<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use App\Support\MoneyInput;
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

    public function test_exact_subtraction_negation_and_percentages(): void
    {
        $this->assertSame('104999.45', Money::subtract('150000.00', '45000.55'));
        $this->assertSame('-150.10', Money::subtract('100', '250.10'));
        $this->assertSame('0.00', Money::subtract('0.10', '0.1'));
        $this->assertSame('250.50', Money::negate('-250.5'));
        $this->assertSame('-250.50', Money::negate('250.50'));
        $this->assertSame('0.00', Money::negate('0'));
        $this->assertSame(30, Money::percentOf('45000.00', '150000.00'));
        $this->assertSame(0, Money::percentOf('-5.00', '100.00'));
        $this->assertSame(0, Money::percentOf('5.00', '0.00'));
        $this->assertSame(133, Money::percentOf('200.00', '150.00'));
    }

    public function test_form_amounts_are_cleaned_but_never_converted_to_float(): void
    {
        $this->assertSame('123456.50', MoneyInput::clean(' ₹1,23,456.50 '));
        $this->assertSame('-250', MoneyInput::clean('−250'));
        $this->assertNull(MoneyInput::clean('  '));
        $this->assertMatchesRegularExpression(MoneyInput::POSITIVE, '0.01');
        $this->assertDoesNotMatchRegularExpression(MoneyInput::POSITIVE, '0.00');
        $this->assertDoesNotMatchRegularExpression(MoneyInput::POSITIVE, '00');
        $this->assertDoesNotMatchRegularExpression(MoneyInput::POSITIVE, '1.234');
        $this->assertDoesNotMatchRegularExpression(MoneyInput::POSITIVE, '12345678901234');
        $this->assertMatchesRegularExpression(MoneyInput::SIGNED, '-9999999999999.99');
    }

    public function test_add_and_compare_work_in_exact_paise(): void
    {
        $this->assertSame('-1.15', Money::add('1.10', '-2.25'));
        $this->assertSame(0, Money::compare('100', '100.00'));
        $this->assertSame(-1, Money::compare('99.99', '100'));
    }

    public function test_allocate_shares_in_proportion_with_the_rounding_on_the_largest_share(): void
    {
        $this->assertSame(['750.00', '250.00'], Money::allocate('1000.00', ['4500.00', '1500.00']));            // T-14
        $this->assertSame(['33.34', '33.33', '33.33'], Money::allocate('100.00', ['1000.00', '1000.00', '1000.00'])); // T-15
        $this->assertSame(['a' => '0.01', 'b' => '0.01', 'c' => '0.03'], Money::allocate('0.05', ['a' => '1.00', 'b' => '1.00', 'c' => '3.00']));
        // Large amounts never overflow.
        $this->assertSame(['4500000000000.00', '5499999999999.99'], Money::allocate('9999999999999.99', ['4500000000000.00', '5499999999999.99']));
        $this->expectException(InvalidArgumentException::class);
        Money::allocate('1.00', []);
    }
}
