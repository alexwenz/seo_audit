<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\CheckList;
use SeoAudit\Core\Group;
use SeoAudit\Tests\Support\StubCheck;

final class CheckListTest extends TestCase
{
    public function testKeepsChecksAndAppendedOnes(): void
    {
        $a = new StubCheck('a.one', Group::Meta);
        $b = new StubCheck('proj.two', Group::Media);

        self::assertSame([$a, $b], CheckList::sanitize([$a, $b], []));
    }

    public function testDiscardsNonChecksAndDuplicateIdsAndReportsThem(): void
    {
        $a = new StubCheck('a.one', Group::Meta);
        $dup = new StubCheck('a.one', Group::Media);
        $b = new StubCheck('proj.two', Group::Media);
        $log = [];

        $out = CheckList::sanitize([$a, 'x', $dup, null, $b], [], static function (string $m) use (&$log): void {
            $log[] = $m;
        });

        self::assertSame([$a, $b], $out);
        self::assertCount(3, $log);
        self::assertStringContainsString('a.one', $log[1]);
    }

    public function testNonListFallsBackToDefaults(): void
    {
        $default = [new StubCheck('a.one', Group::Meta)];
        $log = [];

        self::assertSame($default, CheckList::sanitize('nope', $default, static function (string $m) use (&$log): void {
            $log[] = $m;
        }));
        self::assertCount(1, $log);
    }

    public function testEmptyAfterSanitizeFallsBack(): void
    {
        $default = [new StubCheck('a.one', Group::Meta)];
        $log = [];

        $out = CheckList::sanitize([new \stdClass()], $default, static function (string $m) use (&$log): void {
            $log[] = $m;
        });

        self::assertSame($default, $out);
        self::assertCount(1, $log);
    }

    public function testAllItemsDiscardedFallsBackToDefaultsAndReports(): void
    {
        $default = [new StubCheck('a.one', Group::Meta)];
        $log = [];

        $out = CheckList::sanitize(['x', null], $default, static function (string $m) use (&$log): void {
            $log[] = $m;
        });

        self::assertSame($default, $out);
        self::assertStringContainsString('default checks', (string) end($log));
        // Eine absichtlich leere Liste bleibt leer.
        self::assertSame([], CheckList::sanitize([], $default));
    }
}
