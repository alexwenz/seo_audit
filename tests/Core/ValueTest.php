<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Value;

final class ValueTest extends TestCase
{
    public function testScalarsBehaveLikeACast(): void
    {
        foreach (['', '0', '7', ' 7', '7a', 'a', 0, 7, -3, 1.5, true, false] as $value) {
            self::assertSame((string) $value, Value::string($value));
            self::assertSame((string) $value, Value::stringOrNull($value));
            self::assertSame((int) $value, Value::int($value));
            self::assertSame((float) $value, Value::float($value));
        }
    }

    public function testEverythingElseIsEmpty(): void
    {
        foreach ([null, [], ['a'], [7], new \stdClass()] as $value) {
            self::assertSame('', Value::string($value));
            self::assertNull(Value::stringOrNull($value));
            self::assertSame(0, Value::int($value));
            self::assertSame(0.0, Value::float($value));
        }
        self::assertSame('x', Value::string(new class () implements \Stringable {
            public function __toString(): string
            {
                return 'x';
            }
        }));
    }

    /** Beschädigte gespeicherte Befunde: Was sich lesen lässt, bleibt, der Rest fällt weg. */
    public function testFindingDropsValuesOfTheWrongType(): void
    {
        $finding = Finding::fromArray([
            'checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k', 'locator' => ['a'], 'params' => ['count' => 2, 'list' => [1], 'none' => null],
            'outline' => [['level' => '2', 'text' => 'Titel'], 'kaputt', ['level' => 3, 'text' => 'Mehr', 'jump' => true]],
        ]);
        self::assertNull($finding->locator);
        self::assertSame(['count' => 2, 'none' => null], $finding->params);
        self::assertSame([['level' => 2, 'text' => 'Titel', 'jump' => false], ['level' => 3, 'text' => 'Mehr', 'jump' => true]], $finding->outline);
        self::assertSame([], Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k', 'params' => 'kaputt'])->params);
    }
}
