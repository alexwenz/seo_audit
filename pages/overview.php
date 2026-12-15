<?php

/**
 * Übersicht aller geprüften Seiten und Knopf „Alle Seiten prüfen“.
 *
 * @var rex_addon $this
 */

use SeoAudit\Core\Finding;
use SeoAudit\Core\Severity;
use SeoAudit\Redaxo\Api\BatchApi;
use SeoAudit\Redaxo\Api\SiteApi;
use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Kpis;
use SeoAudit\Redaxo\Messages;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\PageRepository;
use SeoAudit\Redaxo\Sidebar;
use SeoAudit\Redaxo\SiteChecks;
use SeoAudit\Redaxo\Tasks;
use SeoAudit\Redaxo\Titles;

$esc = static fn (mixed $value): string => rex_escape((string) $value);
$pageUrl = static fn (array $params): string => rex_url::backendPage('seo_audit/overview', $params, false);
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);

$view = rex_get('view', 'string', '') === 'tasks' ? 'tasks' : 'pages';
$sort = rex_get('sort', 'string', 'score');
$sort = in_array($sort, Overview::COLUMNS, true) ? $sort : 'score';
// Ohne Angabe sortiert „Größter Hebel“ absteigend, alle anderen Spalten aufsteigend.
$dir = rex_get('dir', 'string', $sort === 'lever' ? 'desc' : 'asc') === 'desc' ? 'desc' : 'asc';
$clangs = rex_clang::getAll();
$query = [
    'category' => rex_get('category', 'int', 0),
    'clang' => rex_get('clang', 'int', 0),
    'red' => rex_get('red', 'bool', false),
    'hideOffline' => rex_get('hide_offline', 'bool', false),
    'type' => in_array(rex_get('type', 'string', ''), ['article', 'url'], true) ? rex_get('type', 'string', '') : '',
    'sort' => $sort,
    'dir' => $dir,
];
if ($view === 'tasks') {
    // „Nur rote“ gilt für Seiten, nicht für Aufgaben.
    $query['red'] = false;
}
$hasUrlPages = Overview::hasUrlPages();
if (!$hasUrlPages) {
    // Ohne url-Seiten gibt es den Filter nicht; ein alter Link mit type soll nichts ausblenden.
    $query['type'] = '';
}
$filtered = $query['category'] > 0 || $query['clang'] > 0 || $query['red'] || $query['hideOffline'] || $query['type'] !== '';

$repository = new PageRepository();
$queued = $repository->countQueued();
// In der Aufgabensicht braucht es die Seitentabelle nicht.
$rows = $view === 'tasks' ? [] : Overview::rows($query);
$hasAny = $view === 'tasks' ? Overview::hasResults() : ($rows !== [] || ($filtered && Overview::hasResults()));

// --- Komplettlauf ---------------------------------------------------------
$focusStart = rex_get('start', 'bool', false);
$batchAttributes = [
    'class' => 'seo-audit-batch' . ($hasAny ? '' : ' seo-audit-batch--first'),
    'data-seo-audit-batch' => '1',
    // Mit page-Parameter: Ohne ihn leitet der Core bei abgelehnter Anfrage auf die Startseite um, statt 403 zu antworten.
    'data-url' => rex_url::backendPage('seo_audit/overview', [], false),
    'data-batch' => (string) json_encode(BatchApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
    // Der Komplettlauf stößt auch die Prüfung der ganzen Website an.
    'data-site' => (string) json_encode(SiteApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
    'data-queued' => (string) $queued,
    // ?start=1 (Link von der Keywords-Seite) setzt nur den Fokus auf den Knopf; gestartet wird per Klick.
    'data-focus-start' => $focusStart ? '1' : '0',
    'data-text-progress' => $t('seo_audit_batch_progress'),
    'data-text-start' => $t('seo_audit_batch_started'),
    'data-text-done' => $t('seo_audit_batch_done'),
    'data-text-cancelled' => $t('seo_audit_batch_cancelled'),
    'data-text-cancelled-one' => $t('seo_audit_batch_cancelled_one'),
    'data-text-cancelling' => $t('seo_audit_batch_cancelling'),
    'data-text-stalled' => $t('seo_audit_batch_stalled'),
    'data-text-stalled-one' => $t('seo_audit_batch_stalled_one'),
    'data-text-failed' => $t('seo_audit_js_failed'),
    'data-text-failed-network' => $t('seo_audit_js_failed_network'),
    'data-text-resume' => $t('seo_audit_batch_resume'),
];
$batch = '<div';
foreach ($batchAttributes as $name => $value) {
    $batch .= ' ' . $name . '="' . $esc($value) . '"';
}
$batch .= '>';
if ($focusStart) {
    $batch .= rex_view::warning($esc($t('seo_audit_batch_start_hint')) . ' <a href="' . $esc(rex_url::backendPage('seo_audit/keywords', [], false)) . '">' . $esc($t('seo_audit_batch_start_back')) . '</a>');
}
$batch .= '<p class="seo-audit-batch__intro">' . $esc($t($hasAny ? 'seo_audit_batch_intro' : 'seo_audit_batch_intro_first')) . '</p>';
$batch .= '<p class="seo-audit-batch__actions">'
    . '<button type="button" class="btn ' . ($hasAny ? 'btn-default' : 'btn-primary') . '" data-seo-audit-batch-action="start">' . $esc($t('seo_audit_batch_start')) . '</button> '
    . '<button type="button" class="btn btn-default" data-seo-audit-batch-action="resume"' . ($queued > 0 ? '' : ' hidden') . '>' . $esc($t('seo_audit_batch_resume', (string) $queued)) . '</button> '
    . '<button type="button" class="btn btn-default" data-seo-audit-batch-action="cancel" hidden>' . $esc($t('seo_audit_batch_cancel')) . '</button>'
    . '</p>';
$batch .= '<p class="seo-audit-batch__progress" hidden>'
    . '<progress class="seo-audit-batch__bar" id="seo-audit-batch-bar" max="1" value="0" aria-label="' . $esc($t('seo_audit_batch_progress_label')) . '" aria-describedby="seo-audit-batch-label"></progress> '
    . '<span class="seo-audit-batch__label" id="seo-audit-batch-label"></span></p>';
$batch .= '<p class="seo-audit-batch__status" role="status" aria-live="polite"></p>';
$batch .= '<p class="seo-audit-batch__reload" hidden><a href="' . $esc($pageUrl(array_filter([
    'view' => $view === 'tasks' ? 'tasks' : null,
    'category' => $query['category'] ?: null,
    'clang' => $query['clang'] ?: null,
    'red' => $query['red'] ? 1 : null,
    'hide_offline' => $query['hideOffline'] ? 1 : null,
    'type' => $query['type'] ?: null,
    'sort' => $sort,
    'dir' => $dir,
]))) . '">' . $esc($t('seo_audit_batch_reload')) . '</a></p>';
$batch .= '</div>';

// --- Ganze Website --------------------------------------------------------
$site = '<section class="seo-audit-site" aria-labelledby="seo-audit-site-title"><h2 class="seo-audit-site__title" id="seo-audit-site-title">' . $esc($t('seo_audit_site_title')) . '</h2>';
try {
    $siteResult = SiteChecks::stored();
    if ($siteResult === null) {
        $site .= '<p>' . $esc($t('seo_audit_site_never')) . '</p>';
    } else {
        $items = '';
        foreach ($siteResult['findings'] as $data) {
            $finding = Finding::fromArray($data);
            $color = match ($finding->severity) {
                Severity::Ok => 'green',
                Severity::Info, Severity::Na => 'grey',
                default => 'yellow',
            };
            // Symbol und verstecktes Statuswort tragen den Stand, die Farbe kommt dazu.
            // Reine Angaben (grau) bekommen kein Statuswort, der Satz spricht für sich.
            $word = $color === 'grey' ? '' : '<span class="sr-only">' . $esc($t('seo_audit_area_status_' . $color)) . ': </span>';
            $items .= '<li class="seo-audit-site__item">' . Display::symbol($color) . '<span>' . $word . Messages::render($finding) . '</span></li>';
        }
        $checkedAt = (string) $siteResult['checked_at'];
        $time = '<time datetime="' . $esc(str_replace(' ', 'T', $checkedAt)) . '">' . $esc(Sidebar::ago($checkedAt)) . '</time>';
        $site .= '<ul class="seo-audit-site__list">' . $items . '</ul><p class="seo-audit-site__checked">'
            . strtr($esc($t('seo_audit_site_checked')), ['{0}' => $time]) . '</p>';
    }
} catch (\Throwable $e) {
    // Unbrauchbarer gespeicherter Stand: den Kasten leer lassen, der nächste Komplettlauf überschreibt ihn.
    rex_logger::logException($e);
}
$site .= '</section>';

// --- Filter ---------------------------------------------------------------
$filter = '<form class="seo-audit-filter form-inline" method="get" action="index.php">'
    . '<input type="hidden" name="page" value="seo_audit/overview">'
    . ($view === 'tasks' ? '<input type="hidden" name="view" value="tasks">' : '')
    . '<input type="hidden" name="sort" value="' . $esc($sort) . '">'
    . '<input type="hidden" name="dir" value="' . $esc($dir) . '">'
    . '<div class="form-group"><label for="seo-audit-filter-category">' . $esc($t('seo_audit_filter_category')) . '</label> '
    . '<select class="form-control" id="seo-audit-filter-category" name="category"><option value="0">' . $esc($t('seo_audit_filter_all_categories')) . '</option>';
foreach (Overview::categories() as $category) {
    $filter .= '<option value="' . $category['id'] . '"' . ($category['id'] === $query['category'] ? ' selected' : '') . '>' . $esc($category['label']) . '</option>';
}
$filter .= '</select></div> ';
if ($hasUrlPages) {
    $filter .= '<div class="form-group"><label for="seo-audit-filter-type">' . $esc($t('seo_audit_filter_type')) . '</label> '
        . '<select class="form-control" id="seo-audit-filter-type" name="type">';
    foreach (['' => 'seo_audit_filter_all_types', 'article' => 'seo_audit_filter_type_article', 'url' => 'seo_audit_filter_type_url'] as $value => $label) {
        $filter .= '<option value="' . $value . '"' . ($value === $query['type'] ? ' selected' : '') . '>' . $esc($t($label)) . '</option>';
    }
    $filter .= '</select></div> ';
}
if (count($clangs) > 1) {
    $filter .= '<div class="form-group"><label for="seo-audit-filter-clang">' . $esc($t('seo_audit_filter_clang')) . '</label> '
        . '<select class="form-control" id="seo-audit-filter-clang" name="clang"><option value="0">' . $esc($t('seo_audit_filter_all_clangs')) . '</option>';
    foreach ($clangs as $clang) {
        $filter .= '<option value="' . $clang->getId() . '"' . ($clang->getId() === $query['clang'] ? ' selected' : '') . '>' . $esc($clang->getName()) . '</option>';
    }
    $filter .= '</select></div> ';
}
$filter .= ($view === 'tasks' ? '' : '<div class="checkbox"><label><input type="checkbox" name="red" value="1"' . ($query['red'] ? ' checked' : '') . '> ' . $esc($t('seo_audit_filter_red')) . '</label></div> ')
    . '<div class="checkbox"><label><input type="checkbox" name="hide_offline" value="1"' . ($query['hideOffline'] ? ' checked' : '') . '> ' . $esc($t('seo_audit_filter_hide_offline')) . '</label></div> '
    . '<button type="submit" class="btn btn-default">' . $esc($t('seo_audit_filter_apply')) . '</button>';
if ($filtered) {
    $filter .= ' <a class="btn btn-link" href="' . $esc($pageUrl(array_filter(['view' => $view === 'tasks' ? 'tasks' : null, 'sort' => $sort, 'dir' => $dir]))) . '">' . $esc($t('seo_audit_filter_reset')) . '</a>';
}
$filter .= '</form>';

// --- Tabelle --------------------------------------------------------------
$sortUrl = static function (string $column) use ($query, $sort, $dir, $pageUrl): string {
    // Beim ersten Klick zeigt „Größter Hebel“ die größten Hebel zuerst.
    $first = $column === 'lever' ? 'desc' : 'asc';
    $nextDir = $column === $sort ? ($dir === 'asc' ? 'desc' : 'asc') : $first;

    return $pageUrl(array_filter([
        'category' => $query['category'] ?: null,
        'clang' => $query['clang'] ?: null,
        'red' => $query['red'] ? 1 : null,
        'hide_offline' => $query['hideOffline'] ? 1 : null,
        'type' => $query['type'] ?: null,
        'sort' => $column,
        'dir' => $nextDir,
    ]));
};
$th = static function (string $column, string $class = '') use ($esc, $t, $sort, $dir, $sortUrl): string {
    $current = $column === $sort;
    $aria = $current ? ' aria-sort="' . ($dir === 'desc' ? 'descending' : 'ascending') . '"' : '';
    $arrow = $current ? ($dir === 'desc' ? ' <span aria-hidden="true">▼</span>' : ' <span aria-hidden="true">▲</span>') : '';

    return '<th scope="col"' . ($class !== '' ? ' class="' . $class . '"' : '') . $aria . '>'
        . '<a href="' . $esc($sortUrl($column)) . '">' . $esc($t('seo_audit_col_' . $column)) . $arrow . '</a></th>';
};
// „–“ für fehlende Zahlen; Screenreader hören stattdessen „keine Punktzahl“.
$none = '<span aria-hidden="true">–</span><span class="sr-only">' . $esc($t('seo_audit_score_none')) . '</span>';
$pill = static function (int $impact) use ($esc, $t): string {
    if ($impact <= 0) {
        return '';
    }
    $sr = $t(Display::plural($impact, 'seo_audit_impact_sr'), (string) $impact);

    return '<span class="seo-audit-pill"><span aria-hidden="true">+' . $impact . '</span><span class="sr-only">' . $esc($sr) . '</span></span>';
};

$notice = '';
$kpis = '';
$table = '';
if ($view === 'tasks') {
    // Die Aufgaben stehen weiter unten.
} elseif ($rows === []) {
    $message = $hasAny ? 'seo_audit_overview_no_match' : 'seo_audit_overview_empty';
    $table = '<p class="seo-audit-overview__empty">' . $esc($t($message)) . '</p>';
} else {
    // Hinweis einmal oben, wenn eine geprüfte Seite noch Zahlen aus der alten Bewertung hat.
    foreach ($rows as $row) {
        if ($row['state'] === 'ok' && $row['legacy']) {
            $notice = rex_view::info($esc($t('seo_audit_rescore_notice')));
            break;
        }
    }

    // --- Kennzahlen (beziehen sich auf den Filter) ---
    $k = Kpis::compute($rows);
    $cards = [
        'avg' => '<b>' . ($k['avg'] === null ? $none : $k['avg']) . '</b>',
        'red' => strtr($esc($t('seo_audit_kpi_red_value')), ['{0}' => '<b>' . $k['red'] . '</b>', '{1}' => (string) $k['total']]),
        'open' => '<b>' . $k['open'] . '</b>',
        'gain' => $k['gain'] === null ? '<b>' . $none . '</b>' : '<b class="seo-audit-kpi__gain">+' . $k['gain'] . '</b>',
    ];
    $kpis = '<section class="seo-audit-kpis" aria-labelledby="seo-audit-kpis-title"><h2 class="seo-audit-kpis__title" id="seo-audit-kpis-title">'
        . $esc($t($filtered ? 'seo_audit_kpi_heading_filtered' : 'seo_audit_kpi_heading')) . '</h2><dl class="seo-audit-kpis__list">';
    foreach ($cards as $name => $value) {
        // dt steht im Quelltext zuerst, die Zahl optisch darüber (CSS).
        $kpis .= '<div class="seo-audit-kpi"><dt>' . $esc($t('seo_audit_kpi_' . $name)) . '</dt><dd>' . $value . '</dd></div>';
    }
    $kpis .= '</dl>';
    if ($k['missing'] > 0) {
        $missing = $t(Display::plural($k['missing'], 'seo_audit_kpi_missing'), (string) $k['missing']);
        $kpis .= '<p class="seo-audit-kpis__missing">' . $esc($missing) . '</p>';
    }
    $kpis .= '</section>';

    // --- Tabelle ---
    $showLang = count($clangs) > 1;
    // data-title: Spaltenname je Zelle, be_style zeigt ihn in der schmalen Ansicht vor dem Wert.
    $dt = static fn (string $column): string => ' data-title="' . $esc($t('seo_audit_col_' . $column)) . '"';
    $table = '<div class="table-responsive"><table class="table table-hover seo-audit-table seo-audit-table--pages">'
        . '<caption>' . $esc($t('seo_audit_overview_caption', (string) count($rows))) . '</caption><thead><tr>'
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
            $labels[] = '<span class="seo-audit-label">' . $esc($t('seo_audit_status_' . $status)) . '</span>';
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
            : '<time datetime="' . $esc(str_replace(' ', 'T', $row['checkedAt'])) . '">' . $esc(Sidebar::ago($row['checkedAt'])) . '</time>') . '</td></tr>';
    }
    $table .= '</tbody></table></div>'
        . '<p class="seo-audit-overview__legend">' . $esc($t('seo_audit_status_legend')) . '</p>';
}

// --- Reiter ---------------------------------------------------------------
$filterParams = array_filter([
    'category' => $query['category'] ?: null,
    'clang' => $query['clang'] ?: null,
    'red' => $query['red'] ? 1 : null,
    'hide_offline' => $query['hideOffline'] ? 1 : null,
    'type' => $query['type'] ?: null,
]);
$tabs = '<nav class="seo-audit-tabs" aria-label="' . $esc($t('seo_audit_tabs_label')) . '"><ul>';
foreach (['pages' => $pageUrl($filterParams + ['sort' => $sort, 'dir' => $dir]), 'tasks' => $pageUrl($filterParams + ['view' => 'tasks'])] as $name => $href) {
    $tabs .= '<li><a href="' . $esc($href) . '"' . ($view === $name ? ' aria-current="page" class="is-current"' : '') . '>' . $esc($t('seo_audit_tab_' . $name)) . '</a></li>';
}
$tabs .= '</ul></nav>';

// --- Aufgaben -------------------------------------------------------------
if ($view === 'tasks') {
    $legacy = false;
    $groups = Tasks::forUser($query, $legacy);
    if ($legacy) {
        $notice = rex_view::info($esc($t('seo_audit_rescore_notice')));
    }
    $table = '<div class="seo-audit-tasks"><p>' . $esc($t('seo_audit_tasks_intro')) . '</p>';
    if ($groups === []) {
        $table .= '<p class="seo-audit-overview__empty">' . $esc($t('seo_audit_tasks_empty')) . '</p>';
    }
    $fixLink = static fn (array $entry): string => $entry['fixUrl'] !== null
        ? ' <a class="seo-audit-task__fix" href="' . $esc($entry['fixUrl']) . '">' . $esc($t('seo_audit_fix')) . '<span class="sr-only">: ' . $esc($entry['label']) . '</span></a>'
        : '';
    $severityWord = static fn (string $severity): string => '<strong class="seo-audit-task__severity">'
        . $esc($t('seo_audit_task_severity_' . (in_array($severity, ['blocker', 'error'], true) ? 'error' : 'warning'))) . ':</strong> ';
    foreach ($groups as $index => $group) {
        $color = in_array($group['severity'], ['blocker', 'error'], true) ? 'red' : 'yellow';
        // Summe der Hebel; nur Seiten mit aktueller Rechnung zählen.
        $impact = '';
        if ($group['impact'] > 0) {
            $points = $t(Display::plural($group['impact'], 'seo_audit_points'), (string) $group['impact']);
            $text = $t(Display::plural($group['pageCount'], 'seo_audit_tasks_impact'), $points, (string) $group['pageCount']);
            $impact = ' <span class="seo-audit-pill">' . $esc($text) . '</span>';
        }
        $key = 'seo_audit_task_' . str_replace('.', '_', $group['checkId']);
        // Ohne Kurztext steht der Text des ersten Hinweises (schon als sicheres HTML) in der Überschrift.
        $title = rex_i18n::hasMsg($key) ? $esc($t($key)) : $group['message'];
        $table .= '<details class="seo-audit-task"' . ($index === 0 ? ' open' : '') . '><summary>'
            . Display::symbol($color) . '<span class="sr-only">' . $esc($t('seo_audit_area_status_' . $color)) . ': </span> '
            . '<span class="seo-audit-task__title">' . strtr($esc($t('seo_audit_tasks_summary')), ['{0}' => $title, '{1}' => $esc((string) $group['count'])]) . '</span>'
            . $impact . '</summary><ul class="seo-audit-task__list">';
        foreach ($group['pages'] as $entry) {
            if ($entry['pages'] !== []) {
                // Datei aus dem Medienpool: einmal beheben, die Seiten stehen darunter.
                $table .= '<li><span class="seo-audit-task__file"><code>' . $esc($entry['label']) . '</code></span>' . $fixLink($entry)
                    . '<div class="seo-audit-task__message">' . $severityWord($entry['severity']) . $entry['message'] . '</div>'
                    . '<ul class="seo-audit-task__pages" aria-label="' . $esc($t('seo_audit_tasks_on_pages')) . '">';
                foreach ($entry['pages'] as $page) {
                    $table .= '<li><a href="' . $esc($page['url']) . '">' . $esc($page['label']) . '</a></li>';
                }
                $table .= '</ul></li>';
                continue;
            }
            $table .= '<li><a href="' . $esc($entry['url']) . '">' . $esc($entry['label']) . '</a>'
                . ($entry['locator'] !== null && $entry['locator'] !== '' ? ' <span class="seo-audit-task__locator">(<code>' . $esc($entry['locator']) . '</code>)</span>' : '')
                . $fixLink($entry)
                . '<div class="seo-audit-task__message">' . $severityWord($entry['severity']) . $entry['message'] . '</div></li>';
        }
        $table .= '</ul></details>';
    }
    $table .= '</div>';
}

$fragment = new rex_fragment();
$fragment->setVar('title', $t('seo_audit_overview'), false);
$fragment->setVar('body', '<div class="seo-audit-overview">' . $batch . $site . $tabs . $filter . $notice . $kpis . $table . '</div>', false);
echo $fragment->parse('core/page/section.php');
