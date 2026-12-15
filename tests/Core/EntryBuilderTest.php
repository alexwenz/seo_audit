<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\EntryBuilder;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Severity;

final class EntryBuilderTest extends TestCase
{
    private static function impact(string $id, Severity $worst, int $impact, int $weight = 2): CheckImpact
    {
        return new CheckImpact($id, Group::Content, $weight, $worst, $impact, 0.0);
    }

    public function testGroupsPerCheck(): void
    {
        $findings = [
            new Finding('media.alt', Severity::Error, 'k_missing', [], 'a.jpg'),
            new Finding('media.alt', Severity::Error, 'k_missing', [], 'b.jpg'),
            new Finding('media.alt', Severity::Info, 'k_empty_unknown', [], 'c.jpg'),
        ];
        $entries = EntryBuilder::build($findings, ['media.alt' => self::impact('media.alt', Severity::Error, 5)]);
        $this->assertCount(1, $entries);
        $e = $entries[0];
        $this->assertSame('red', $e->bucket);
        $this->assertSame(2, $e->count);
        $this->assertSame('k_missing', $e->messageKey);
        $this->assertSame(5, $e->impact);
        $this->assertSame(Severity::Error, $e->worst);
        $this->assertSame(['k_missing'], array_keys($e->blocks));
        $this->assertCount(2, $e->blocks['k_missing']);
    }

    public function testOrderByImpact(): void
    {
        $findings = [
            new Finding('a', Severity::Error, 'k'),
            new Finding('b', Severity::Error, 'k'),
        ];
        $entries = EntryBuilder::build($findings, [
            'a' => self::impact('a', Severity::Error, 3),
            'b' => self::impact('b', Severity::Error, 8),
        ]);
        $this->assertSame(['b', 'a'], array_map(static fn ($e) => $e->checkId, $entries));
    }

    public function testWithoutImpacts(): void
    {
        $entries = EntryBuilder::build([
            new Finding('b', Severity::Error, 'k'),
            new Finding('a', Severity::Warning, 'k'),
        ], []);
        $this->assertCount(2, $entries);
        $this->assertSame(0, $entries[0]->impact);
        $this->assertSame('b', $entries[0]->checkId);
    }

    public function testYellowBucket(): void
    {
        $entries = EntryBuilder::build([
            new Finding('a', Severity::Warning, 'k_w'),
            new Finding('a', Severity::Ok, 'k_ok'),
        ], ['a' => self::impact('a', Severity::Warning, 2)]);
        $this->assertCount(1, $entries);
        $this->assertSame('yellow', $entries[0]->bucket);
        $this->assertSame(['k_w'], array_keys($entries[0]->blocks));
    }

    public function testChecksWithoutOpenWorstAreSkipped(): void
    {
        $entries = EntryBuilder::build([
            new Finding('a', Severity::Ok, 'k'),
            new Finding('b', Severity::Info, 'k'),
        ], ['a' => self::impact('a', Severity::Ok, 0), 'b' => self::impact('b', Severity::Info, 0)]);
        $this->assertSame([], $entries);
    }

    public function testBlockerBucketIsRedAndKeepsErrors(): void
    {
        $entries = EntryBuilder::build([
            new Finding('a', Severity::Blocker, 'k_b'),
            new Finding('a', Severity::Error, 'k_e'),
            new Finding('a', Severity::Warning, 'k_w'),
        ], ['a' => self::impact('a', Severity::Blocker, 40)]);
        $this->assertSame('red', $entries[0]->bucket);
        $this->assertSame(Severity::Blocker, $entries[0]->worst);
        // Bucket-Meldungen zuerst, danach die übrigen offenen (Warning).
        $this->assertSame(['k_b', 'k_e', 'k_w'], array_keys($entries[0]->blocks));
        $this->assertSame('k_b', $entries[0]->messageKey);
        $this->assertSame(1, $entries[0]->count);
    }

    public function testRedEntryKeepsWarningsAfterBucketFindings(): void
    {
        $entries = EntryBuilder::build([
            new Finding('a', Severity::Warning, 'k_w', [], 'w1'),
            new Finding('a', Severity::Error, 'k_e', [], 'e1'),
            new Finding('a', Severity::Warning, 'k_w', [], 'w2'),
            new Finding('a', Severity::Info, 'k_i'),
            new Finding('a', Severity::Ok, 'k_ok'),
        ], ['a' => self::impact('a', Severity::Error, 4)]);
        $this->assertCount(1, $entries);
        $e = $entries[0];
        $this->assertSame('red', $e->bucket);
        // Titel und Anzahl nur aus dem Bucket, obwohl k_w häufiger ist.
        $this->assertSame('k_e', $e->messageKey);
        $this->assertSame(1, $e->count);
        $this->assertSame(['k_e', 'k_w'], array_keys($e->blocks));
        $this->assertSame(['w1', 'w2'], array_map(static fn (Finding $f) => $f->locator, $e->blocks['k_w']));
    }

    public function testShareDoesNotChangeOrder(): void
    {
        // Gleicher Hebel, gleiche Schwere, gleiches Gewicht: checkId entscheidet, share ändert daran nichts.
        $entries = EntryBuilder::build([
            new Finding('b', Severity::Warning, 'k'),
            new Finding('a', Severity::Warning, 'k'),
        ], [
            'a' => new CheckImpact('a', Group::Content, 2, Severity::Warning, 3, 0.4),
            'b' => new CheckImpact('b', Group::Content, 2, Severity::Warning, 3, 2.5),
        ]);
        $this->assertSame(['a', 'b'], array_map(static fn ($e) => $e->checkId, $entries));
    }
}
