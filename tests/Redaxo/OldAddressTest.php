<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\OldAddress;

final class OldAddressTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>, ?string, array<string, string>}> */
    public static function addresses(): array
    {
        return [
            'Startseite' => [['page' => 'seo_audit/overview'], null, []],
            'Prüflauf' => [['page' => 'seo_audit/overview', 'start' => '1'], null, []],
            'Aufgaben' => [['view' => 'tasks'], 'seo_audit/tasks', []],
            'Aufgaben einer Prüfung' => [['view' => 'tasks', 'check' => 'meta.title', 'category' => '3', 'p' => '2'], 'seo_audit/tasks', ['category' => '3', 'check' => 'meta.title', 'p' => '2']],
            'Aufgaben ohne Ergebnisfilter' => [['view' => 'tasks', 'light' => 'red', 'sort' => 'page'], 'seo_audit/tasks', []],
            'Strukturspalte' => [['category' => '5', 'language' => '1', 'hide_offline' => '1', 'light' => 'yellow'], 'seo_audit/pages', ['category' => '5', 'language' => '1', 'hide_offline' => '1', 'light' => 'yellow']],
            'red=1' => [['red' => '1'], 'seo_audit/pages', ['light' => 'red']],
            'red=0' => [['red' => '0'], null, []],
            'light geht vor red' => [['red' => '1', 'light' => 'grey'], 'seo_audit/pages', ['light' => 'grey']],
            'Sortierung' => [['sort' => 'lever', 'dir' => 'desc', 'p' => '4'], 'seo_audit/pages', ['sort' => 'lever', 'dir' => 'desc', 'p' => '4']],
            'Arrays und Unbekanntes' => [['category' => ['1'], 'view' => ['tasks'], 'foo' => 'bar'], null, []],
        ];
    }

    /**
     * @param array<string, mixed> $get
     * @param array<string, string> $params
     */
    #[DataProvider('addresses')]
    public function testTarget(array $get, ?string $page, array $params): void
    {
        self::assertSame($page === null ? null : ['page' => $page, 'params' => $params], OldAddress::target($get));
    }
}
