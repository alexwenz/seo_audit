<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Severity;

final class FindingTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $finding = new Finding(
            checkId: 'meta.title_length',
            severity: Severity::Warning,
            messageKey: 'seo_audit_title_too_long',
            params: ['px' => 640, 'lang' => 'de', 'empty' => null],
            locator: 'head > title',
            fixTarget: FixTarget::article(42),
        );

        $restored = Finding::fromArray($finding->toArray());

        $this->assertEquals($finding, $restored);
        $this->assertSame(Severity::Warning, $restored->severity);
    }

    public function testRoundTripWithDefaults(): void
    {
        $finding = new Finding('index.noindex', Severity::Ok, 'seo_audit_ok');

        $this->assertEquals($finding, Finding::fromArray($finding->toArray()));
    }

    public function testFromArrayWithoutDraftAndOutline(): void
    {
        $f = Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k']);
        $this->assertNull($f->draft);
        $this->assertNull($f->outline);
    }

    public function testDraftAndOutlineRoundTrip(): void
    {
        $outline = [['level' => 1, 'text' => 'A', 'jump' => false], ['level' => 3, 'text' => 'B', 'jump' => true]];
        $finding = new Finding('x', Severity::Warning, 'k', draft: 'Vorschlag', outline: $outline);
        $restored = Finding::fromArray($finding->toArray());
        $this->assertSame('Vorschlag', $restored->draft);
        $this->assertSame($outline, $restored->outline);
        $this->assertEquals($finding, $restored);
    }

    public function testPagesRoundTrip(): void
    {
        $finding = new Finding('meta.title_unique', Severity::Warning, 'k', ['count' => 2], 'A, B', pages: ['article:0:7:1', 'url:3:9:1']);
        $this->assertEquals($finding, Finding::fromArray($finding->toArray()));
        // Vor beta13 gespeicherte Ergebnisse kennen das Feld nicht.
        $this->assertNull(Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k'])->pages);
        $this->assertSame(['article:0:7:1'], Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k', 'pages' => [5, 'article:0:7:1', null]])->pages);
    }

    public function testToArrayStoresSeverityAsString(): void
    {
        $data = (new Finding('x', Severity::Blocker, 'k'))->toArray();

        $this->assertSame('blocker', $data['severity']);
    }

    public function testContextRoundTrip(): void
    {
        $finding = new Finding('media.alt', Severity::Error, 'k', [], 'a.jpg', null, 'Anwendung');
        $restored = Finding::fromArray($finding->toArray());
        $this->assertSame('Anwendung', $restored->context);
        $this->assertEquals($finding, $restored);

        $old = Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k']);
        $this->assertNull($old->context);
    }

    public function testRoundTripWithSlice(): void
    {
        $finding = new Finding('media.alt', Severity::Error, 'k', [], 'a.jpg', null, null, 42);
        $restored = Finding::fromArray($finding->toArray());
        $this->assertSame(42, $restored->slice);
        $this->assertEquals($finding, $restored);
        $this->assertNull(Finding::fromArray((new Finding('x', Severity::Ok, 'k'))->toArray())->slice);
    }

    public function testFromArrayWithoutSlice(): void
    {
        $old = Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k', 'context' => null]);
        $this->assertNull($old->slice);
        $cast = Finding::fromArray(['checkId' => 'x', 'severity' => 'ok', 'messageKey' => 'k', 'slice' => '7']);
        $this->assertSame(7, $cast->slice);
    }
}
