<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\ApiOutput;

final class ApiOutputTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(array $change = []): array
    {
        return $change + [
            'type' => 'article', 'profile' => 0, 'id' => 7, 'clang' => 1, 'path' => 'A › B', 'keyword' => 'x', 'state' => 'ok', 'score' => 72,
            'lights' => ['seo' => 'yellow', 'readability' => 'green', 'geo' => 'grey'], 'areas' => ['seo' => 60, 'readability' => 90, 'geo' => null],
            'gain' => 8, 'top' => ['checkId' => 'meta.title', 'messageKey' => 'k', 'count' => 1, 'impact' => 5],
            'openCount' => 3, 'current' => true, 'checkedAt' => '2026-12-16 10:00:00', 'status' => [],
        ];
    }

    public function testPage(): void
    {
        $page = ApiOutput::page($this->row(), 'https://example.org/redaxo/index.php', 'Titel fehlt');
        self::assertSame('yellow', $page['light']);
        self::assertSame(['seo' => 60, 'readability' => 90, 'geo' => null], $page['scores']);
        self::assertSame(['check' => 'meta.title', 'title' => 'Titel fehlt', 'possible_gain' => 5], $page['top_action']);
        self::assertSame([true, false, 3, 'ok'], [$page['online'], $page['stale'], $page['open_findings'], $page['state']]);
        self::assertStringStartsWith('2026-12-16T10:00:00', (string) $page['checked_at']);
    }

    public function testUnknownValuesAreNullNotZero(): void
    {
        $legacy = ApiOutput::page($this->row(['current' => false, 'openCount' => 0, 'gain' => null, 'top' => null, 'status' => ['offline', 'stale']]), '', null);
        self::assertSame([null, null, null, false, true], [$legacy['open_findings'], $legacy['possible_gain'], $legacy['top_action'], $legacy['online'], $legacy['stale']]);

        // Nur vorgemerkt: In der Datenbank steht schon state „ok“.
        $never = ApiOutput::page($this->row(['current' => false, 'openCount' => 0, 'score' => null, 'checkedAt' => '', 'lights' => ['seo' => 'grey', 'readability' => 'grey', 'geo' => 'grey']]), '', null);
        self::assertSame(['never_checked', 'grey', null, null], [$never['state'], $never['light'], $never['score'], $never['checked_at']]);
    }

    public function testFindingUsesExplanationWhenItemHasNoText(): void
    {
        $item = ['text' => null, 'name' => 'bild-<wbr>1.<wbr>jpg', 'context' => 'Über uns', 'thumb' => null, 'draft' => null, 'pages' => [], 'pagesMore' => 0];
        $entry = [
            'checkId' => 'media.alt', 'area' => 'seo', 'severity' => 'error', 'title' => '2 Bilder', 'impact' => 4, 'where' => 'Medienpool',
            'blocks' => [
                ['explain' => 'Alt-Text fehlt. <b>So geht’s:</b> &amp; mehr', 'example' => null, 'items' => [$item]],
                ['explain' => null, 'example' => ['before' => 'a', 'after' => 'b'], 'items' => [['text' => 'Satz <code>&lt;h1&gt;</code>', 'name' => null, 'context' => null, 'draft' => 'Entwurf', 'pages' => [], 'pagesMore' => 0]]],
            ],
        ];
        $finding = ApiOutput::finding($entry, true);
        self::assertSame(4, $finding['possible_gain']);
        self::assertNull(ApiOutput::finding($entry, false)['possible_gain'], 'alte Bewertung: unbekannt, nicht 0');
        self::assertSame(['before' => 'a', 'after' => 'b'], $finding['example']);
        self::assertSame([
            ['text' => 'Alt-Text fehlt. So geht’s: & mehr', 'locator' => 'bild-1.jpg', 'context' => 'Über uns', 'suggestion' => null],
            ['text' => 'Satz <h1>', 'locator' => null, 'context' => null, 'suggestion' => 'Entwurf'],
        ], $finding['items']);
    }

    public function testOtherPagesAreTheLocator(): void
    {
        $item = ['text' => 'Doppelt', 'name' => null, 'context' => null, 'draft' => null, 'pages' => [['label' => 'Rezepte › Mischen (ID 12)', 'url' => null], ['label' => '/a&b/ (Datensatz 3)', 'url' => null]], 'pagesMore' => 0];
        $entry = ['checkId' => 'meta.title_unique', 'area' => 'seo', 'severity' => 'warning', 'title' => 't', 'impact' => 1, 'where' => null];
        $locator = static fn (array $item): ?string => ApiOutput::finding($entry + ['blocks' => [['explain' => null, 'example' => null, 'items' => [$item]]]], true)['items'][0]['locator'];
        self::assertSame('Rezepte › Mischen (ID 12), /a&b/ (Datensatz 3)', $locator($item));
        self::assertStringEndsWith('(Datensatz 3), …', (string) $locator(['pagesMore' => 4] + $item));
    }

    public function testText(): void
    {
        self::assertSame('a b „c“', ApiOutput::text("a<br>b\n  „c“"));
        self::assertNull(ApiOutput::time(''));
        self::assertNull(ApiOutput::time('Unsinn'));
    }
}
