<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Keyword\KeywordDensityCheck;
use SeoAudit\Core\Check\Keyword\KeywordPlacementCheck;
use SeoAudit\Core\Check\Keyword\KeywordUniqueCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\DefaultChecks;
use SeoAudit\Core\Finding;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryMediaResolver;
use SeoAudit\Tests\Support\InMemorySiteIndex;

final class KeywordChecksTest extends TestCase
{
    private function ctx(string $slug = 'ernaehrung-schwangerschaft'): CheckContext
    {
        return ContextBuilder::create()
            ->with('keyword', 'Schwangerschaft')
            ->with('slug', $slug)
            ->media(new InMemoryMediaResolver(['/m/a.jpg' => new MediaInfo('a.jpg', '', null, '')]))
            ->build();
    }

    private function one(CheckInterface $check, string $body, ?CheckContext $c = null, string $head = ''): Finding
    {
        $res = CheckRunner::run($check, $body, $c ?? $this->ctx(), $head);
        self::assertCount(1, $res);

        return $res[0];
    }

    public function testTitle(): void
    {
        $check = new KeywordPlacementCheck('title', 4, Severity::Error);
        self::assertSame('keyword.title', $check->id());
        self::assertSame(4, $check->weight());
        // CheckRunner setzt den Titel "T", das Keyword fehlt dort.
        $miss = CheckRunner::run($check, '<p>x</p>', $this->ctx());
        self::assertSame(Severity::Error, $miss[0]->severity);
        self::assertSame('seo_meta', $miss[0]->fixTarget);
    }

    public function testTitleHit(): void
    {
        $doc = \SeoAudit\Core\Html\Document::fromHtml('<html><head><title>Ernährung in der Schwangerschaft</title></head><body><main></main></body></html>');
        $res = (new KeywordPlacementCheck('title', 4, Severity::Error))->run($doc, $doc->main(null), new \SeoAudit\Core\PageSnapshot('u', '', 200), $this->ctx());
        self::assertSame(Severity::Ok, $res[0]->severity);
    }

    public function testH1(): void
    {
        $check = new KeywordPlacementCheck('h1', 4, Severity::Error);
        self::assertSame(Severity::Ok, $this->one($check, '<h1>Ernährung in der Schwangerschaft</h1>')->severity);
        $miss = $this->one($check, '<h1>Gesund essen</h1><h2>Schwangerschaft</h2>');
        self::assertSame(Severity::Error, $miss->severity);
        self::assertSame('content', $miss->fixTarget);
    }

    public function testKeywordH1OutsideMain(): void
    {
        $html = '<!doctype html><html lang="de"><head><title>T</title></head><body><header><h1>Frauengesundheit</h1></header><main><p>Text</p></main></body></html>';
        $doc = \SeoAudit\Core\Html\Document::fromHtml($html);
        $c = ContextBuilder::create()->with('keyword', 'Frauengesundheit')->build();
        $res = (new KeywordPlacementCheck('h1', 4, Severity::Error))->run($doc, $doc->main(null), new \SeoAudit\Core\PageSnapshot('u', $html, 200), $c);
        self::assertSame(Severity::Ok, $res[0]->severity);
    }

    public function testDescription(): void
    {
        $check = new KeywordPlacementCheck('description', 2, Severity::Warning);
        self::assertSame(Severity::Ok, $this->one($check, '<p>x</p>', null, '<meta name="description" content="Rat in der Schwangerschaft">')->severity);
        self::assertSame(Severity::Warning, $this->one($check, '<p>x</p>', null, '<meta name="description" content="Gesund essen">')->severity);
        self::assertSame(Severity::Warning, $this->one($check, '<p>x</p>')->severity);
    }

    public function testFirstParagraphOnlyFirst(): void
    {
        $check = new KeywordPlacementCheck('first_paragraph', 2, Severity::Warning);
        self::assertSame(Severity::Ok, $this->one($check, '<p>Die Schwangerschaft beginnt.</p><p>Zweiter</p>')->severity);
        self::assertSame(Severity::Warning, $this->one($check, '<p>Anderes Thema.</p><p>Schwangerschaft</p>')->severity);
    }

    public function testSlugHyphensBecomeSpaces(): void
    {
        $check = new KeywordPlacementCheck('slug', 1, Severity::Warning);
        $c = ContextBuilder::create()->with('keyword', 'Eisen Mangel')->with('slug', 'eisen-mangel-ratgeber')->build();
        self::assertSame(Severity::Ok, $this->one($check, '<p>x</p>', $c)->severity);
        $f = $this->one($check, '<p>x</p>', $this->ctx('anderes-thema'));
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_meta', $f->fixTarget);
    }

    public function testSlugMatchesTransliteratedUmlauts(): void
    {
        $check = new KeywordPlacementCheck('slug', 1, Severity::Warning);
        $c = ContextBuilder::create()->with('keyword', 'Ernährung')->with('slug', 'ernaehrung-schwangerschaft')->build();
        self::assertSame(Severity::Ok, $this->one($check, '<p>x</p>', $c)->severity);
        $c2 = ContextBuilder::create()->with('keyword', 'Füße')->with('synonyms', ['Straßen'])->with('slug', 'strassen-ratgeber')->build();
        self::assertSame(Severity::Ok, $this->one($check, '<p>x</p>', $c2)->severity);
        $c3 = ContextBuilder::create()->with('keyword', 'Ernährung')->with('slug', 'ratgeber')->build();
        self::assertSame(Severity::Warning, $this->one($check, '<p>x</p>', $c3)->severity);
    }

    public function testDensityCountsPerBlockAndFormatsWithPoint(): void
    {
        // Zwei Absätze mit je einem Treffer: 2 Treffer bei 200 Wörtern = 1,0 Prozent. Am Stück ohne Satzgrenze wäre es 1 Treffer.
        $p = '<p>Schwangerschaft ' . str_repeat('Füllwort ', 99) . '</p>';
        $f = $this->one(new KeywordDensityCheck(), $p . $p);
        self::assertSame(Severity::Ok, $f->severity);
        self::assertSame('1.0', $f->params['density']);

        $low = $this->one(new KeywordDensityCheck(), '<p>' . str_repeat('Füllwort ', 300) . '</p>');
        self::assertSame('0.0', $low->params['density']);
        self::assertSame('0.5', $low->params['min']);
    }

    public function testSubheadingOnlyH2H3(): void
    {
        $check = new KeywordPlacementCheck('subheading', 1, Severity::Warning);
        self::assertSame(Severity::Ok, $this->one($check, '<h3>Tipps für die Schwangerschaft</h3>')->severity);
        self::assertSame(Severity::Warning, $this->one($check, '<h1>Schwangerschaft</h1><h4>Schwangerschaft</h4>')->severity);
    }

    public function testAltAnyImage(): void
    {
        $check = new KeywordPlacementCheck('alt', 1, Severity::Warning);
        self::assertSame(Severity::Ok, $this->one($check, '<img src="/m/a.jpg" alt="Frau in der Schwangerschaft"><img src="/b.jpg" alt="x">')->severity);
        $miss = $this->one($check, '<img src="/m/a.jpg" alt="Frau"><img src="/b.jpg">');
        self::assertSame(Severity::Warning, $miss->severity);
        self::assertSame('media:a.jpg', $miss->fixTarget);
    }

    public function testPlacementRejectsUnknownLocation(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new KeywordPlacementCheck('footer', 1, Severity::Warning);
    }

    public function testDensity(): void
    {
        $filler = str_repeat('Füllwort ', 95);
        $check = new KeywordDensityCheck();
        // 2 Treffer-Sätze bei 100 Wörtern = 2,0 Prozent
        $ok = $this->one($check, '<p>Schwangerschaft. Schwangerschaft. ' . $filler . '</p>');
        self::assertSame(Severity::Ok, $ok->severity);

        $low = $this->one($check, '<p>' . str_repeat('Füllwort ', 300) . '</p>');
        self::assertSame(Severity::Warning, $low->severity);
        self::assertSame('seo_audit_keyword_density_low', $low->messageKey);

        $high = $this->one($check, '<p>Schwangerschaft. Schwangerschaft. Schwangerschaft. Schwangerschaft. Schwangerschaft. ' . str_repeat('Füllwort ', 10) . '</p>');
        self::assertSame(Severity::Warning, $high->severity);
        self::assertSame('seo_audit_keyword_density_high', $high->messageKey);
    }

    public function testUnique(): void
    {
        $dup = ContextBuilder::create()->with('keyword', 'Schwangerschaft')
            ->site(new InMemorySiteIndex([], [], ['Schwangerschaft' => [new PageRef('article', 4, 1, 'Ratgeber A'), new PageRef('article', 5, 1, 'Ratgeber B')]]))
            ->build();
        $f = $this->one(new KeywordUniqueCheck(), '<p>x</p>', $dup);
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('Ratgeber A, Ratgeber B', $f->locator);
        self::assertSame(2, $f->params['count']);
        self::assertSame(Severity::Ok, $this->one(new KeywordUniqueCheck(), '<p>x</p>')->severity);
    }

    public function testKeywordDuplicateOnOfflinePageIsOnlyANote(): void
    {
        $c = ContextBuilder::create()->with('keyword', 'Schwangerschaft')->with('offline', true)
            ->site(new InMemorySiteIndex([], [], ['Schwangerschaft' => [new PageRef('article', 4, 1, 'Ratgeber A')]]))
            ->build();
        $res = CheckRunner::run(new KeywordUniqueCheck(), '<p>x</p>', $c);
        self::assertSame([Severity::Ok, Severity::Info], array_map(static fn (Finding $f): Severity => $f->severity, $res));
        self::assertSame('Ratgeber A', $res[1]->locator);
        self::assertSame([['article:0:4:1'], 1], [$res[1]->pages, $res[1]->params['count']]);
    }

    public function testDefaultChecksOrderAndUniqueIds(): void
    {
        $ids = array_map(static fn (CheckInterface $c): string => $c->id(), DefaultChecks::all());
        self::assertSame(array_values(array_unique($ids)), $ids);
        self::assertSame('meta.title', $ids[0]);
        self::assertSame('index.restricted_exposed', $ids[9]);
        self::assertSame('index.breadcrumb_markup', $ids[10]);
        self::assertSame('content.main_landmark', $ids[11]);
        self::assertSame('media.pdf_title', $ids[25]);
        self::assertSame('media.video_markup', $ids[26]);
        self::assertSame('keyword.unique', $ids[35]);
        self::assertSame('readability.reading_ease', $ids[40]);
        self::assertSame('geo.date', end($ids));
        self::assertCount(50, $ids);
    }
}
