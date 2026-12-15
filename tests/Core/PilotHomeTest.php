<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Auditor;
use SeoAudit\Core\DefaultChecks;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\MediaInfo;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Tests\Support\CheckRunner;
use SeoAudit\Tests\Support\ContextBuilder;
use SeoAudit\Tests\Support\InMemoryMediaResolver;

final class PilotHomeTest extends TestCase
{
    /**
     * @param list<Finding> $findings
     * @return list<Finding>
     */
    private static function of(array $findings, string $checkId): array
    {
        return array_values(array_filter($findings, static fn (Finding $f): bool => $f->checkId === $checkId));
    }

    public function testHomepageRunsWithoutCrashAndReportsImages(): void
    {
        $html = (string) file_get_contents(__DIR__ . '/../fixtures/home.html');
        $doc = Document::fromHtml($html);
        $main = $doc->main(null);
        // Fixture hat 5 Bilder im Hauptbereich; die Dateinamen werden wie im Medienpool aufgelöst.
        $media = [];
        foreach ($doc->images($main->element) as $img) {
            $media[$img->src] = new MediaInfo(basename((string) parse_url($img->src, PHP_URL_PATH)), '', null, '');
        }
        $c = ContextBuilder::create()->with('keyword', 'Gartenberatung')->media(new InMemoryMediaResolver($media))->build();

        $result = (new Auditor(DefaultChecks::all()))->audit(new PageSnapshot('https://example.test/', $html, 200), $c);

        CheckRunner::assertKeys($result->findings);
        foreach ($result->findings as $f) {
            self::assertNotSame('seo_audit_check_failed', $f->messageKey, $f->checkId . ' crashed: ' . json_encode($f->params));
        }

        $h1 = self::of($result->findings, 'content.h1');
        self::assertCount(1, $h1);
        self::assertSame(Severity::Ok, $h1[0]->severity);

        $kwH1 = self::of($result->findings, 'keyword.h1');
        self::assertSame(Severity::Ok, $kwH1[0]->severity, 'Garten-<br>beratung muss das Keyword Gartenberatung treffen');

        $alt = self::of($result->findings, 'media.alt');
        self::assertNotEmpty($alt);
        self::assertNotNull($alt[0]->locator, 'media.alt muss sich auf ein konkretes Bild beziehen');
        self::assertNotSame('', $alt[0]->locator);

        // Der Dateiname img1006_website_teaser-klein.png steht in der Fixture nur in og:image/twitter:image,
        // nicht als Überschrift oder Linktext. Der Fall wird in ContentChecksTest::testFilenameTextHeadingAndLink abgedeckt.
        self::assertSame(Severity::Ok, self::of($result->findings, 'content.filename_text')[0]->severity);
    }

    public function testRestrictedOfflinePage(): void
    {
        $html = '<!doctype html><html lang="de"><head><title>Geschützt</title><meta name="robots" content="noindex"></head><body><main>'
            . '<h1>Fachkreis-Bereich mit Informationen</h1><h2>Unterthema</h2><p>' . str_repeat('Text ', 320) . '</p>'
            . '<img src="/m/a.jpg" alt="Ein Bild" width="10" height="10"></main></body></html>';
        $builder = ContextBuilder::create()
            ->with('restricted', true)->with('offline', true)->with('autoIndex', true)
            ->with('keyword', 'Fachkreis')->with('inSitemap', false)
            ->media(new InMemoryMediaResolver(['/m/a.jpg' => new MediaInfo('a.jpg', 'Ein Bild', null, '')]));
        $page = new PageSnapshot('https://example.test/geschuetzt', $html, 200);

        $result = (new Auditor(DefaultChecks::all()))->audit($page, $builder->build());

        $checks = [];
        foreach (DefaultChecks::all() as $check) {
            $checks[$check->id()] = $check->group();
        }
        foreach ($result->findings as $f) {
            self::assertNotSame(Severity::Blocker, $f->severity, $f->checkId);
            $group = $checks[$f->checkId];
            if (in_array($group, [Group::Meta, Group::Index, Group::Keyword], true) && $f->checkId !== 'index.restricted_exposed') {
                self::assertSame(Severity::Na, $f->severity, $f->checkId);
            }
        }
        self::assertSame(Severity::Ok, self::of($result->findings, 'index.restricted_exposed')[0]->severity);

        // Die Ampel kommt nur aus Content und Media: dieselbe Seite nur mit diesen Prüfungen ergibt dieselbe Farbe.
        $onlyContentMedia = array_values(array_filter(
            DefaultChecks::all(),
            static fn ($ch): bool => in_array($ch->group(), [Group::Content, Group::Media], true),
        ));
        $expected = (new Auditor($onlyContentMedia))->audit($page, $builder->build());
        self::assertSame($expected->lights['seo'], $result->lights['seo']);
    }
}
