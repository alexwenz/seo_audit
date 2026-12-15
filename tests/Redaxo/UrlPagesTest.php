<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\UrlPages;

final class UrlPagesTest extends TestCase
{
    /** @return array{profile_id: int, data_id: int, clang_id: int, url: string, is_structure: int, is_user_path: int, seo: string} */
    private static function row(array $override = []): array
    {
        return $override + [
            'profile_id' => 1,
            'data_id' => 5,
            'clang_id' => 1,
            'url' => '//my-site.local/produkte/augen/',
            'is_structure' => 0,
            'is_user_path' => 0,
            'seo' => '{"title":"Augen","description":false,"image":false}',
        ];
    }

    public function testOnlyRootRows(): void
    {
        $pages = UrlPages::fromRows([
            self::row(['is_structure' => 1, 'url' => '//my-site.local/produkte/']),
            self::row(['is_user_path' => 1, 'url' => '//my-site.local/alias/']),
            self::row(),
        ]);

        $this->assertCount(1, $pages);
        $this->assertSame('/produkte/augen/', $pages[0]['path']);
    }

    public function testDedupePerProfileDatasetClang(): void
    {
        $pages = UrlPages::fromRows([
            self::row(),
            self::row(['url' => '//my-site.local/zweite/']),
            self::row(['clang_id' => 2]),
            self::row(['profile_id' => 2]),
            self::row(['data_id' => 6]),
        ]);

        $this->assertCount(4, $pages);
        $this->assertSame('/produkte/augen/', $pages[0]['path']);
    }

    public function testSplitsSchemelessUrl(): void
    {
        $pages = UrlPages::fromRows([self::row(['url' => '//My-Site.local/produkte/augen/'])]);

        $this->assertSame('my-site.local', $pages[0]['host']);
        $this->assertSame('/produkte/augen/', $pages[0]['path']);
        $this->assertSame(['host' => 'my-site.local:8080', 'path' => '/'], UrlPages::split('//my-site.local:8080'));
        $this->assertNull(UrlPages::split('/relativ/'));
    }

    public function testTitleFallsBackToPath(): void
    {
        $pages = UrlPages::fromRows([
            self::row(['seo' => '{"title":false}']),
            self::row(['data_id' => 6, 'seo' => '']),
            self::row(['data_id' => 7]),
        ]);

        $this->assertSame('/produkte/augen/', $pages[0]['title']);
        $this->assertSame('/produkte/augen/', $pages[1]['title']);
        $this->assertSame('Augen', $pages[2]['title']);
    }

    public function testSurvivesRegeneratedIds(): void
    {
        $a = [self::row(['id' => 10]), self::row(['id' => 11, 'data_id' => 6, 'url' => '//my-site.local/b/'])];
        $b = [self::row(['id' => 97]), self::row(['id' => 98, 'data_id' => 6, 'url' => '//my-site.local/b/'])];

        $this->assertSame(UrlPages::fromRows($a), UrlPages::fromRows($b));
    }

    public function testBaseForUsesLocalBaseOfTheDomainNotTheRowHost(): void
    {
        // Nach einem Dump zeigt die url-Zeile auf live, die Domain wird lokal abgerufen.
        $bases = ['www.my-site.example' => 'https://my-site.local', 'other.example' => null];

        $this->assertSame('https://my-site.local', UrlPages::baseFor('www.my-site.example', $bases, 'https://my-site.local'));
        $this->assertSame('https://my-site.local', UrlPages::baseFor('WWW.my-site.example', $bases, 'https://my-site.local'));
    }

    public function testBaseForUnknownHostIsNullUnlessCurrent(): void
    {
        $bases = ['www.my-site.example' => 'https://my-site.local', 'other.example' => null];

        $this->assertNull(UrlPages::baseFor('fremd.example', $bases, 'https://my-site.local'));
        $this->assertNull(UrlPages::baseFor('other.example', $bases, 'https://my-site.local'), 'Domain ohne erreichbare Basis');
        $this->assertSame('https://my-site.local', UrlPages::baseFor('my-site.local', [], 'https://my-site.local'));
        $this->assertSame('http://x.local:8080', UrlPages::baseFor('x.local:8080', [], 'http://x.local:8080'));
    }

    public function testShouldDelete(): void
    {
        // Profil weg: immer löschen
        $this->assertTrue(UrlPages::shouldDelete(false, true, true));
        $this->assertTrue(UrlPages::shouldDelete(false, false, true));
        // unbekannt ohne Redakteurswissen: löschen
        $this->assertTrue(UrlPages::shouldDelete(true, false, false));
        // unbekannt mit Keyword: bleibt
        $this->assertFalse(UrlPages::shouldDelete(true, false, true));
        // bekannt: bleibt
        $this->assertFalse(UrlPages::shouldDelete(true, true, false));
    }
}
