<?php

/**
 * Aufgaben: rote und gelbe Hinweise, nach Art des Problems geordnet. Mit check=<Prüfung> nur diese Gruppe,
 * dafür vollständig zum Blättern.
 *
 * @var rex_addon $this
 */

use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Kpis;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\PageFilter;
use SeoAudit\Redaxo\Pager;
use SeoAudit\Redaxo\TaskList;
use SeoAudit\Redaxo\Tasks;
use SeoAudit\Redaxo\UnreachableNotice;
use SeoAudit\Redaxo\UnreachableReasons;

$t = static fn (string $key, string ...$params): string => rex_escape(rex_i18n::rawMsg($key, ...$params));
$filter = PageFilter::fromRequest();
$check = rex_get('check', 'string', '');
$pageUrl = static fn (array $params = []): string => rex_url::backendPage('seo_audit/tasks', $filter->params() + $params, false);

$rows = Overview::rows($filter->query());
// Nie alles auf einmal: Bei einigen tausend Seiten sind es zehntausende Einträge.
$perGroup = $check !== '' ? 100 : 50;
$pageNumber = $check !== '' ? min(1_000_000, max(1, rex_get('p', 'int', 1))) : 1;
$groups = Tasks::groups($rows, $perGroup, ($pageNumber - 1) * $perGroup, $check);
if ($pageNumber > 1 && $groups !== [] && $groups[0]['pages'] === []) {
    // Hinter dem Ende (alter Link, inzwischen weniger Aufgaben): letzte Seite zeigen.
    $pageNumber = (int) ceil($groups[0]['count'] / $perGroup);
    $groups = Tasks::groups($rows, $perGroup, ($pageNumber - 1) * $perGroup, $check);
}

$content = '<h2 class="sr-only">' . $t('seo_audit_tasks') . '</h2>';
if ($check !== '') {
    $content .= '<p class="seo-audit-tasks__back"><a href="' . rex_escape($pageUrl()) . '">' . $t('seo_audit_tasks_back') . '</a></p>';
}
$content .= $filter->form('seo_audit/tasks', $check !== '' ? ['check' => $check] : []);
if (Kpis::compute($rows)['missing'] > 0) {
    $content .= rex_view::info($t('seo_audit_rescore_notice'));
}

if ($groups === []) {
    // Eine leere Liste kann auch heißen, dass sich nichts prüfen ließ.
    $hasOk = Overview::anyChecked($rows);
    $unreachable = UnreachableNotice::html(UnreachableReasons::group($rows), $hasOk, rex_url::backendPage('seo_audit/pages', $filter->params() + ['light' => 'grey'], false));
    $message = match (true) {
        $check !== '' && $hasOk => 'seo_audit_tasks_empty_check',
        $rows === [] => $filter->active() && Overview::hasResults() ? 'seo_audit_overview_no_match' : 'seo_audit_overview_empty',
        $unreachable === '' => 'seo_audit_tasks_empty',
        $hasOk => 'seo_audit_tasks_empty_partly',
        default => 'seo_audit_tasks_empty_unreachable',
    };
    $content .= $unreachable . '<p class="seo-audit-overview__empty">' . $t($message) . '</p>';
} elseif ($check === '') {
    $total = array_sum(array_column($groups, 'count'));
    $content .= '<p class="seo-audit-tasks__count">' . strtr($t(Display::plural($total, 'seo_audit_tasks_count')), ['{0}' => '<b>' . $total . '</b>']) . '</p>';
}

$list = '';
foreach ($groups as $group) {
    $list .= TaskList::group($group, ($pageNumber - 1) * $perGroup, $check === '' ? $pageUrl(['check' => $group['checkId']]) : null);
}
if ($check !== '' && $groups !== []) {
    $list .= Pager::html($groups[0]['count'], $perGroup, $pageNumber, static fn (array $params): string => $pageUrl(['check' => $check] + $params));
}

$fragment = new rex_fragment();
$fragment->setVar('body', '<div class="seo-audit-overview">' . $content . '<div class="seo-audit-tasks">' . $list . '</div></div>', false);
echo $fragment->parse('core/page/section.php');
