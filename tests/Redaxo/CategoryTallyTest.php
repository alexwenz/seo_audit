<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\CategoryTally;

final class CategoryTallyTest extends TestCase
{
    /** @param list<array{string, list<string>}> $pages */
    private function tally(array $pages): CategoryTally
    {
        $tally = new CategoryTally();
        foreach ($pages as [$state, $lights]) {
            $tally->add($state, $lights);
        }

        return $tally;
    }

    public function testRedWinsAndCountsPagesNotLights(): void
    {
        $t = $this->tally([
            ['ok', ['red', 'red', 'yellow']],
            ['ok', ['yellow', 'green', 'green']],
            ['ok', ['green', 'green', 'green']],
        ]);
        self::assertSame(['red', 1, 3, 0], [$t->color(), $t->count(), $t->total(), $t->unchecked()]);
        self::assertSame(['red' => 1, 'yellow' => 1, 'green' => 1, 'unchecked' => 0], $t->counts());
    }

    public function testYellowWithoutRed(): void
    {
        $t = $this->tally([['ok', ['green', 'yellow']], ['ok', ['yellow', 'green']], ['ok', ['green']]]);
        self::assertSame(['yellow', 2, 3], [$t->color(), $t->count(), $t->total()]);
    }

    public function testUnreachableCountsAsPageButNotAsChecked(): void
    {
        // Alte Ampeln einer Seite, die nicht mehr erreichbar ist, dürfen nicht zählen.
        $t = $this->tally([['unreachable', ['red']], ['ok', ['green', 'grey']], ['ok', ['grey', '', 'grey']]]);
        self::assertSame(['green', 1, 3, 2], [$t->color(), $t->count(), $t->total(), $t->unchecked()]);
    }

    public function testNothingChecked(): void
    {
        self::assertSame('grey', $this->tally([])->color());
        self::assertSame(['grey', 0, 1], [($t = $this->tally([['ok', ['', '', '']]]))->color(), $t->count(), $t->total()]);
    }
}
