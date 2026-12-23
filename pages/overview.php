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
use SeoAudit\Redaxo\Setup\Answers;
use SeoAudit\Redaxo\Setup\Checklist;
use SeoAudit\Redaxo\Setup\View;
use SeoAudit\Redaxo\Sidebar;
use SeoAudit\Redaxo\SiteChecks;
use SeoAudit\Redaxo\Tasks;
use SeoAudit\Redaxo\Titles;
use SeoAudit\Redaxo\UnreachableReasons;

$esc = static fn (mixed $value): string => rex_escape((string) $value);
$pageUrl = static fn (array $params): string => rex_url::backendPage('seo_audit/overview', $params, false);
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);

$view = rex_get('view', 'string', '') === 'tasks' ? 'tasks' : 'pages';
$sort = rex_get('sort', 'string', 'score');
$sort = in_array($sort, Overview::COLUMNS, true) ? $sort : 'score';
// Ohne Angabe sortiert „Größter Hebel“ absteigend, alle anderen Spalten aufsteigend.
$dir = rex_get('dir', 'string', $sort === 'lever' ? 'desc' : 'asc') === 'desc' ? 'desc' : 'asc';
$clangs = rex_clang::getAll();
// Ergebnis der Seite; red=1 ist die ältere Schreibweise, die Strukturverwaltung verlinkt damit.
$light = rex_get('light', 'string', rex_get('red', 'bool', false) ? 'red' : '');
if ($view === 'tasks' || !in_array($light, Kpis::COLORS, true)) {
    // Das Ergebnis gilt für Seiten, nicht für Aufgaben.
    $light = '';
}
$query = [
    'category' => max(0, rex_get('category', 'int', 0)),
    // Nicht „clang“ nennen: Den Parameter liest der Core beim Start selbst und bricht bei 0 (alle Sprachen) ab.
    'clang' => max(0, rex_get('language', 'int', 0)),
    // Nach Ergebnis filtert diese Seite selbst: Die Verteilung braucht alle Seiten.
    'red' => false,
    'hideOffline' => rex_get('hide_offline', 'bool', false),
    'type' => in_array(rex_get('type', 'string', ''), ['article', 'url'], true) ? rex_get('type', 'string', '') : '',
    'sort' => $sort,
    'dir' => $dir,
];
// Tabelle und Aufgaben blättern: Bei einigen tausend Seiten sprengt die ganze Liste Speicher und Browser.
$rowsPerPage = 100;
$tasksPerGroup = 50;
$pageNumber = max(1, rex_get('p', 'int', 1));
// Aufgabensicht: nur die Gruppe dieser Prüfung, dafür vollständig zum Blättern.
$check = $view === 'tasks' ? rex_get('check', 'string', '') : '';
$hasUrlPages = Overview::hasUrlPages();
if (!$hasUrlPages) {
    // Ohne url-Seiten gibt es den Filter nicht; ein alter Link mit type soll nichts ausblenden.
    $query['type'] = '';
}
// Filter der Leiste; sie gelten für Kennzahlen und Tabelle.
$filterParams = array_filter([
    'category' => $query['category'],
    'language' => $query['clang'],
    'hide_offline' => $query['hideOffline'] ? 1 : 0,
    'type' => $query['type'],
]);
$filtered = $filterParams !== [];
$lightParams = $light !== '' ? ['light' => $light] : [];

$repository = new PageRepository();
$queued = $repository->countQueued();
// In der Aufgabensicht braucht es die Seitentabelle nicht.
$allRows = $view === 'tasks' ? [] : Overview::rows($query);
$rows = $light === '' ? $allRows : array_values(array_filter($allRows, static fn (array $row): bool => Kpis::color($row['state'], $row['lights']) === $light));
$hasAny = $view === 'tasks' ? Overview::hasResults() : ($allRows !== [] || ($filtered && Overview::hasResults()));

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
$batch .= '<p class="seo-audit-batch__reload" hidden><a href="' . $esc($pageUrl(($view === 'tasks' ? ['view' => 'tasks'] : []) + $filterParams + $lightParams + ['sort' => $sort, 'dir' => $dir])) . '">' . $esc($t('seo_audit_batch_reload')) . '</a></p>';
$batch .= '</div>';

// --- Einrichtung ----------------------------------------------------------
$setup = '';
$isAdmin = rex::requireUser()->isAdmin();
if (Answers::pending()) {
    if ($isAdmin) {
        // Vor der Einrichtung nur die Checkliste. Der Komplettlauf erscheint, wenn sie ihn startet.
        $fragment = new rex_fragment();
        $fragment->setVar('title', $t('seo_audit_overview'), false);
        $fragment->setVar('body', '<div class="seo-audit-overview">' . View::form(Checklist::rows(), true) . '<div class="seo-audit-setup-batch" hidden>' . $batch . '</div></div>', false);
        echo $fragment->parse('core/page/section.php');

        return;
    }
    $setup = '<div class="seo-audit-notice">' . Display::symbol('grey') . '<div><p>' . $esc($t('seo_audit_setup_not_admin')) . '</p></div></div>';
} elseif ($isAdmin) {
    $setup = View::warnings(Checklist::warnings());
}

// --- Ganze Website --------------------------------------------------------
$site = '<section class="seo-audit-site" aria-labelledby="seo-audit-site-title"><h2 class="seo-audit-site__title" id="seo-audit-site-title">' . $esc($t('seo_audit_site_title')) . '</h2>';
try {
    $siteResult = SiteChecks::stored();
    if ($siteResult === null) {
        $site .= '<p>' . $esc($t('seo_audit_site_never')) . '</p>';
    } else {
        $lists = '';
        foreach ($siteResult['sites'] as $siteRow) {
            $items = '';
            foreach ($siteRow['findings'] as $data) {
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
            // Bei mehreren Domains steht der Name über jeder Liste.
            $lists .= (count($siteResult['sites']) > 1 ? '<h3 class="seo-audit-site__domain">' . $esc($siteRow['domain']) . '</h3>' : '')
                . '<ul class="seo-audit-site__list">' . $items . '</ul>';
        }
        $checkedAt = (string) $siteResult['checked_at'];
        $time = '<time datetime="' . $esc(str_replace(' ', 'T', $checkedAt)) . '">' . $esc(Sidebar::ago($checkedAt)) . '</time>';
        $site .= $lists . '<p class="seo-audit-site__checked">'
            . strtr($esc($t('seo_audit_site_checked')), ['{0}' => $time]) . '</p>';
    }
} catch (\Throwable $e) {
    // Unbrauchbarer gespeicherter Stand: den Kasten leer lassen, der nächste Komplettlauf überschreibt ihn.
    rex_logger::logException($e);
}
$site .= '</section>';

// --- Filter ---------------------------------------------------------------
$select = static function (string $name, string $label, array $options, string $current, string $class = '') use ($esc, $t): string {
    $id = 'seo-audit-filter-' . $name;
    $html = '<div class="seo-audit-filter__field' . $class . '"><label for="' . $id . '">' . $esc($t($label)) . '</label>'
        . '<select class="form-control" id="' . $id . '" name="' . $name . '">';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . $esc($value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . $esc($text) . '</option>';
    }

    return $html . '</select></div>';
};
$filter = '<form class="seo-audit-filter" method="get" action="index.php">'
    . '<input type="hidden" name="page" value="seo_audit/overview">'
    . ($view === 'tasks' ? '<input type="hidden" name="view" value="tasks">' : '')
    . ($light !== '' ? '<input type="hidden" name="light" value="' . $esc($light) . '">' : '')
    . '<input type="hidden" name="sort" value="' . $esc($sort) . '">'
    . '<input type="hidden" name="dir" value="' . $esc($dir) . '">';
$filter .= $select(
    'category',
    'seo_audit_filter_category',
    [0 => $t('seo_audit_filter_all_categories')] + array_column(Overview::categories(), 'label', 'id'),
    (string) $query['category'],
    ' seo-audit-filter__field--wide',
);
if ($hasUrlPages) {
    $filter .= $select('type', 'seo_audit_filter_type', [
        '' => $t('seo_audit_filter_all_types'),
        'article' => $t('seo_audit_filter_type_article'),
        'url' => $t('seo_audit_filter_type_url'),
    ], $query['type']);
}
if (count($clangs) > 1) {
    $filter .= $select(
        'language',
        'seo_audit_filter_clang',
        [0 => $t('seo_audit_filter_all_clangs')] + array_map(static fn (rex_clang $clang): string => $clang->getName(), $clangs),
        (string) $query['clang'],
    );
}
$filter .= '<label class="seo-audit-switch"><input type="checkbox" name="hide_offline" value="1"' . ($query['hideOffline'] ? ' checked' : '') . '> '
    . '<span>' . $esc($t('seo_audit_filter_hide_offline')) . '</span></label>'
    . '<div class="seo-audit-filter__actions"><button type="submit" class="btn btn-primary">' . $esc($t('seo_audit_filter_apply')) . '</button>';
if ($filtered || $light !== '') {
    $filter .= ' <a href="' . $esc($pageUrl(($view === 'tasks' ? ['view' => 'tasks'] : []) + ['sort' => $sort, 'dir' => $dir])) . '">' . $esc($t('seo_audit_filter_reset')) . '</a>';
}
$filter .= '</div></form>';

// --- Tabelle --------------------------------------------------------------
$sortUrl = static function (string $column) use ($filterParams, $lightParams, $sort, $dir, $pageUrl): string {
    // Beim ersten Klick zeigt „Größter Hebel“ die größten Hebel zuerst.
    $first = $column === 'lever' ? 'desc' : 'asc';
    $nextDir = $column === $sort ? ($dir === 'asc' ? 'desc' : 'asc') : $first;

    return $pageUrl($filterParams + $lightParams + ['sort' => $column, 'dir' => $nextDir]);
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

// Seitenzahlen: erste, letzte und die Nachbarn der aktuellen; $params ohne p.
$pager = static function (int $total, int $perPage, int $current, array $params) use ($esc, $t, $pageUrl): string {
    $last = (int) ceil($total / $perPage);
    if ($last <= 1) {
        return '';
    }
    $link = static fn (int $n, string $label, string $attributes = ''): string => '<li' . ($n === $current ? ' class="active"' : '') . '><a href="' . $esc($pageUrl($params + ($n > 1 ? ['p' => $n] : []))) . '"' . $attributes . '>' . $label . '</a></li>';
    $html = '<nav class="seo-audit-pager" aria-label="' . $esc($t('seo_audit_pager_label')) . '"><ul class="pagination">';
    if ($current > 1) {
        $html .= $link($current - 1, $esc($t('seo_audit_pager_prev')), ' rel="prev"');
    }
    $before = 0;
    foreach (range(1, $last) as $n) {
        if ($n !== 1 && $n !== $last && abs($n - $current) > 2) {
            continue;
        }
        if ($n > $before + 1) {
            $html .= '<li class="disabled" aria-hidden="true"><span>…</span></li>';
        }
        $html .= $link($n, '<span class="sr-only">' . $esc($t('seo_audit_pager_page')) . ' </span>' . $n, $n === $current ? ' aria-current="page"' : '');
        $before = $n;
    }
    if ($current < $last) {
        $html .= $link($current + 1, $esc($t('seo_audit_pager_next')), ' rel="next"');
    }

    return $html . '</ul></nav>';
};

// Kurzer Grund, warum eine Seite nicht prüfbar ist, als Klartext.
$reasonText = static fn (array $reason): string => $t('seo_audit_reason_' . $reason['reason'], $reason['detail']);
// Hinweis mit Anzahl und Gründen; leer, wenn sich alle Seiten abrufen ließen.
$unreachableNotice = static function (array $groups, bool $hasResult) use ($esc, $t, $reasonText, $pageUrl, $filterParams, $light): string {
    if ($groups === []) {
        return '';
    }
    $count = array_sum(array_column($groups, 'count'));
    $html = '<p><strong>' . $esc($t(Display::plural($count, 'seo_audit_unreachable_notice'), (string) $count)) . '</strong></p><ul>';
    foreach ($groups as $group) {
        $html .= '<li>' . $esc($t(Display::plural($group['count'], 'seo_audit_unreachable_notice_item'), $reasonText($group), (string) $group['count'])) . '</li>';
    }
    $html .= '</ul>';
    if (in_array('connect', array_column($groups, 'reason'), true)) {
        $html .= '<p>' . $esc($t('seo_audit_unreachable_notice_connect')) . '</p>';
    }
    if ($light !== 'grey') {
        $html .= '<p><a href="' . $esc($pageUrl($filterParams + ['light' => 'grey'])) . '">' . $esc($t('seo_audit_unreachable_notice_link')) . '</a></p>';
    }

    // Ohne ein einziges Ergebnis stimmt etwas Grundsätzliches nicht, einzelne Seiten sind nur eine Angabe.
    $warning = !$hasResult;

    return '<div class="seo-audit-notice' . ($warning ? ' seo-audit-notice--warning' : '') . '">' . Display::symbol($warning ? 'yellow' : 'grey') . '<div>' . $html . '</div></div>';
};

$notice = '';
$kpis = '';
$table = '';
if ($view === 'tasks') {
    // Die Aufgaben stehen weiter unten.
} elseif ($allRows === []) {
    $message = $hasAny ? 'seo_audit_overview_no_match' : 'seo_audit_overview_empty';
    $table = '<p class="seo-audit-overview__empty">' . $esc($t($message)) . '</p>';
} else {
    // Hinweis einmal oben, wenn eine geprüfte Seite noch Zahlen aus der alten Bewertung hat.
    foreach ($allRows as $row) {
        if ($row['state'] === 'ok' && $row['legacy']) {
            $notice = rex_view::info($esc($t('seo_audit_rescore_notice')));
            break;
        }
    }
    $notice .= $unreachableNotice(UnreachableReasons::group($allRows), in_array('ok', array_column($allRows, 'state'), true));

    // --- Gesamtbild: gilt für die Filterleiste, nicht für den Filter nach Ergebnis ---
    $k = Kpis::compute($allRows);
    $gain = $k['avg'] === null ? 0 : min((int) $k['gain'], 100 - $k['avg']);

    $kpis = '<section class="seo-audit-summary" aria-labelledby="seo-audit-summary-title">'
        . '<h2 class="' . ($filtered ? 'seo-audit-summary__title' : 'sr-only') . '" id="seo-audit-summary-title">'
        . $esc($t($filtered ? 'seo_audit_kpi_heading_filtered' : 'seo_audit_kpi_heading')) . '</h2><div class="seo-audit-summary__grid">';

    // Im Quelltext steht die Überschrift vor der Zahl, optisch der Ring links (CSS).
    $kpis .= '<div class="seo-audit-summary__score"><div><h3>' . $esc($t('seo_audit_kpi_avg')) . '</h3>';
    if ($gain > 0) {
        $kpis .= '<p class="seo-audit-summary__gain">' . strtr($esc($t(Display::plural($gain, 'seo_audit_kpi_left'))), ['{0}' => '<b>+' . $gain . '</b>']) . '</p>'
            . '<p class="seo-audit-summary__hint">' . $esc($t('seo_audit_kpi_reachable', (string) ($k['avg'] + $gain))) . '</p>';
    }
    $kpis .= '</div><p class="seo-audit-summary__ring">' . Display::ring($k['avg'], 132, $gain) . '<span><b>' . ($k['avg'] ?? $none) . '</b>'
        . ($k['avg'] === null ? '' : ' <small>' . $esc($t('seo_audit_kpi_of_100')) . '</small>') . '</span></p></div>';

    // Verteilung: Der Balken ist Schmuck, Zeichen, Zahl und Wort stehen in den Links darunter.
    $bar = '';
    $links = ['' => '<b>' . $k['total'] . '</b> ' . $esc($t('seo_audit_kpi_light_all'))];
    $x = 0.0;
    foreach (Kpis::COLORS as $color) {
        if ($k[$color] > 0) {
            $width = $k[$color] / $k['total'] * 100;
            $bar .= '<rect class="seo-audit-dist__' . $color . '" x="' . round($x, 3) . '%" width="' . round($width, 3) . '%" height="100%"/>';
            $x += $width;
        }
        // Leere Gruppen nur zeigen, wenn gerade nach ihnen gefiltert wird.
        if ($k[$color] > 0 || $light === $color) {
            $links[$color] = Display::symbol($color) . ' <b>' . $k[$color] . '</b> ' . $esc($t('seo_audit_kpi_light_' . $color));
        }
    }
    $kpis .= '<div class="seo-audit-summary__pages"><h3>' . $esc($t(Display::plural($k['total'], 'seo_audit_kpi_pages'), (string) $k['total'])) . '</h3>'
        . '<svg class="seo-audit-dist" aria-hidden="true" focusable="false">' . $bar . '</svg>'
        . '<nav aria-label="' . $esc($t('seo_audit_kpi_light_label')) . '"><ul class="seo-audit-lights">';
    foreach ($links as $color => $label) {
        $kpis .= '<li><a href="' . $esc($pageUrl($filterParams + ($color !== '' ? ['light' => $color] : []) + ['sort' => $sort, 'dir' => $dir])) . '"'
            . ($color === $light ? ' aria-current="true"' : '') . '>' . $label . '</a></li>';
    }
    $kpis .= '</ul></nav></div>';

    // Gezählt wie in der Aufgabensicht; $k['open'] zählt dagegen Prüfungen je Seite.
    $open = Tasks::count($allRows);
    // Ohne ein einziges Ergebnis wäre „0“ eine gute Nachricht, die keine ist.
    $openText = $k['grey'] === $k['total'] ? '<span aria-hidden="true">–</span><span class="sr-only">' . $esc($t('seo_audit_kpi_light_grey')) . '</span>' : (string) $open;
    $kpis .= '<div class="seo-audit-summary__open"><h3>' . $esc($t('seo_audit_kpi_open')) . '</h3><p class="seo-audit-summary__number">' . $openText . '</p>'
        . ($open > 0 ? '<a class="btn btn-default" href="' . $esc($pageUrl($filterParams + ['view' => 'tasks'])) . '">' . $esc($t('seo_audit_kpi_show_tasks')) . '</a>' : '')
        . '</div></div>';
    if ($k['missing'] > 0) {
        $missing = $t(Display::plural($k['missing'], 'seo_audit_kpi_missing'), (string) $k['missing']);
        $kpis .= '<p class="seo-audit-summary__missing">' . $esc($missing) . '</p>';
    }
    $kpis .= '</section>';
}
if ($allRows !== [] && $rows === []) {
    $table = '<p class="seo-audit-overview__empty">' . $esc($t('seo_audit_overview_no_match')) . '</p>';
} elseif ($rows !== []) {
    // --- Tabelle ---
    $total = count($rows);
    $pageNumber = min($pageNumber, (int) ceil($total / $rowsPerPage));
    $first = ($pageNumber - 1) * $rowsPerPage;
    $rows = array_slice($rows, $first, $rowsPerPage);
    $caption = $total > $rowsPerPage
        ? $t('seo_audit_overview_caption_range', (string) ($first + 1), (string) ($first + count($rows)), (string) $total)
        : $t('seo_audit_overview_caption', (string) $total);
    $showLang = count($clangs) > 1;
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
                $text = $t('seo_audit_status_unchecked_reason', $text, $reasonText(UnreachableReasons::parse($row['reason'])));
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
            : '<time datetime="' . $esc(str_replace(' ', 'T', $row['checkedAt'])) . '">' . $esc(Sidebar::ago($row['checkedAt'])) . '</time>') . '</td></tr>';
    }
    $table .= '</tbody></table></div>'
        . $pager($total, $rowsPerPage, $pageNumber, $filterParams + $lightParams + ['sort' => $sort, 'dir' => $dir])
        . '<p class="seo-audit-overview__legend">' . $esc($t('seo_audit_status_legend')) . '</p>';
}

// --- Reiter ---------------------------------------------------------------
$tabs = '<nav class="seo-audit-tabs" aria-label="' . $esc($t('seo_audit_tabs_label')) . '"><ul>';
foreach (['pages' => $pageUrl($filterParams + $lightParams + ['sort' => $sort, 'dir' => $dir]), 'tasks' => $pageUrl($filterParams + ['view' => 'tasks'])] as $name => $href) {
    $tabs .= '<li><a href="' . $esc($href) . '"' . ($view === $name ? ' aria-current="page" class="is-current"' : '') . '>' . $esc($t('seo_audit_tab_' . $name)) . '</a></li>';
}
$tabs .= '</ul></nav>';

// --- Aufgaben -------------------------------------------------------------
if ($view === 'tasks') {
    $legacy = false;
    $perGroup = $check !== '' ? $rowsPerPage : $tasksPerGroup;
    $first = $check !== '' ? ($pageNumber - 1) * $perGroup : 0;
    $groups = Tasks::forUser($query, $legacy, $perGroup, $first, $check);
    if ($first > 0 && $groups !== [] && $groups[0]['pages'] === []) {
        // Hinter dem Ende (alter Link, inzwischen weniger Aufgaben): letzte Seite zeigen.
        $pageNumber = (int) ceil($groups[0]['count'] / $perGroup);
        $first = ($pageNumber - 1) * $perGroup;
        $groups = Tasks::forUser($query, $legacy, $perGroup, $first, $check);
    }
    if ($legacy) {
        $notice = rex_view::info($esc($t('seo_audit_rescore_notice')));
    }
    $tasksParams = $filterParams + ['view' => 'tasks'];
    $table = '<div class="seo-audit-tasks"><p>' . ($check === ''
        ? $esc($t('seo_audit_tasks_intro'))
        : '<a href="' . $esc($pageUrl($tasksParams)) . '">' . $esc($t('seo_audit_tasks_back')) . '</a>') . '</p>';
    if ($groups === []) {
        // Nur hier die Seiten laden: Eine leere Liste kann heißen, dass sich nichts prüfen ließ.
        $taskRows = Overview::rows($query);
        $unreachable = $unreachableNotice(UnreachableReasons::group($taskRows), in_array('ok', array_column($taskRows, 'state'), true));
        $notice .= $unreachable;
        $message = match (true) {
            $unreachable === '' => 'seo_audit_tasks_empty',
            in_array('ok', array_column($taskRows, 'state'), true) => 'seo_audit_tasks_empty_partly',
            default => 'seo_audit_tasks_empty_unreachable',
        };
        $table .= '<p class="seo-audit-overview__empty">' . $esc($t($message)) . '</p>';
    } elseif ($check === '') {
        $total = array_sum(array_column($groups, 'count'));
        $table .= '<p><strong>' . $esc($t(Display::plural($total, 'seo_audit_tasks_total'), (string) $total)) . '</strong></p>';
    }
    $fixLink = static fn (array $entry): string => $entry['fixUrl'] !== null
        ? ' <a class="seo-audit-task__fix" href="' . $esc($entry['fixUrl']) . '">' . $esc($t('seo_audit_fix')) . '<span class="sr-only">: ' . $esc($entry['label']) . '</span></a>'
        : '';
    // Dubletten: die anderen Seiten mit Pfad und ID, mit passendem Recht als Link zum Bearbeiten.
    $otherPages = static function (array $others) use ($esc, $t): string {
        if ($others['pages'] === []) {
            return '';
        }
        $html = '<div class="seo-audit-task__message">' . $esc($t('seo_audit_other_pages')) . ':</div><ul class="seo-audit-task__pages seo-audit-task__others">';
        foreach ($others['pages'] as $page) {
            $html .= '<li>' . ($page['url'] !== null ? '<a href="' . $esc($page['url']) . '">' . $esc($page['label']) . '</a>' : $esc($page['label'])) . '</li>';
        }
        if ($others['more'] > 0) {
            $html .= '<li>' . $esc($t(Display::plural($others['more'], 'seo_audit_tasks_more_pages'), (string) $others['more'])) . '</li>';
        }

        return $html . '</ul>';
    };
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
                $more = $entry['pageTotal'] - count($entry['pages']);
                if ($more > 0) {
                    $table .= '<li>' . $esc($t(Display::plural($more, 'seo_audit_tasks_more_pages'), (string) $more)) . '</li>';
                }
                $table .= '</ul></li>';
                continue;
            }
            $table .= '<li><a href="' . $esc($entry['url']) . '">' . $esc($entry['label']) . '</a>'
                . ($entry['locator'] !== null && $entry['locator'] !== '' ? ' <span class="seo-audit-task__locator">(<code>' . $esc($entry['locator']) . '</code>)</span>' : '')
                . $fixLink($entry)
                . '<div class="seo-audit-task__message">' . $severityWord($entry['severity']) . $entry['message'] . '</div>' . $otherPages($entry['others']) . '</li>';
        }
        $table .= '</ul>';
        if ($group['count'] > $perGroup) {
            $table .= '<p class="seo-audit-task__more">' . $esc($t('seo_audit_tasks_range', (string) ($first + 1), (string) min($group['count'], $first + $perGroup), (string) $group['count']));
            if ($check === '') {
                $table .= ' <a href="' . $esc($pageUrl($tasksParams + ['check' => $group['checkId']])) . '">' . $esc($t('seo_audit_tasks_all')) . '<span class="sr-only">: ' . ($title === $group['message'] ? $esc($group['checkId']) : $title) . '</span></a>';
            }
            $table .= '</p>';
        }
        $table .= '</details>';
        if ($check !== '') {
            $table .= $pager($group['count'], $perGroup, $pageNumber, $tasksParams + ['check' => $check]);
        }
    }
    $table .= '</div>';
}

$fragment = new rex_fragment();
$fragment->setVar('title', $t('seo_audit_overview'), false);
$fragment->setVar('body', '<div class="seo-audit-overview">' . $setup . $batch . $site . $tabs . $filter . $notice . $kpis . $table . '</div>', false);
echo $fragment->parse('core/page/section.php');
