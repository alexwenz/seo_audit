<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core\Check;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\Check\Index\BreadcrumbMarkupCheck;
use SeoAudit\Core\Check\Index\CanonicalCheck;
use SeoAudit\Core\Check\Index\HreflangCheck;
use SeoAudit\Core\Check\Index\RestrictedExposedCheck;
use SeoAudit\Core\Check\Index\RobotsCheck;
use SeoAudit\Core\Check\Index\SitemapCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;

final class IndexChecksTest extends TestCase
{
    private const URL = 'https://Example.test/seite/';

    private function run1(CheckInterface $check, string $head, ?CheckContext $c = null): Finding
    {
        $html = '<!doctype html><html lang="de"><head>' . $head . '</head><body><main><p>x</p></main></body></html>';
        $doc = Document::fromHtml($html);
        $res = $check->run($doc, $doc->main(null), new PageSnapshot(self::URL, $html, 200), $c ?? ContextBuilder::create()->build());
        self::assertCount(1, $res);
        CheckRunner::assertKeys($res);

        return $res[0];
    }

    private function ctx(string $field, mixed $value): CheckContext
    {
        return ContextBuilder::create()->with($field, $value)->build();
    }

    public function testNoindexIsBlocker(): void
    {
        $f = $this->run1(new RobotsCheck(), '<meta name="robots" content="index, NoIndex">');
        self::assertSame(Severity::Blocker, $f->severity);
    }

    public function testNoindexIntentionalIsInfo(): void
    {
        $f = $this->run1(new RobotsCheck(), '<meta name="robots" content="noindex,follow">', $this->ctx('intentionalNoindex', true));
        self::assertSame(Severity::Info, $f->severity);
    }

    public function testMissingCanonicalIsFineOnIntentionalNoindex(): void
    {
        $noindex = '<meta name="robots" content="noindex, nofollow">';
        $f = $this->run1(new CanonicalCheck(), $noindex, $this->ctx('intentionalNoindex', true));
        self::assertSame([Severity::Info, 'seo_audit_index_canonical_noindex'], [$f->severity, $f->messageKey]);

        // Ungewolltes noindex, oder das Template gibt trotz der Einstellung index aus: Das Canonical fehlt wirklich.
        self::assertSame(Severity::Warning, $this->run1(new CanonicalCheck(), $noindex)->severity);
        self::assertSame(Severity::Warning, $this->run1(new CanonicalCheck(), '<meta name="robots" content="index, follow">', $this->ctx('intentionalNoindex', true))->severity);
        // Ein Canonical auf eine andere Adresse bleibt auch bei noindex ein Befund.
        $elsewhere = $this->run1(new CanonicalCheck(), $noindex . '<link rel="canonical" href="https://example.test/andere/">', $this->ctx('intentionalNoindex', true));
        self::assertSame('seo_audit_index_canonical_elsewhere', $elsewhere->messageKey);
    }

    public function testRobotsOk(): void
    {
        self::assertSame(Severity::Ok, $this->run1(new RobotsCheck(), '')->severity);
        self::assertSame(Severity::Ok, $this->run1(new RobotsCheck(), '<meta name="robots" content="index,follow">')->severity);
    }

    public function testRobotsStatusDependentFollowsAutoIndex(): void
    {
        self::assertTrue((new RobotsCheck())->statusDependent($this->ctx('autoIndex', true)));
        self::assertFalse((new RobotsCheck())->statusDependent($this->ctx('autoIndex', false)));
    }

    public function testCanonicalMissingWarning(): void
    {
        self::assertSame(Severity::Warning, $this->run1(new CanonicalCheck(), '')->severity);
    }

    public function testCanonicalSelfOkIgnoringCaseAndSlash(): void
    {
        $f = $this->run1(new CanonicalCheck(), '<link rel="canonical" href="https://example.TEST/seite">');
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testCanonicalRelativeSelfOk(): void
    {
        self::assertSame(Severity::Ok, $this->run1(new CanonicalCheck(), '<link rel="canonical" href="/seite/">')->severity);
    }

    public function testCanonicalSchemeRelativeSelfOk(): void
    {
        self::assertSame(Severity::Ok, $this->run1(new CanonicalCheck(), '<link rel="canonical" href="//example.test/seite/">')->severity);
    }

    public function testCanonicalDefaultPortIgnored(): void
    {
        self::assertSame(Severity::Ok, $this->run1(new CanonicalCheck(), '<link rel="canonical" href="https://example.test:443/seite/">')->severity);
    }

    public function testRestrictedExposedAndRobotsPointToSeoTab(): void
    {
        $f = $this->run1(new RestrictedExposedCheck(), '', $this->ctx('restricted', true));
        self::assertSame('seo_meta', $f->fixTarget);
    }

    public function testCanonicalElsewhereWarning(): void
    {
        $f = $this->run1(new CanonicalCheck(), '<link rel="canonical" href="https://example.test/andere/">');
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_index_canonical_elsewhere', $f->messageKey);
    }

    public function testCanonicalQueryDiffersIsElsewhere(): void
    {
        $f = $this->run1(new CanonicalCheck(), '<link rel="canonical" href="https://example.test/seite/?a=1">');
        self::assertSame(Severity::Warning, $f->severity);
    }

    public function testCanonicalElsewhereIntentionalOk(): void
    {
        $f = $this->run1(new CanonicalCheck(), '<link rel="canonical" href="https://example.test/andere/">', $this->ctx('intentionalCanonical', true));
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testCanonicalIsStatusDependent(): void
    {
        self::assertTrue((new CanonicalCheck())->statusDependent($this->ctx('autoIndex', false)));
    }

    public function testSitemapMissingWarning(): void
    {
        self::assertSame(Severity::Warning, $this->run1(new SitemapCheck(), '', $this->ctx('inSitemap', false))->severity);
    }

    public function testSitemapMissingButNoindexOk(): void
    {
        $f = $this->run1(new SitemapCheck(), '<meta name="robots" content="noindex">', $this->ctx('inSitemap', false));
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testSitemapUnknownInfoAndPresentOk(): void
    {
        self::assertSame(Severity::Info, $this->run1(new SitemapCheck(), '', $this->ctx('inSitemap', null))->severity);
        self::assertSame(Severity::Ok, $this->run1(new SitemapCheck(), '', $this->ctx('inSitemap', true))->severity);
        self::assertTrue((new SitemapCheck())->statusDependent($this->ctx('inSitemap', true)));
    }

    public function testHreflangSingleLanguageNa(): void
    {
        self::assertSame(Severity::Na, $this->run1(new HreflangCheck(), '', $this->ctx('expectedHreflangs', ['de']))->severity);
        self::assertSame(Severity::Na, $this->run1(new HreflangCheck(), '', $this->ctx('expectedHreflangs', []))->severity);
    }

    public function testHreflangMissingWarning(): void
    {
        $f = $this->run1(new HreflangCheck(), '<link rel="alternate" hreflang="de" href="https://example.test/">', $this->ctx('expectedHreflangs', ['de', 'en', 'fr']));
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('en, fr', $f->params['languages']);
        self::assertSame('en, fr', $f->locator);
    }

    public function testHreflangCompleteOkWithRegionCodes(): void
    {
        $head = '<link rel="alternate" hreflang="de-DE" href="https://example.test/"><link rel="alternate" hreflang="en" href="https://example.test/en/">';
        self::assertSame(Severity::Ok, $this->run1(new HreflangCheck(), $head, $this->ctx('expectedHreflangs', ['de', 'en']))->severity);
    }

    public function testRestrictedExposedNaWhenNotRestricted(): void
    {
        self::assertSame(Severity::Na, $this->run1(new RestrictedExposedCheck(), '')->severity);
    }

    public function testRestrictedExposedWarning(): void
    {
        $c = $this->ctx('restricted', true);
        self::assertSame(Severity::Warning, $this->run1(new RestrictedExposedCheck(), '', $c)->severity);
        $inMap = ContextBuilder::create()->with('restricted', true)->with('inSitemap', true)->build();
        $f = $this->run1(new RestrictedExposedCheck(), '<meta name="robots" content="noindex">', $inMap);
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_index_restricted_exposed_sitemap', $f->messageKey);
    }

    public function testRestrictedProtectedOk(): void
    {
        $c = ContextBuilder::create()->with('restricted', true)->with('inSitemap', false)->build();
        self::assertSame(Severity::Ok, $this->run1(new RestrictedExposedCheck(), '<meta name="robots" content="noindex">', $c)->severity);
    }

    public function testMetadata(): void
    {
        $c = ContextBuilder::create()->build();
        $rows = [
            [new RobotsCheck(), 'index.robots', 5],
            [new CanonicalCheck(), 'index.canonical', 2],
            [new SitemapCheck(), 'index.sitemap', 1],
            [new HreflangCheck(), 'index.hreflang', 2],
            [new RestrictedExposedCheck(), 'index.restricted_exposed', 2],
        ];
        foreach ($rows as [$check, $id, $w]) {
            self::assertSame($id, $check->id());
            self::assertSame($w, $check->weight());
        }
        self::assertFalse((new HreflangCheck())->statusDependent($c));
    }


    private const CRUMB = '<nav aria-label="Navigationspfad"><ol class="uk-breadcrumb"><li><a href="/">Startseite</a></li><li>Kontakt</li></ol></nav>';

    private static function ld(string $json): string
    {
        return '<script type="application/ld+json">' . $json . '</script>';
    }

    public function testBreadcrumbWithoutMarkupWarns(): void
    {
        $f = CheckRunner::run(new BreadcrumbMarkupCheck(), self::CRUMB)[0];
        self::assertSame(Severity::Warning, $f->severity);
        self::assertSame('seo_audit_index_breadcrumb_markup_warning', $f->messageKey);
        self::assertNull($f->fixTarget);
    }

    public function testBreadcrumbInHeaderIsFound(): void
    {
        $f = CheckRunner::run(new BreadcrumbMarkupCheck(), '<header>' . self::CRUMB . '</header><main><p>x</p></main>', null, '', false)[0];
        self::assertSame(Severity::Warning, $f->severity);
    }

    public function testBreadcrumbWithJsonLdIsOk(): void
    {
        $f = CheckRunner::run(new BreadcrumbMarkupCheck(), self::CRUMB, null, self::ld('{"@type":"BreadcrumbList"}'))[0];
        self::assertSame(Severity::Ok, $f->severity);
    }

    public function testBreadcrumbWithMicrodataIsOk(): void
    {
        $body = '<nav aria-label="Navigationspfad"><ol itemscope itemtype="https://schema.org/BreadcrumbList"><li><a href="/">Start</a></li></ol></nav>';
        self::assertSame(Severity::Ok, CheckRunner::run(new BreadcrumbMarkupCheck(), $body)[0]->severity);
    }

    public function testHiddenBreadcrumbIsNa(): void
    {
        $body = '<nav aria-label="Navigationspfad" hidden><ol><li><a href="/">Start</a></li></ol></nav>';
        self::assertSame(Severity::Na, CheckRunner::run(new BreadcrumbMarkupCheck(), $body)[0]->severity);
    }

    public function testNoBreadcrumbIsNa(): void
    {
        self::assertSame(Severity::Na, CheckRunner::run(new BreadcrumbMarkupCheck(), '<p>x</p>')[0]->severity);
    }

    public function testBreadcrumbWithoutLinkIsNa(): void
    {
        $body = '<ol class="uk-breadcrumb"><li>Startseite</li><li>Kontakt</li></ol>';
        self::assertSame(Severity::Na, CheckRunner::run(new BreadcrumbMarkupCheck(), $body)[0]->severity);
    }

    public function testEnglishLabelIsFound(): void
    {
        $body = '<nav aria-label="Breadcrumb"><ul><li><a href="/">Home</a></li></ul></nav>';
        self::assertSame(Severity::Warning, CheckRunner::run(new BreadcrumbMarkupCheck(), $body)[0]->severity);
    }
    public function testBreadcrumbOnStartPageIsNa(): void
    {
        $c = ContextBuilder::create()->with('isStartPage', true)->build();
        self::assertSame(Severity::Na, CheckRunner::run(new BreadcrumbMarkupCheck(), self::CRUMB, $c)[0]->severity);
    }

    public function testBreadcrumbWithInvalidJsonLdBlockIsNa(): void
    {
        $f = CheckRunner::run(new BreadcrumbMarkupCheck(), self::CRUMB, null, self::ld('{"@type": '))[0];
        self::assertSame(Severity::Na, $f->severity);
        self::assertSame('seo_audit_index_breadcrumb_markup_invalid_block', $f->messageKey);
    }
}
