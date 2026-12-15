<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SeoAudit\Core\Auditor;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\SupersedesFindings;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\LinkResolver;
use SeoAudit\Core\LinkTarget;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\MediaResolver;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\ProjectKeyword;
use SeoAudit\Core\Severity;
use SeoAudit\Core\SiteIndex;
use SeoAudit\Core\Thresholds;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryLinkResolver;
use SeoAudit\Tests\Support\StubCheck;

final class AuditorTest extends TestCase
{
    private function ctx(?string $keyword = 'kw', bool $offline = false, bool $restricted = false): CheckContext
    {
        $site = new class implements SiteIndex {
            public function pagesWithTitle(string $title): array
            {
                return [];
            }

            public function pagesWithDescription(string $description): array
            {
                return [];
            }

            public function pagesWithKeyword(string $keyword): array
            {
                return [];
            }
        };
        $media = new class implements MediaResolver {
            public function resolve(string $src): ?MediaInfo
            {
                return str_contains($src, 'unknown') ? null : new MediaInfo(basename($src), '', null, '');
            }
        };
        $links = new class implements LinkResolver {
            public function resolve(string $href): LinkTarget
            {
                throw new \LogicException('unused');
            }
        };

        return new CheckContext(
            $keyword, [], 'de', $offline, $restricted, false, false, false, null, false,
            [], 'de', 'example.test', ['example.test'], null, 'slug',
            new Thresholds(), $site, $media, $links,
        );
    }

    private function page(string $html = '<html><head><title>T</title><meta name="description" content="D"></head><body><main><p>x</p></main></body></html>'): PageSnapshot
    {
        return new PageSnapshot('https://example.test/', $html, 200);
    }

    /** @param list<Finding> $findings */
    private function find(array $findings, string $id): Finding
    {
        foreach ($findings as $f) {
            if ($f->checkId === $id) {
                return $f;
            }
        }
        $this->fail("no finding for $id");
    }

    public function testRestrictedGating(): void
    {
        $meta = new StubCheck('meta.title', Group::Meta);
        $content = new StubCheck('content.words', Group::Content);
        $exposed = new StubCheck('index.restricted_exposed', Group::Index);
        $index = new StubCheck('index.robots', Group::Index);
        $kw = new StubCheck('keyword.title', Group::Keyword);
        $geo = new StubCheck('geo.facts', Group::Geo);
        $r = (new Auditor([$meta, $content, $exposed, $index, $kw, $geo]))->audit($this->page(), $this->ctx(restricted: true));

        foreach (['meta.title', 'index.robots', 'keyword.title', 'geo.facts'] as $id) {
            $f = $this->find($r->findings, $id);
            $this->assertSame(Severity::Na, $f->severity);
            $this->assertSame('seo_audit_na_restricted', $f->messageKey);
        }
        $this->assertSame(0, $meta->runs);
        $this->assertSame(Severity::Ok, $this->find($r->findings, 'content.words')->severity);
        $this->assertSame(Severity::Ok, $this->find($r->findings, 'index.restricted_exposed')->severity);
        $this->assertCount(6, $r->findings);
    }

    public function testOfflineGating(): void
    {
        $dep = new StubCheck('meta.dep', Group::Meta, statusDependent: true);
        $indep = new StubCheck('meta.indep', Group::Meta);
        $r = (new Auditor([$dep, $indep]))->audit($this->page(), $this->ctx(offline: true));

        $this->assertSame('seo_audit_na_offline', $this->find($r->findings, 'meta.dep')->messageKey);
        $this->assertSame(Severity::Na, $this->find($r->findings, 'meta.dep')->severity);
        $this->assertSame(Severity::Ok, $this->find($r->findings, 'meta.indep')->severity);
        $this->assertSame(0, $dep->runs);
    }

    public function testNoKeyword(): void
    {
        $kw = new StubCheck('keyword.title', Group::Keyword);
        $other = new StubCheck('content.words', Group::Content);
        $r = (new Auditor([$kw, $other]))->audit($this->page(), $this->ctx(keyword: null));

        $f = $this->find($r->findings, 'keyword.title');
        $this->assertSame(Severity::Na, $f->severity);
        $this->assertSame('seo_audit_na_no_keyword', $f->messageKey);
        $this->assertSame(Severity::Ok, $this->find($r->findings, 'content.words')->severity);
    }

    public function testBlankKeywordCountsAsNoKeyword(): void
    {
        $kw = new StubCheck('keyword.title', Group::Keyword);
        $r = (new Auditor([$kw]))->audit($this->page(), $this->ctx(keyword: '  '));
        $this->assertSame('seo_audit_na_no_keyword', $this->find($r->findings, 'keyword.title')->messageKey);
        $this->assertSame(0, $kw->runs);
    }

    public function testExceptionIsolated(): void
    {
        $bad = new StubCheck('content.bad', Group::Content, action: static function (): void {
            throw new RuntimeException('boom');
        });
        $good = new StubCheck('content.good', Group::Content);
        $r = (new Auditor([$bad, $good]))->audit($this->page(), $this->ctx());

        $f = $this->find($r->findings, 'content.bad');
        $this->assertSame(Severity::Info, $f->severity);
        $this->assertSame('seo_audit_check_failed', $f->messageKey);
        $this->assertSame(['detail' => 'boom'], $f->params);
        $this->assertSame(Severity::Ok, $this->find($r->findings, 'content.good')->severity);
    }

    public function testResultMetadata(): void
    {
        $html = '<html><head><title>Titel</title><meta name="description" content="Beschr"></head><body>'
            . '<img src="/a/one.jpg"><main><img src="/m/two.jpg"><img src="/m/unknown.jpg"><img src="/m/two.jpg"><img src="/m/three.png"></main></body></html>';
        $r = (new Auditor([new StubCheck('content.words', Group::Content, 4)]))->audit($this->page($html), $this->ctx());

        $this->assertSame('Titel', $r->title);
        $this->assertSame('Beschr', $r->description);
        $this->assertSame(['two.jpg', 'three.png'], $r->mediaFiles);
        $this->assertSame(100, $r->score);
        $this->assertNotNull($r->report);
        $this->assertSame($r->score, $r->report->score);
        $this->assertSame('green', $r->lights['seo']);
    }

    public function testMentionsAndLinkedArticlesFilled(): void
    {
        $links = new InMemoryLinkResolver([
            '/a' => new LinkTarget(LinkKind::InternalOnline, null, new PageRef('article', 7, 1, 'A')),
            '/a-again' => new LinkTarget(LinkKind::InternalOnline, null, new PageRef('article', 7, 1, 'A')),
            '/b' => new LinkTarget(LinkKind::InternalOnline, null, new PageRef('article', 9, 1, 'B')),
            '/off' => new LinkTarget(LinkKind::InternalOffline, null, new PageRef('article', 11, 1, 'C')),
        ]);
        $context = ContextBuilder::create()
            ->with('projectKeywords', [new ProjectKeyword(3, 'Eisen'), new ProjectKeyword(4, 'Preis')])
            ->links($links)
            ->build();
        $html = '<html><head><title>T</title></head><body><nav><a href="/b">Nav</a></nav>'
            . '<main><p>Bei Eisenmangel hilft <a href="/a">Beratung</a> und <a href="/a-again">mehr</a>.</p>'
            . '<p><a href="/off">offline</a> <a href="https://extern.test/">extern</a></p></main></body></html>';

        $r = (new Auditor([]))->audit($this->page($html), $context);

        $this->assertSame([3], $r->mentions);
        $this->assertSame([7], $r->linkedArticles);
    }

    public function testCoverageDefaultsEmpty(): void
    {
        $r = (new Auditor([]))->audit($this->page(), $this->ctx());
        $this->assertSame([], $r->mentions);
        $this->assertSame([], $r->linkedArticles);
    }

    public function testHiddenContentIsNoMention(): void
    {
        $context = ContextBuilder::create()
            ->with('projectKeywords', [new ProjectKeyword(3, 'Eisen')])
            ->build();
        $html = '<html><head><title>T</title></head><body><main><div hidden>Eisenmangel <a href="/a">x</a></div>'
            . '<p hidden>Eisenmangel</p><p>Nichts hier.</p></main></body></html>';

        $r = (new Auditor([]))->audit($this->page($html), $context);

        $this->assertSame([], $r->mentions);
        $this->assertTrue($r->coverageComplete);
    }

    public function testFailingLinkResolverMarksCoverageIncomplete(): void
    {
        $r = (new Auditor([]))->audit(
            $this->page('<html><head><title>T</title></head><body><main><p>Eisen <a href="/a">x</a></p></main></body></html>'),
            $this->ctx(),
        );

        $this->assertFalse($r->coverageComplete);
        $this->assertSame([], $r->linkedArticles);
    }

    /** Projektprüfung mit fester Meldung, die eine Kernprüfung ersetzt. */
    private static function superseding(string $id, Severity $severity, ?string $locator): CheckInterface
    {
        return new class ($id, $severity, $locator) implements CheckInterface, SupersedesFindings {
            public function __construct(private string $id, private Severity $severity, private ?string $locator)
            {
            }

            public function id(): string
            {
                return $this->id;
            }

            public function group(): Group
            {
                return Group::Media;
            }

            public function weight(): int
            {
                return 2;
            }

            public function statusDependent(CheckContext $c): bool
            {
                return false;
            }

            public function supersedes(): array
            {
                return ['content.filename_text'];
            }

            public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
            {
                return [new Finding($this->id, $this->severity, 'stub', [], $this->locator)];
            }
        };
    }

    /** @param list<string> $locators */
    private static function core(string $id, array $locators): CheckInterface
    {
        return new class ($id, $locators) implements CheckInterface {
            /** @param list<string> $locators */
            public function __construct(private string $id, private array $locators)
            {
            }

            public function id(): string
            {
                return $this->id;
            }

            public function group(): Group
            {
                return Group::Content;
            }

            public function weight(): int
            {
                return 3;
            }

            public function statusDependent(CheckContext $c): bool
            {
                return false;
            }

            public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
            {
                return array_map(fn (string $l): Finding => new Finding($this->id, Severity::Error, 'core', [], $l), $this->locators);
            }
        };
    }

    public function testSupersedingFindingRemovesCoreFindingForSameLocator(): void
    {
        $core = self::core('content.filename_text', ['IMG_1234.jpg', 'andere Überschrift.pdf']);
        $project = self::superseding('projekt.download_title', Severity::Error, "img_\u{00AD}1234.JPG");
        $r = (new Auditor([$core, $project]))->audit($this->page(), $this->ctx());

        $coreFindings = array_values(array_filter($r->findings, static fn (Finding $f): bool => $f->checkId === 'content.filename_text'));
        $this->assertCount(1, $coreFindings);
        $this->assertSame('andere Überschrift.pdf', $coreFindings[0]->locator);
        $this->assertSame(Severity::Error, $this->find($r->findings, 'projekt.download_title')->severity);
    }

    public function testSupersedesIgnoresNonStrings(): void
    {
        $core = self::core('content.filename_text', ['IMG_1234.jpg']);
        $project = new class implements CheckInterface, SupersedesFindings {
            public function id(): string
            {
                return 'projekt.download_title';
            }

            public function group(): Group
            {
                return Group::Media;
            }

            public function weight(): int
            {
                return 2;
            }

            public function statusDependent(CheckContext $c): bool
            {
                return false;
            }

            public function supersedes(): array
            {
                return ['content.filename_text', 42, null, ''];
            }

            public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
            {
                return [new Finding('projekt.download_title', Severity::Warning, 'stub', [], 'IMG_1234.jpg')];
            }
        };
        $r = (new Auditor([$core, $project]))->audit($this->page(), $this->ctx());

        $this->assertSame(Severity::Na, $this->find($r->findings, 'content.filename_text')->severity);
    }

    public function testCoreCheckBecomesNaWhenEverythingIsSuperseded(): void
    {
        $core = self::core('content.filename_text', ['IMG_1234.jpg']);
        $project = self::superseding('projekt.download_title', Severity::Warning, 'IMG_1234.jpg');
        $r = (new Auditor([$core, $project]))->audit($this->page(), $this->ctx());

        $f = $this->find($r->findings, 'content.filename_text');
        $this->assertSame(Severity::Na, $f->severity);
        $this->assertSame('seo_audit_na_superseded', $f->messageKey);
    }

    public function testOkOrLocatorlessFindingsSupersedeNothing(): void
    {
        $core = self::core('content.filename_text', ['IMG_1234.jpg']);
        foreach ([[Severity::Ok, 'IMG_1234.jpg'], [Severity::Na, 'IMG_1234.jpg'], [Severity::Error, null]] as [$sev, $loc]) {
            $r = (new Auditor([$core, self::superseding('projekt.download_title', $sev, $loc)]))->audit($this->page(), $this->ctx());
            $this->assertSame(Severity::Error, $this->find($r->findings, 'content.filename_text')->severity);
        }
    }
}
