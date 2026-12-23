<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use SeoAudit\Redaxo\ApiInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\ApiParams;

final class ApiParamsTest extends TestCase
{
    /**
     * @param array<string, mixed> $get
     * @return array{clang: string, page: int, red: bool, type: string}
     */
    private static function read(array $get): array
    {
        $params = new ApiParams($get);

        return [
            'clang' => $params->string('clang'),
            'page' => $params->int('page', 1, 1, 500),
            'red' => $params->bool('red'),
            'type' => $params->enum('type', '', ['article', 'url']),
        ];
    }

    public function testDefaultsAndValues(): void
    {
        self::assertSame(['clang' => '', 'page' => 1, 'red' => false, 'type' => ''], self::read(['fremd' => ['x']]));
        self::assertSame(
            ['clang' => 'de', 'page' => 500, 'red' => true, 'type' => 'url'],
            self::read(['clang' => ' de ', 'page' => '500', 'red' => '1', 'type' => 'url']),
        );
        self::assertSame(['clang' => '', 'page' => 1, 'red' => false, 'type' => ''], self::read(['page' => '', 'red' => '0']));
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
            self::read($get);
            self::fail('keine Ausnahme');
        } catch (ApiInputException $e) {
            self::assertStringStartsWith((string) array_key_first($get) . ' must be', $e->getMessage());
            self::assertStringNotContainsString('OR 1', $e->getMessage());
        }
    }
}
