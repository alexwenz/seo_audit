<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Run;

final class RunBudgetTest extends TestCase
{
    public function testUnlimitedBudgetContinuesWhilePagesRemain(): void
    {
        $this->assertTrue(Run::shouldContinue(1000, 999_999, 0, 5));
    }

    public function testNothingRemainingStops(): void
    {
        $this->assertFalse(Run::shouldContinue(1000, 1000, 0, 0));
        $this->assertFalse(Run::shouldContinue(1000, 1001, 300, 0));
    }

    public function testBudgetNotYetUsedUpContinues(): void
    {
        $this->assertTrue(Run::shouldContinue(1000, 1299, 300, 1));
    }

    public function testNegativeBudgetCountsAsUnlimited(): void
    {
        // Vertrag: alles unter 1 heißt unbegrenzt. Der Cronjob lässt das nie durch (AuditCronjob::budget).
        $this->assertTrue(Run::shouldContinue(1000, 999_999, -5, 3));
        $this->assertFalse(Run::shouldContinue(1000, 1000, -5, 0));
    }

    public function testBudgetUsedUpStops(): void
    {
        $this->assertFalse(Run::shouldContinue(1000, 1300, 300, 1));
        $this->assertFalse(Run::shouldContinue(1000, 1500, 300, 40));
    }

    public function testCronBudgetNeverUnlimited(): void
    {
        $this->assertSame(300, Run::cronBudget('0', 0));
        $this->assertSame(300, Run::cronBudget('', 0));
        $this->assertSame(300, Run::cronBudget('-5', 0));
        $this->assertSame(300, Run::cronBudget('abc', 0));
        $this->assertSame(300, Run::cronBudget(null, 0));
        $this->assertSame(120, Run::cronBudget(' 120 ', 0));
    }

    public function testCronBudgetCappedByPhpLimit(): void
    {
        $this->assertSame(24, Run::cronBudget('300', 30));
        $this->assertSame(96, Run::cronBudget('300', 120));
        $this->assertSame(100, Run::cronBudget('100', 300));
        $this->assertSame(300, Run::cronBudget('300', 0));
    }

    public function testSiteReserveGrowsWithDomainsUpToHalfTheBudget(): void
    {
        $this->assertSame(20, Run::siteReserve(60, 0));
        $this->assertSame(20, Run::siteReserve(300, 1));
        $this->assertSame(120, Run::siteReserve(300, 6));
        $this->assertSame(30, Run::siteReserve(60, 6));
    }

    public function testStallCountsBatchesWithoutShrinkingQueue(): void
    {
        $this->assertSame(0, Run::nextStall(2, 5, 4));
        $this->assertSame(1, Run::nextStall(0, 5, 5));
        $this->assertSame(3, Run::nextStall(2, 5, 6));
        $this->assertFalse(Run::isStalled(2));
        $this->assertTrue(Run::isStalled(3));
    }
}
