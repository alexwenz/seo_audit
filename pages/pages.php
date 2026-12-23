<?php

/**
 * Seiten: Tabelle aller geprüften Seiten mit Filter, Verteilung nach Ergebnis und Sortierung.
 *
 * @var rex_addon $this
 */

use SeoAudit\Core\Value;
use SeoAudit\Redaxo\BatchBox;
use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Kpis;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\PageFilter;
use SeoAudit\Redaxo\Pager;
use SeoAudit\Redaxo\Tasks;
use SeoAudit\Redaxo\Titles;
use SeoAudit\Redaxo\UnreachableNotice;
use SeoAudit\Redaxo\UnreachableReasons;

$esc = static fn (mixed $value): string => rex_escape(Value::string($value));
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);

$filter = PageFilter::fromRequest();
$sort = rex_get('sort', 'string', 'score');
$sort = in_array($sort, Overview::COLUMNS, true) ? $sort : 'score';
// Ohne Angabe sortiert „Größter Hebel“ absteigend, alle anderen Spalten aufsteigend.
$dir = rex_get('dir', 'string', $sort === 'lever' ? 'desc' : 'asc') === 'desc' ? 'desc' : 'asc';
$light = rex_get('light', 'string', '');
$light = in_array($light, Kpis::COLORS, true) ? $light : '';
// Bei einigen tausend Seiten sprengt die ganze Tabelle Speicher und Browser.
$rowsPerPage = 100;

$sorting = ['sort' => $sort, 'dir' => $dir];
$lightParams = $light !== '' ? ['light' => $light] : [];
$pageUrl = static fn (array $params): string => rex_url::backendPage('seo_audit/pages', $filter->params() + $params, false);

// Nach Ergebnis filtert diese Seite selbst: Die Verteilung braucht alle Seiten.
$allRows = Overview::rows($filter->query($sort, $dir));
$rows = $light === '' ? $allRows : array_values(array_filter($allRows, static fn (array $row): bool => Kpis::color($row['state'], $row['lights']) === $light));

$sortUrl = static function (string $column) use ($lightParams, $sort, $dir, $pageUrl): string {
    // Beim ersten Klick zeigt „Größter Hebel“ die größten Hebel zuerst.
    $first = $column === 'lever' ? 'desc' : 'asc';
    $nextDir = $column === $sort ? ($dir === 'asc' ? 'desc' : 'asc') : $first;

    return $pageUrl($lightParams + ['sort' => $column, 'dir' => $nextDir]);
};
$th = static function (string $column) use ($esc, $t, $sort, $dir, $sortUrl): string {
    $current = $column === $sort;
    $aria = $current ? ' aria-sort="' . ($dir === 'desc' ? 'descending' : 'ascending') . '"' : '';
    $arrow = $current ? ' <span aria-hidden="true">' . ($dir === 'desc' ? '▼' : '▲') . '</span>' : '';

    return '<th scope="col"' . $aria . '><a href="' . $esc($sortUrl($column)) . '">' . $esc($t('seo_audit_col_' . $column)) . $arrow . '</a></th>';
};
// „–“ für fehlende Zahlen; Screenreader hören stattdessen „keine Punktzahl“.
$none = '<span aria-hidden="true">–</span><span class="sr-only">' . $esc($t('seo_audit_score_none')) . '</span>';
$pill = static fn (int $impact): string => $impact <= 0 ? '' : '<span class="seo-audit-pill"><span aria-hidden="true">+' . $impact . '</span>'
    . '<span class="sr-only">' . $esc($t(Display::plural($impact, 'seo_audit_impact_sr'), (string) $impact)) . '</span></span>';

$notice = '';
$summary = '';
$table = '';
if ($allRows === []) {
    $table = '<p class="seo-audit-overview__empty">' . $esc($t($filter->active() && Overview::hasResults() ? 'seo_audit_overview_no_match' : 'seo_audit_overview_empty')) . '</p>';
} else {
    $k = Kpis::compute($allRows);
    if ($k['missing'] > 0) {
        $notice = rex_view::info($esc($t('seo_audit_rescore_notice')));
    }
    // Unter dem Filter „ohne Ergebnis“ stehen die Seiten schon da, dann braucht der Hinweis keinen Link.
    $notice .= UnreachableNotice::html(UnreachableReasons::group($allRows), Overview::anyChecked($allRows), $light !== 'grey' ? $pageUrl(['light' => 'grey']) : null);

    // --- Gesamtbild: gilt für die Filterleiste, nicht für den Filter nach Ergebnis ---
    $line = [];
    if ($k['avg'] !== null) {
        $line[] = strtr($esc($t('seo_audit_pages_avg')), ['{0}' => '<b>' . $k['avg'] . '</b>']);
    }
    // Ohne ein einziges Ergebnis wäre „0“ eine gute Nachricht, die keine ist.
    if ($k['grey'] < $k['total']) {
        $open = Tasks::count($allRows);
        $line[] = '<a href="' . $esc(rex_url::backendPage('seo_audit/tasks', $filter->params(), false)) . '">' . $esc($t(Display::plural($open, 'seo_audit_tasks_total'), (string) $open)) . '</a>';
    }
    $summary = '<section class="seo-audit-summary" aria-labelledby="seo-audit-summary-title"><h2 class="sr-only" id="seo-audit-summary-title">'
        . $esc($t($filter->active() ? 'seo_audit_kpi_heading_filtered' : 'seo_audit_kpi_heading')) . '</h2>'
        . ($line !== [] ? '<p class="seo-audit-summary__line"><span>' . implode('</span> <span>', $line) . '</span></p>' : '')
        . Display::distribution(array_intersect_key($k, array_flip(Kpis::COLORS)))
        . '<nav aria-label="' . $esc($t('seo_audit_kpi_light_label')) . '"><ul class="seo-audit-lights">';
    // Der Balken ist Schmuck, Zeichen, Zahl und Wort stehen in den Links darunter.
    $links = ['' => '<b>' . $k['total'] . '</b> ' . $esc($t('seo_audit_kpi_light_all'))];
    foreach (Kpis::COLORS as $color) {
        // Leere Gruppen nur zeigen, wenn gerade nach ihnen gefiltert wird.
        if ($k[$color] > 0 || $light === $color) {
            $links[$color] = Display::symbol($color) . ' <b>' . $k[$color] . '</b> ' . $esc($t('seo_audit_kpi_light_' . $color));
        }
    }
    foreach ($links as $color => $label) {
        $summary .= '<li><a href="' . $esc($pageUrl(($color !== '' ? ['light' => $color] : []) + $sorting)) . '"' . ($color === $light ? ' aria-current="true"' : '') . '>' . $label . '</a></li>';
    }
    $summary .= '</ul></nav>'
        . ($k['missing'] > 0 ? '<p class="seo-audit-summary__missing">' . $esc($t(Display::plural($k['missing'], 'seo_audit_kpi_missing'), (string) $k['missing'])) . '</p>' : '')
        . '</section>';
}
if ($allRows !== [] && $rows === []) {
    $table = '<p class="seo-audit-overview__empty">' . $esc($t('seo_audit_overview_no_match')) . '</p>';
} elseif ($rows !== []) {
    $total = count($rows);
    $pageNumber = min(max(1, rex_get('p', 'int', 1)), (int) ceil($total / $rowsPerPage));
    $first = ($pageNumber - 1) * $rowsPerPage;
    $rows = array_slice($rows, $first, $rowsPerPage);
    $caption = $total > $rowsPerPage
        ? $t('seo_audit_overview_caption_range', (string) ($first + 1), (string) ($first + count($rows)), (string) $total)
        : $t('seo_audit_overview_caption', (string) $total);
    $showLang = rex_clang::count() > 1;
    // data-title: Spaltenname je Zelle, be_style zeigt ihn in der schmalen Ansicht vor dem Wert.
    $dt = static fn (string $column): string => ' data-title="' . $esc($t('seo_audit_col_' . $column)) . '"';
    $table = '<div class="table-responsive"><table class="table table-hover seo-audit-table seo-audit-table--pages">'
        . '<caption>' . $esc($caption) . '</caption><thead><tr>'
        . $th('score') . $th('page') . ($showLang ? $th('lang') : '') . $th('keyword') . $th('seo') . $th('readability') . $th('geo') . $th('lever') . $th('checked')
        . '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $score = $row['score'];
        $table .= '<tr><td class="seo-audit-table__score"' . $dt('score') . '><span class="seo-audit-minis">' . Display::ring($score, 34)
            . '<span class="seo-audit-minis__value">' . ($score === null
                ? $none
                : '<span aria-hidden="true">' . $score . '</span><span class="sr-only">' . $esc($t('seo_audit_score_sr', (string) $score)) . '</span>')
            . '</span></span></td>';

        // Seite, darunter die Etiketten (offline, leitet weiter, nicht prüfbar, veraltet).
        $labels = [];
        if ($row['source'] !== null) {
            $labels[] = '<span class="seo-audit-label">' . $esc($t('seo_audit_source_url', $row['source'])) . '</span>';
        }
        foreach ($row['status'] as $status) {
            $text = $t('seo_audit_status_' . $status);
            if ($status === 'unchecked') {
                $text = $t('seo_audit_status_unchecked_reason', $text, UnreachableNotice::reason(UnreachableReasons::parse($row['reason'])));
            }
            $labels[] = '<span class="seo-audit-label">' . $esc($text) . '</span>';
        }
        $table .= '<th scope="row" class="seo-audit-table__page"' . $dt('page') . '><a href="' . $esc($row['url']) . '">' . $esc($row['path']) . '</a>'
            . ($labels !== [] ? ' <span class="seo-audit-table__status">' . implode(' ', $labels) . '</span>' : '') . '</th>';
        if ($showLang) {
            $table .= '<td' . $dt('lang') . '>' . $esc($row['lang']) . '</td>';
        }
        $table .= '<td class="seo-audit-table__keyword"' . $dt('keyword') . '>' . $esc($row['keyword']) . '</td>';

        // Bereiche: Symbol nach Ampel, Statuswort für Screenreader, Zahl nur aus der aktuellen Rechnung.
        foreach (['seo', 'readability', 'geo'] as $area) {
            $color = $row['lights'][$area];
            $value = $row['areas'][$area];
            $table .= '<td class="seo-audit-table__area"' . $dt($area) . '><span class="seo-audit-table__num">' . Display::symbol($color)
                . '<span><span class="sr-only">' . $esc($t('seo_audit_area_status_' . $color)) . ', </span>' . ($value === null ? $none : $value) . '</span></span></td>';
        }

        $lever = '';
        if ($row['top'] !== null) {
            $key = $row['top']['messageKey'];
            // Ohne Sprachschlüssel (eigene Prüfungen) bleibt als Rückfall die checkId.
            $fallback = $key !== '' && rex_i18n::hasMsg($key) ? rex_i18n::rawMsg($key) : $row['top']['checkId'];
            $lever = '<span class="seo-audit-table__lever"><span class="seo-audit-table__lever-title">'
                . $esc(Titles::entry($key, $row['top']['count'], $fallback)) . '</span> ' . $pill($row['top']['impact']) . '</span>';
        }
        $table .= '<td class="seo-audit-table__lever-cell"' . $dt('lever') . '>' . $lever . '</td>';

        $table .= '<td class="seo-audit-table__checked"' . $dt('checked') . '>' . ($row['checkedAt'] === ''
            ? $esc($t('seo_audit_never'))
            : BatchBox::time($row['checkedAt'])) . '</td></tr>';
    }
    $table .= '</tbody></table></div>'
        . Pager::html($total, $rowsPerPage, $pageNumber, static fn (array $params): string => $pageUrl($lightParams + $sorting + $params))
        . '<p class="seo-audit-overview__legend">' . $esc($t('seo_audit_status_legend')) . '</p>';
}

$fragment = new rex_fragment();
$fragment->setVar('body', '<div class="seo-audit-overview"><h2 class="sr-only">' . $esc($t('seo_audit_pages')) . '</h2>'
    . $filter->form('seo_audit/pages', $sorting + $lightParams, $light !== '') . $notice . $summary . $table . '</div>', false);
echo $fragment->parse('core/page/section.php');
