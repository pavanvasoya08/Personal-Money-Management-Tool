<?php

namespace Tests\Unit\Support;

use App\Support\DisplayReference;
use App\View\FormField;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DisplayReferenceTest extends TestCase
{
    public function test_six_digit_references_growing_to_seven(): void
    {
        $this->assertSame('TXN-000042', DisplayReference::format('TXN', 42));
        $this->assertSame('TXN-1000000', DisplayReference::format('TXN', 1000000));
        $this->assertSame(['prefix' => 'ACC', 'number' => 12], DisplayReference::parse('ACC-000012'));
    }

    public function test_validation(): void
    {
        $this->assertTrue(DisplayReference::isValid('USR-000001'));
        $this->assertFalse(DisplayReference::isValid('TXN-1'));
        $this->assertFalse(DisplayReference::isValid('XYZ-000001'));
        $this->expectException(InvalidArgumentException::class);
        DisplayReference::format('XYZ', 1);
    }

    public function test_form_field_names(): void
    {
        $this->assertSame('splits-0-amount', FormField::id('splits[0][amount]'));
        $this->assertSame('splits.0.amount', FormField::errorKey('splits[0][amount]'));
        $this->assertSame('tags', FormField::errorKey('tags[]'));
    }
}
