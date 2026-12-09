<?php

namespace Tests\Unit\Support;

use App\Support\FinancialYear;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FinancialYearTest extends TestCase
{
    public function test_april_financial_year_is_the_default(): void
    {
        $fy = FinancialYear::containing(new DateTimeImmutable('2026-12-09'));

        $this->assertSame('FY 2026-27', $fy->label());
        $this->assertSame('2026-04-01 00:00:00', $fy->start->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-31 23:59:59', $fy->end->format('Y-m-d H:i:s'));
    }

    public function test_boundaries(): void
    {
        $this->assertSame('FY 2026-27', FinancialYear::containing(new DateTimeImmutable('2027-03-31'))->label());
        $this->assertSame('FY 2027-28', FinancialYear::containing(new DateTimeImmutable('2027-04-01'))->label());
        $this->assertSame('FY 2025-26', FinancialYear::containing(new DateTimeImmutable('2026-12-09'))->previous()->label());
    }

    public function test_user_selected_start_month(): void
    {
        $this->assertSame('FY 2026', FinancialYear::containing(new DateTimeImmutable('2026-12-09'), 1)->label());
        $this->assertSame('2028-02-29', FinancialYear::containing(new DateTimeImmutable('2028-02-29'), 3)->end->format('Y-m-d'));
        $this->assertTrue(FinancialYear::containing(new DateTimeImmutable('2026-12-09'))->contains(new DateTimeImmutable('2027-01-15')));
    }

    public function test_rejects_an_invalid_month(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FinancialYear::containing(new DateTimeImmutable('2026-12-09'), 13);
    }
}
