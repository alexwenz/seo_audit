<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\Content\AbsoluteInternalCheck;
use SeoAudit\Core\Check\Content\BrokenInternalCheck;
use SeoAudit\Core\Check\Content\FilenameTextCheck;
use SeoAudit\Core\Check\Content\H1Check;
use SeoAudit\Core\Check\Content\HeadingOrderCheck;
use SeoAudit\Core\Check\Content\InternalLinksCheck;
use SeoAudit\Core\Check\Content\LinkTextCheck;
use SeoAudit\Core\Check\Content\MainLandmarkCheck;
use SeoAudit\Core\Check\Content\WordCountCheck;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\LinkTarget;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryLinkResolver;
use SeoAudit\Tests\Support\InMemoryMediaResolver;

final class ContentChecksTest extends TestCase
{
    public function testMainLandmark(): void
    {
        $with = CheckRunner::run(new MainLandmarkCheck(), '<p>x</p>');
        self::assertSame(Severity::Ok, $with[0]->severity);
        $without = CheckRunner::run(new MainLandmarkCheck(), '<p>x</p>', null, '', false);
        self::assertSame(Severity::Warning, $without[0]->severity);
    }

    public function testMainLandmarkWarnsAlsoWhenSelectorMatched(): void
    {
        $c = ContextBuilder::create()->with('mainSelector', '#content')->build();
        $f = CheckRunner::run(new MainLandmarkCheck(), '<div id="content"><p>x</p></div>', $c, '', false);
        self::assertSame(Severity::Warning, $f[0]->severity);
    }

    public function testH1Missing(): void
    {
        $f = CheckRunner::run(new H1Check(), '<h2>Etwas</h2>');
        self::assertSame(Severity::Blocker, $f[0]->severity);
        self::assertSame('content', $f[0]->fixTarget);
    }

    public function testH1OutsideMainIsCounted(): void
    {
        $html = '<!doctype html><html lang="de"><head><title>T</title></head><body><header><h1>Ernährung in der Schwangerschaft</h1></header><main><h2>Abschnitt</h2></main></body></html>';
        $doc = \SeoAudit\Core\Html\Document::fromHtml($html);
        $c = \SeoAudit\Tests\Support\ContextBuilder::create()->build();
        $f = (new H1Check())->run($doc, $doc->main(null), new \SeoAudit\Core\PageSnapshot('https://example.test/x', $html, 200), $c);
        \SeoAudit\Tests\Support\CheckRunner::assertKeys($f);
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testH1Multiple(): void
    {
        $f = CheckRunner::run(new H1Check(), '<h1>Erste Hauptüberschrift hier</h1><h1>Zweite Hauptüberschrift</h1>');
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame(2, $f[0]->params['count']);
    }

    public function testH1ShortAndSingleWord(): void
    {
        self::assertSame(Severity::Warning, CheckRunner::run(new H1Check(), '<h1>Schwangerschaftsdiabetes-Ratgeber</h1>')[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new H1Check(), '<h1>Kurz und knapp</h1>')[0]->severity);
    }

    public function testH1Ok(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new H1Check(), '<h1>Ernährung in der Schwangerschaft</h1>')[0]->severity);
    }

    public function testHeadingOrderJumpLocator(): void
    {
        $f = CheckRunner::run(new HeadingOrderCheck(), '<h1>Haupt</h1><h2>Zwei</h2><h4>Vier</h4><h2>Wieder</h2>');
        self::assertCount(1, $f);
        self::assertSame(Severity::Warning, $f[0]->severity);
        self::assertSame('H2 Zwei → H4 Vier', $f[0]->locator);
    }

    public function testHeadingOrderGoingUpIsFine(): void
    {
        $f = CheckRunner::run(new HeadingOrderCheck(), '<h1>A</h1><h2>B</h2><h3>C</h3><h2>D</h2>');
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testHeadingOrderFirstNotH1(): void
    {
        $f = CheckRunner::run(new HeadingOrderCheck(), '<h2>Start</h2><h3>Weiter</h3>');
        self::assertCount(1, $f);
        self::assertSame('seo_audit_content_heading_order_first', $f[0]->messageKey);
    }

    public function testHeadingOrderNoHeadingsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new HeadingOrderCheck(), '<p>x</p>')[0]->severity);
    }

    public function testFilenameTextHeadingAndLink(): void
    {
        $media = new InMemoryMediaResolver(['/media/bericht.pdf' => new MediaInfo('bericht.pdf', '', null, '')]);
        $c = ContextBuilder::create()->media($media)->build();
        $f = CheckRunner::run(
            new FilenameTextCheck(),
            '<h2>img1006_website_teaser-klein.png</h2><a href="/media/bericht.pdf">bericht.pdf</a><a href="/x">mein_text</a><a href="/y">Zwei Wörter_x</a>',
            $c,
        );
        self::assertCount(3, $f);
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('img1006_website_teaser-klein.png', $f[0]->locator);
        self::assertSame('content', $f[0]->fixTarget);
        self::assertSame('media:bericht.pdf', $f[1]->fixTarget);
        self::assertSame('mein_text', $f[2]->locator);
    }

    public function testFilenameTextIgnoresMailAndUrl(): void
    {
        $f = CheckRunner::run(new FilenameTextCheck(), '<a href="mailto:a@b.test">max_mustermann@example.test</a><a href="/x">https://example.test/info_2026.pdf</a><a href="/y">x.pdf</a>');
        self::assertCount(1, $f);
        self::assertSame('x.pdf', $f[0]->locator);
    }

    public function testH1SingleWordHasOwnMessage(): void
    {
        self::assertSame('seo_audit_content_h1_single_word', CheckRunner::run(new H1Check(), '<h1>Schwangerschaftsdiabetes-Ratgeber</h1>')[0]->messageKey);
        self::assertSame('seo_audit_content_h1_short', CheckRunner::run(new H1Check(), '<h1>Kurz und knapp</h1>')[0]->messageKey);
    }

    public function testBrokenInternalEmptyTextFallsBackToHref(): void
    {
        $links = new InMemoryLinkResolver(['/gone' => new LinkTarget(LinkKind::InternalMissing)]);
        $f = CheckRunner::run(new BrokenInternalCheck(), '<a href="/gone"><img src="/i.png" alt=""></a>', ContextBuilder::create()->links($links)->build());
        self::assertSame('/gone', $f[0]->params['text']);
    }

    public function testFilenameTextOk(): void
    {
        $f = CheckRunner::run(new FilenameTextCheck(), '<h2>Unser Angebot</h2><a href="/a">Zum Angebot</a>');
        self::assertSame(Severity::Ok, $f[0]->severity);
    }

    public function testWordCount(): void
    {
        $text = '<p>' . str_repeat('wort ', 50) . '</p>';
        $low = CheckRunner::run(new WordCountCheck(), $text);
        self::assertSame(Severity::Warning, $low[0]->severity);
        self::assertSame(50, $low[0]->params['words']);
        $ok = CheckRunner::run(new WordCountCheck(), '<p>' . str_repeat('wort ', 300) . '</p>');
        self::assertSame(Severity::Ok, $ok[0]->severity);
        $na = CheckRunner::run(new WordCountCheck(), $text, ContextBuilder::create()->with('lengthExempt', true)->build());
        self::assertSame(Severity::Na, $na[0]->severity);
    }

    public function testInternalLinks(): void
    {
        $links = new InMemoryLinkResolver(['/a' => new LinkTarget(LinkKind::InternalOnline)]);
        $c = ContextBuilder::create()->links($links)->build();
        self::assertSame(Severity::Ok, CheckRunner::run(new InternalLinksCheck(), '<a href="/a">A</a>', $c)[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new InternalLinksCheck(), '<a href="https://fremd.test/">A</a>', $c)[0]->severity);
        self::assertSame(Severity::Warning, CheckRunner::run(new InternalLinksCheck(), '<p>kein Link</p>', $c)[0]->severity);
    }

    public function testLinkTextVagueGermanAndPunctuation(): void
    {
        $f = CheckRunner::run(new LinkTextCheck(), '<a href="/a">Hier</a><a href="/b">Klicken Sie hier!</a><a href="/c">Mehr erfahren…</a><a href="/d">Preisliste ansehen</a>');
        self::assertCount(3, $f);
        self::assertSame('Hier', $f[0]->locator);
    }

    public function testLinkTextEnglishAndUrl(): void
    {
        $c = ContextBuilder::create()->with('language', 'en')->build();
        $f = CheckRunner::run(new LinkTextCheck(), '<a href="/a">Read more</a><a href="/b">hier</a><a href="https://x.test/y">https://x.test/y</a>', $c);
        self::assertCount(2, $f);
        self::assertSame('Read more', $f[0]->locator);
        self::assertSame('https://x.test/y', $f[1]->locator);
    }

    public function testLinkTextDraftOnlyForOnlineTarget(): void
    {
        $page = static fn (string $label): \SeoAudit\Core\PageRef => new \SeoAudit\Core\PageRef('article', 5, 1, $label);
        $links = new InMemoryLinkResolver([
            '/on' => new LinkTarget(LinkKind::InternalOnline, null, $page('Preisliste')),
            '/off' => new LinkTarget(LinkKind::InternalOffline, null, $page('Archiv')),
            '/more' => new LinkTarget(LinkKind::InternalOnline, null, $page('Mehr')),
        ]);
        $c = ContextBuilder::create()->links($links)->build();
        $f = CheckRunner::run(new LinkTextCheck(), '<a href="/on">hier</a><a href="https://x.test/">hier</a><a href="/off">hier</a><a href="/more">hier</a>', $c);
        self::assertCount(4, $f);
        self::assertSame('Preisliste', $f[0]->draft);
        self::assertNull($f[1]->draft);
        self::assertNull($f[2]->draft);
        self::assertNull($f[3]->draft);
    }

    public function testHeadingJumpCarriesOutline(): void
    {
        $f = CheckRunner::run(new HeadingOrderCheck(), '<h1>Titel</h1><h2>Eins</h2><h4>Sprung</h4><h2>Zwei</h2>');
        self::assertCount(1, $f);
        self::assertSame([
            ['level' => 1, 'text' => 'Titel', 'jump' => false],
            ['level' => 2, 'text' => 'Eins', 'jump' => false],
            ['level' => 4, 'text' => 'Sprung', 'jump' => true],
            ['level' => 2, 'text' => 'Zwei', 'jump' => false],
        ], $f[0]->outline);
    }

    public function testLinkTextOk(): void
    {
        self::assertSame(Severity::Ok, CheckRunner::run(new LinkTextCheck(), '<a href="/a">Unsere Leistungen</a>')[0]->severity);
    }

    public function testBrokenInternal(): void
    {
        $links = new InMemoryLinkResolver([
            '/off' => new LinkTarget(LinkKind::InternalOffline),
            '/gone' => new LinkTarget(LinkKind::InternalMissing),
            '/ok' => new LinkTarget(LinkKind::InternalOnline),
        ]);
        $c = ContextBuilder::create()->links($links)->build();
        $f = CheckRunner::run(new BrokenInternalCheck(), '<a href="/off">A</a><a href="/gone">B</a><a href="/ok">C</a>', $c);
        self::assertCount(2, $f);
        self::assertSame(Severity::Error, $f[0]->severity);
        self::assertSame('content', $f[0]->fixTarget);
        self::assertSame('/gone', $f[1]->locator);
        self::assertSame(Severity::Ok, CheckRunner::run(new BrokenInternalCheck(), '<a href="/ok">C</a>', $c)[0]->severity);
    }

    public function testAbsoluteInternal(): void
    {
        $c = ContextBuilder::create()->with('ownHosts', ['example.test', 'www.example.test'])->build();
        $f = CheckRunner::run(
            new AbsoluteInternalCheck(),
            '<a href="https://example.test/a">A</a><a href="https://www.example.test/b">B</a><a href="https://fremd.test/c">C</a><a href="/rel">D</a>',
            $c,
        );
        self::assertCount(2, $f);
        self::assertSame(Severity::Info, $f[0]->severity);
        self::assertSame(Severity::Warning, $f[1]->severity);
        self::assertSame('www.example.test', $f[1]->params['host']);
        self::assertSame(Severity::Ok, CheckRunner::run(new AbsoluteInternalCheck(), '<a href="/rel">D</a>')[0]->severity);
    }
}
