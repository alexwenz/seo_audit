<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use SeoAudit\Redaxo\ApiInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\ApiParams;

final class ApiParamsTest extends TestCase
{
    private const RULES = [
        'clang' => ['string', ''],
        'page' => ['int', 1, 1, 500],
        'red' => ['bool', false],
        'type' => ['enum', '', ['article', 'url']],
    ];

    public function testDefaultsAndValues(): void
    {
        self::assertSame(['clang' => '', 'page' => 1, 'red' => false, 'type' => ''], ApiParams::read(['fremd' => ['x']], self::RULES));
        self::assertSame(
            ['clang' => 'de', 'page' => 500, 'red' => true, 'type' => 'url'],
            ApiParams::read(['clang' => ' de ', 'page' => '500', 'red' => '1', 'type' => 'url'], self::RULES),
        );
        self::assertSame(['clang' => '', 'page' => 1, 'red' => false, 'type' => ''], ApiParams::read(['page' => '', 'red' => '0'], self::RULES));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalid(): array
    {
        return [
            'Array' => [['clang' => ['1']]],
            'null' => [['page' => '0']],
            'negativ' => [['page' => '-1']],
            'zu groß' => [['page' => '501']],
            'Überlauf' => [['page' => '99999999999999999999']],
            'Dezimal' => [['page' => '1.5']],
            'Text' => [['page' => "1' OR 1"]],
            'bool' => [['red' => 'ja']],
            'enum' => [['type' => 'Article']],
        ];
    }

    /** @param array<string, mixed> $get */
    #[DataProvider('invalid')]
    public function testInvalidValuesAreRejectedWithoutEcho(array $get): void
    {
        try {
            ApiParams::read($get, self::RULES);
            self::fail('keine Ausnahme');
        } catch (ApiInputException $e) {
            self::assertStringStartsWith((string) array_key_first($get) . ' must be', $e->getMessage());
            self::assertStringNotContainsString('OR 1', $e->getMessage());
        }
    }
}
