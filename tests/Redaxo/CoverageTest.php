<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Coverage;

final class CoverageTest extends TestCase
{
    /** @return array<string, mixed> */
    private function page(int $id, string $focus, array $mentions = [], array $linked = [], string $version = 'v1', string $state = 'ok'): array
    {
        return ['key' => 'article:0:' . $id . ':1', 'type' => 'article', 'id' => $id, 'keyword' => $focus, 'state' => $state, 'mentions' => $mentions, 'linked' => $linked, 'keywordsVersion' => $version];
    }

    public function testAssignedCompetingAndMentionsWithoutLink(): void
    {
        $keywords = [
            ['id' => 1, 'keyword' => 'Frauengesundheit', 'synonyms' => ['Women health'], 'note' => ''],
            ['id' => 2, 'keyword' => 'Eisen', 'synonyms' => [], 'note' => ''],
        ];
        $pages = [
            $this->page(10, '  frauengesundheit '),
            $this->page(11, 'Women Health'),
            $this->page(12, '', [1], []),          // erwähnt, kein Link
            $this->page(13, '', [1], [10]),        // erwähnt, verlinkt
            $this->page(14, '', [1], [], 'old'),   // veraltet: unbekannt
        ];

        $r = Coverage::build($keywords, $pages, 'v1');

        $this->assertSame([10, 11], array_column($r[0]['assigned'], 'id'));
        $this->assertTrue($r[0]['competing']);
        $this->assertSame([12], array_column($r[0]['mentionsWithoutLink'], 'id'));
        $this->assertTrue($r[0]['stale']);
        $this->assertSame([], $r[1]['assigned']);
        $this->assertFalse($r[1]['competing']);
        $this->assertSame([], $r[1]['mentionsWithoutLink']);
    }

    public function testUrlPageCountsAndIdCollisionWithArticleIsKept(): void
    {
        $keywords = [['id' => 1, 'keyword' => 'Eisen', 'synonyms' => [], 'note' => '']];
        $article = ['key' => 'article:0:5:1', 'type' => 'article'] + $this->page(5, 'Eisen');
        $url = ['key' => 'url:1:5:1', 'type' => 'url'] + $this->page(5, 'eisen');
        $mentioning = ['key' => 'article:0:7:1', 'type' => 'article'] + $this->page(7, '', [1]);

        $r = Coverage::build($keywords, [$article, $url, $mentioning], 'v1');
        $this->assertCount(2, $r[0]['assigned']);
        $this->assertTrue($r[0]['competing']);
        $this->assertSame([7], array_column($r[0]['mentionsWithoutLink'], 'id'));

        $onlyUrl = Coverage::build($keywords, [$url], 'v1');
        $this->assertCount(1, $onlyUrl[0]['assigned']);
        $this->assertFalse($onlyUrl[0]['competing']);
    }

    public function testCountAssignedFollowsBuild(): void
    {
        $keywords = [
            ['id' => 1, 'keyword' => 'Frauengesundheit', 'synonyms' => ['Women health'], 'note' => ''],
            ['id' => 2, 'keyword' => 'Eisen', 'synonyms' => [], 'note' => ''],
            ['id' => 3, 'keyword' => 'Magnesium', 'synonyms' => ['Mg', ''], 'note' => ''],
        ];
        $focus = ['', '  frauengesundheit ', 'Women Health', 'Zink', 'EISEN'];
        $pages = array_map(fn (int $i): array => $this->page($i + 1, $focus[$i]), array_keys($focus));
        $built = array_filter(Coverage::build($keywords, $pages, 'v1'), static fn (array $row): bool => $row['assigned'] !== []);

        $this->assertSame(2, Coverage::countAssigned($keywords, $focus));
        $this->assertCount(2, $built);
        $this->assertSame(0, Coverage::countAssigned($keywords, []));
        $this->assertSame(0, Coverage::countAssigned([], $focus));
    }

    public function testNotStaleWhenAllCurrent(): void
    {
        $r = Coverage::build([['id' => 1, 'keyword' => 'A', 'synonyms' => [], 'note' => '']], [$this->page(1, 'a'), $this->page(2, '', [], [], '', 'unreachable')], 'v1');
        $this->assertFalse($r[0]['stale']);
        $this->assertFalse($r[0]['competing']);
    }
}
