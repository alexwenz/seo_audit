<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\PageRef;
use SeoAudit\Redaxo\SeocheckupImport;

final class SeocheckupImportTest extends TestCase
{
    /** @return array{ref: PageRef, keyword: string} */
    private static function candidate(int $id, string $keyword, string $type = PageRef::TYPE_ARTICLE): array
    {
        return ['ref' => new PageRef($type, $id, 1, 'x'), 'keyword' => $keyword];
    }

    public function testNeverOverwritesExisting(): void
    {
        $a = self::candidate(1, 'neu');
        $plan = SeocheckupImport::plan([$a], [$a['ref']->key() => 'alt']);
        $this->assertSame([], $plan['import']);
        $this->assertSame(1, $plan['skippedExisting']);
    }

    public function testBlankExistingCountsAsFree(): void
    {
        $a = self::candidate(1, 'neu');
        $plan = SeocheckupImport::plan([$a], [$a['ref']->key() => '  ']);
        $this->assertCount(1, $plan['import']);
    }

    public function testSkipsEmptyAndWhitespace(): void
    {
        $plan = SeocheckupImport::plan([self::candidate(1, ''), self::candidate(2, " \t\n ")], []);
        $this->assertSame([], $plan['import']);
        $this->assertSame(2, $plan['skippedEmpty']);
    }

    public function testNormalisesSpaces(): void
    {
        $plan = SeocheckupImport::plan([self::candidate(1, "  cas   nummer\tliste ")], []);
        $this->assertSame('cas nummer liste', $plan['import'][0]['keyword']);
    }

    public function testCountsAddUp(): void
    {
        $c = [self::candidate(1, 'a'), self::candidate(2, ''), self::candidate(3, 'c'), self::candidate(4, 'd', PageRef::TYPE_URL)];
        $plan = SeocheckupImport::plan($c, [$c[2]['ref']->key() => 'vorhanden']);
        $this->assertSame(count($c), count($plan['import']) + $plan['skippedExisting'] + $plan['skippedEmpty']);
        $this->assertSame([1, 1, 2], [$plan['skippedEmpty'], $plan['skippedExisting'], count($plan['import'])]);
    }

    private static function row(string $keyword, bool $root, int $rowId, int $data = 5): array
    {
        return ['ref' => new PageRef(PageRef::TYPE_URL, $data, 1, '', 2), 'keyword' => $keyword, 'root' => $root, 'rowId' => $rowId];
    }

    public function testPickRootWinsOverNonRoot(): void
    {
        $picked = SeocheckupImport::pickPerPage([self::row('unterpfad', false, 3), self::row('wurzel', true, 9)]);
        $this->assertCount(1, $picked);
        $this->assertSame('wurzel', $picked[0]['keyword']);
    }

    public function testPickFirstByIdAmongNonRoot(): void
    {
        $picked = SeocheckupImport::pickPerPage([self::row('spaet', false, 8), self::row('frueh', false, 4)]);
        $this->assertSame('frueh', $picked[0]['keyword']);
    }

    public function testPickFirstByIdAmongRoots(): void
    {
        $picked = SeocheckupImport::pickPerPage([self::row('b', true, 8), self::row('a', true, 4)]);
        $this->assertSame('a', $picked[0]['keyword']);
    }

    public function testPickIgnoresBlankRootAndKeepsPagesApart(): void
    {
        $picked = SeocheckupImport::pickPerPage([self::row(' ', true, 1), self::row('unterpfad', false, 2), self::row('andere', true, 3, 6)]);
        $this->assertCount(2, $picked);
        $this->assertSame(['unterpfad', 'andere'], array_column($picked, 'keyword'));
    }

    public function testDuplicatesCollapseAndCountsAddUp(): void
    {
        $picked = SeocheckupImport::pickPerPage([self::row('a', true, 1), self::row('b', true, 2), self::row('c', false, 3), self::row('d', true, 4, 6)]);
        $plan = SeocheckupImport::plan($picked, []);
        $this->assertCount(2, $picked);
        $this->assertSame(2, count($plan['import']) + $plan['skippedExisting'] + $plan['skippedEmpty']);
    }

    public function testUrlCandidatesWithoutKnownPageAreDropped(): void
    {
        $art = self::candidate(1, 'a');
        $known = self::candidate(2, 'b', PageRef::TYPE_URL);
        $orphan = self::candidate(3, 'c', PageRef::TYPE_URL);

        $r = SeocheckupImport::keepKnownUrls([$art, $known, $orphan], [$known['ref']->key()]);
        $this->assertSame([$art, $known], $r['kept']);
        $this->assertSame(1, $r['dropped']);

        $unknown = SeocheckupImport::keepKnownUrls([$art, $known], null);
        $this->assertSame([$art], $unknown['kept']);
        $this->assertSame(1, $unknown['dropped']);
    }
}
