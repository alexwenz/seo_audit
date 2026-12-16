<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\StructureTable;

/** HTML wie aus structure/pages/index.php (structure 2.20). */
final class StructureTableTest extends TestCase
{
    private const CAT_HEAD = '<thead><tr><th class="rex-table-icon"></th><th class="rex-table-id">ID</th><th class="rex-table-category">Kategorie</th>'
        . '<th class="rex-table-priority">Priorität</th><th class="rex-table-action" colspan="3">Status</th></tr></thead>';
    private const ART_HEAD = '<thead><tr><th class="rex-table-icon"></th><th class="rex-table-id">ID</th><th class="rex-table-article-name">Artikel</th>'
        . '<th class="rex-table-template">Template</th><th class="rex-table-date">Datum</th><th class="rex-table-priority">Priorität</th>'
        . '<th class="rex-table-action" colspan="3">Status</th></tr></thead>';
    private const TH = '<th class="rex-table-seo-audit">SEO</th>';

    private static function table(string $head, string ...$rows): string
    {
        return '<table class="table table-striped table-hover">' . $head . '<tbody>' . implode("\n", $rows) . '</tbody></table>';
    }

    private static function cat(string $id, string $name = 'Name', int $actions = 3, string $before = ''): string
    {
        return '<tr class="rex-status" data-status="1"><td class="rex-table-icon"><a href="#" title="a &gt; b"></a></td><td class="rex-table-id" data-title="ID">' . $id
            . '</td><td class="rex-table-category" data-title="Kategorie">' . $name . '</td>' . $before . '<td class="rex-table-priority" data-title="Priorität">1</td>'
            . str_repeat('<td class="rex-table-action">x</td>', $actions) . '</tr>';
    }

    private static function insert(string $html, array $category = [], array $article = []): string
    {
        return StructureTable::insert($html, 'SEO', ['category' => $category, 'article' => $article]);
    }

    public function testCategoryAndArticleRows(): void
    {
        $article = '<tr data-status="1" data-article-id="7" class="rex-status"><td class="rex-table-icon"></td><td class="rex-table-id" data-title="ID">7</td>'
            . '<td class="rex-table-article-name">A</td><td class="rex-table-template">T</td><td class="rex-table-date">D</td>'
            . '<td class="rex-table-priority">1</td><td class="rex-table-action">x</td></tr>';
        $html = '<p>vor</p>' . self::table(self::CAT_HEAD, self::cat('5'), self::cat('6')) . '<hr>' . self::table(self::ART_HEAD, $article) . '<p>nach</p>';

        self::assertSame(['category' => [5, 6], 'article' => [7]], StructureTable::ids($html));

        $out = self::insert($html, [5 => '<b>fünf</b>'], [7 => 'sieben']);
        self::assertSame(2, substr_count($out, self::TH . '<th class="rex-table-priority">'));
        self::assertStringContainsString('<td class="rex-table-seo-audit" data-title="SEO"><b>fünf</b></td><td class="rex-table-priority"', $out);
        self::assertStringContainsString('<td class="rex-table-seo-audit" data-title="SEO">sieben</td><td class="rex-table-priority"', $out);
        // Ohne Inhalt (ID 6) bleibt die Zelle leer, die Spalten stimmen trotzdem.
        self::assertSame(1, substr_count($out, '<td class="rex-table-seo-audit"></td>'));
        self::assertSame($html, str_replace([self::TH, '<td class="rex-table-seo-audit" data-title="SEO"><b>fünf</b></td>',
            '<td class="rex-table-seo-audit" data-title="SEO">sieben</td>', '<td class="rex-table-seo-audit"></td>'], '', $out));
    }

    public function testAddFormHasNoId(): void
    {
        $html = self::table(self::CAT_HEAD, self::cat('-', '<input name="category-name">', 1), self::cat('5'));
        self::assertSame([5], StructureTable::ids($html)['category']);
        self::assertStringContainsString('<td class="rex-table-seo-audit"></td><td class="rex-table-priority"', self::insert($html, [5 => 'x']));
    }

    public function testMetainfoRowWithNestedTable(): void
    {
        $nested = '<table><tr><td colspan="4">innen</td></tr></table><textarea></td><td></textarea><script>var a = "</tr><td>";</script>';
        $meta = '<tr id="rex-page-sidebar" class="collapse mark"><td colspan="2"></td><td colspan="5"><div>' . $nested . '</div></td></tr>';
        $out = self::insert(self::table(self::CAT_HEAD, self::cat('5', 'N', 1), $meta, self::cat('6')), [5 => 'x', 6 => 'y']);
        self::assertStringContainsString('<td colspan="2"></td><td colspan="6"><div>' . $nested . '</div></td></tr>', $out);
        self::assertStringContainsString('data-title="SEO">y</td>', $out);
    }

    public function testEmptyListKeepsColumns(): void
    {
        $empty = "<tr>\n<td>&nbsp;</td>\n<td></td>\n<td></td>\n<td></td>\n<td colspan=\"3\"></td>\n</tr>";
        $out = self::insert(self::table(self::CAT_HEAD, $empty));
        self::assertStringContainsString(self::TH, $out);
        self::assertSame(1 + substr_count($empty, '<td></td>'), substr_count($out, '<td></td>'));
        self::assertStringContainsString('<td colspan="3">', $out);
    }

    public function testFewerActionCellsThanHead(): void
    {
        // Ohne Recht zum Bearbeiten und Löschen hat die Zeile weniger Zellen, der Kopf nicht.
        self::assertStringContainsString('data-title="SEO">x</td>', self::insert(self::table(self::CAT_HEAD, self::cat('5', 'N', 1)), [5 => 'x']));
    }

    public function testTogetherWithOtherColumn(): void
    {
        $head = str_replace('<th class="rex-table-priority">', '<th class="rex-table-bitv">B</th><th class="rex-table-priority">', self::CAT_HEAD);
        $out = self::insert(self::table($head, self::cat('5', 'N', 3, '<td class="rex-table-bitv">b</td>')), [5 => 'x']);
        self::assertStringContainsString('<td class="rex-table-bitv">b</td><td class="rex-table-seo-audit" data-title="SEO">x</td><td class="rex-table-priority"', $out);
    }

    public function testForeignTablesAndUnknownRowsStayUntouched(): void
    {
        $foreign = '<table><tr><th class="rex-table-id">ID</th><th class="rex-table-priority">P</th></tr><tr><td class="rex-table-id">5</td><td class="rex-table-priority">1</td></tr></table>';
        self::assertSame($foreign, self::insert($foreign, [5 => 'x'], [5 => 'x']));

        foreach (['<tr><td class="rex-table-id">9</td><td>neu</td></tr>', '<tr><td>a</td><td>b</td></tr>', '<tr></tr>'] as $row) {
            $html = self::table(self::CAT_HEAD, self::cat('5'), $row);
            self::assertSame($html, self::insert($html, [5 => 'x']));
            self::assertSame([], StructureTable::ids($html)['category']);
        }
        self::assertSame('', self::insert(''));
        self::assertSame('<table><tr>', self::insert('<table><tr>'));
    }

    public function testContentIsNotTreatedAsPattern(): void
    {
        self::assertStringContainsString('>$1 \\1 ${0}</td>', self::insert(self::table(self::CAT_HEAD, self::cat('5')), [5 => '$1 \\1 ${0}']));
    }
}
