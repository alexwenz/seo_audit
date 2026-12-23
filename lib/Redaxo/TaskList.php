<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/**
 * HTML der Aufgabenliste: eine aufklappbare Gruppe je Prüfung, darin eine Zeile je Eintrag.
 * Den Kopf einer Gruppe zeigt auch die Übersicht.
 *
 * @phpstan-import-type Group from Tasks
 * @phpstan-import-type Entry from Tasks
 */
final class TaskList
{
    /**
     * Symbol, Titel, Umfang und Gewinn einer Gruppe.
     *
     * @param Group $group
     */
    public static function head(array $group): string
    {
        $color = self::color($group['severity']);
        $gain = TaskText::perPage($group['impact'], $group['pageCount']);

        return Display::symbol($color) . '<span class="sr-only">' . self::t('seo_audit_area_status_' . $color) . ': </span>'
            . '<span class="seo-audit-task__title">' . rex_escape(self::title($group)) . '</span> '
            . '<span class="seo-audit-task__scope">' . rex_escape(self::scope($group)) . '</span> '
            . ($gain > 0 ? '<span class="seo-audit-pill"><span aria-hidden="true">' . self::t('seo_audit_tasks_gain', (string) $gain) . '</span>'
                . '<span class="sr-only">' . self::t(Display::plural($gain, 'seo_audit_tasks_gain_sr'), (string) $gain) . '</span></span>' : '');
    }

    /**
     * Titel der Gruppe als Klartext; eigene Prüfungen ohne Kurztext tragen den ihrer Meldung.
     *
     * @param Group $group
     */
    public static function title(array $group): string
    {
        $key = self::key($group['checkId']);

        return rex_i18n::hasMsg($key) ? rex_i18n::rawMsg($key) : Titles::entry($group['messageKey'], 1, $group['message']);
    }

    /**
     * @param Group $group
     * @param int $first Nummer des ersten gezeigten Eintrags, ab 0
     * @param ?string $allUrl Adresse der ganzen Gruppe; null, wenn sie schon offen ist
     */
    public static function group(array $group, int $first, ?string $allUrl): string
    {
        $howTo = self::howTo($group['checkId']);
        $rows = '';
        foreach ($group['pages'] as $entry) {
            $rows .= self::row($entry, $howTo === null);
        }
        $html = '<details class="seo-audit-task"' . ($allUrl === null ? ' open' : '') . '><summary>' . self::head($group) . '</summary>'
            . '<div class="seo-audit-task__body">'
            . ($howTo !== null ? '<p class="seo-audit-task__howto"><b>' . self::t('seo_audit_explain_howto') . '</b> ' . $howTo . '</p>' : '')
            // role: Safari sagt Listen ohne Aufzählungszeichen sonst nicht als Liste an.
            . '<ul class="seo-audit-task__rows" role="list">' . $rows . '</ul>';
        $shown = count($group['pages']);
        if ($shown < $group['count']) {
            $html .= '<p class="seo-audit-task__more">' . self::t('seo_audit_tasks_range', (string) ($first + 1), (string) ($first + $shown), (string) $group['count'])
                . ($allUrl !== null ? ' <a href="' . rex_escape($allUrl) . '">' . self::t('seo_audit_tasks_all') . '<span class="sr-only">: ' . rex_escape(self::title($group)) . '</span></a>' : '') . '</p>';
        }

        return $html . '</div></details>';
    }

    /**
     * Wie viel zu tun ist: „51 Seiten“, „34 Stellen auf 20 Seiten“, „22 Dateien“ oder, wenn Dateien und Stellen im Inhalt dabei sind, „25 Einträge auf 40 Seiten“.
     *
     * @param Group $group
     */
    private static function scope(array $group): string
    {
        $count = $group['count'];
        $pages = $group['pagesTotal'];

        return match (true) {
            $group['files'] => rex_i18n::rawMsg(Display::plural($count, 'seo_audit_tasks_scope_files'), (string) $count),
            $group['mixed'] => rex_i18n::rawMsg(Display::plural($pages, 'seo_audit_tasks_scope_mixed'), (string) $count, (string) $pages),
            $count === $pages => rex_i18n::rawMsg(Display::plural($count, 'seo_audit_tasks_scope_pages'), (string) $count),
            default => rex_i18n::rawMsg(Display::plural($pages, 'seo_audit_tasks_scope_places'), (string) $count, (string) $pages),
        };
    }

    /** Was in allen Fällen dieser Prüfung zu tun ist, als sicheres HTML; null bei eigenen Prüfungen ohne diesen Text. */
    private static function howTo(string $checkId): ?string
    {
        $key = self::key($checkId) . '_howto';

        return rex_i18n::hasMsg($key) ? self::t($key) : null;
    }

    /**
     * @param Entry $entry
     * @param bool $fullMessage ganze Meldung zeigen, weil über der Liste nicht steht, was zu tun ist
     */
    private static function row(array $entry, bool $fullMessage): string
    {
        $color = self::color($entry['severity']);
        // Datei aus dem Medienpool: einmal beheben, die Seiten stehen unter dem Etikett.
        $page = $entry['pageTotal'] > 0
            ? '<code class="seo-audit-task__file">' . rex_escape($entry['label']) . '</code>'
            : '<a href="' . rex_escape($entry['url']) . '">' . rex_escape(Display::cut($entry['name'], TaskText::MAX)) . '</a>';
        if ($entry['path'] !== '') {
            $page .= '<span class="seo-audit-task__path">' . rex_escape($entry['path']) . '</span>';
        }

        $hasTitle = rex_i18n::hasMsg($entry['messageKey'] . '_title');
        $what = '<span class="seo-audit-tag seo-audit-tag--' . $color . '">'
            . ($hasTitle ? rex_escape(Titles::entry($entry['messageKey'], 1, '')) : self::t('seo_audit_task_severity_' . ($color === 'red' ? 'error' : 'warning'))) . '</span>';
        $detail = $fullMessage || !$hasTitle ? $entry['message'] : self::detail($entry['detail']);
        if ($detail !== '') {
            $what .= '<div class="seo-audit-task__detail">' . $detail . '</div>';
        }
        $others = PageLinks::listItems($entry['others']['pages'], $entry['others']['more']);
        if ($others !== '') {
            $what .= '<div class="seo-audit-task__detail">' . self::t('seo_audit_other_pages') . ':</div><ul class="seo-audit-task__pages" role="list">' . $others . '</ul>';
        }

        return '<li class="seo-audit-task__row"><div class="seo-audit-task__page">' . $page . '</div><div class="seo-audit-task__what">' . $what . self::pages($entry) . '</div>'
            . ($entry['fixUrl'] !== null ? '<a class="btn btn-default seo-audit-task__fix" href="' . rex_escape($entry['fixUrl']) . '">' . self::t('seo_audit_fix') . '<span class="sr-only">: ' . rex_escape($entry['label']) . '</span></a>' : '')
            . '</li>';
    }

    /** @param array{label: string, url: string} $page */
    private static function pageLink(array $page): string
    {
        return '<a href="' . rex_escape($page['url']) . '">' . rex_escape($page['label']) . '</a>';
    }

    /**
     * Seiten, auf denen eine Datei vorkommt: eine steht da, mehrere klappen auf.
     *
     * @param Entry $entry
     */
    private static function pages(array $entry): string
    {
        if ($entry['pages'] === []) {
            return '';
        }
        $total = $entry['pageTotal'];
        if ($total === 1) {
            return '<div class="seo-audit-task__detail">' . strtr(self::t('seo_audit_tasks_on_page'), ['{0}' => self::pageLink($entry['pages'][0])]) . '</div>';
        }
        $items = '';
        foreach ($entry['pages'] as $page) {
            $items .= '<li>' . self::pageLink($page) . '</li>';
        }
        $more = $total - count($entry['pages']);
        if ($more > 0) {
            $items .= '<li>' . self::t(Display::plural($more, 'seo_audit_tasks_more_pages'), (string) $more) . '</li>';
        }

        return '<details class="seo-audit-task__on"><summary>' . self::t('seo_audit_tasks_on_pages', (string) $total) . '</summary><ul class="seo-audit-task__pages" role="list">' . $items . '</ul></details>';
    }

    /** @param array{quote: string, place: string, sentence: string} $detail */
    private static function detail(array $detail): string
    {
        if ($detail['quote'] === '') {
            return rex_escape($detail['place'] !== '' ? $detail['place'] : $detail['sentence']);
        }

        return strtr(self::t('seo_audit_tasks_quote'), ['{0}' => rex_escape($detail['quote'])]) . ($detail['place'] !== '' ? ' (' . rex_escape($detail['place']) . ')' : '');
    }

    private static function color(string $severity): string
    {
        return in_array($severity, ['blocker', 'error'], true) ? 'red' : 'yellow';
    }

    private static function key(string $checkId): string
    {
        return 'seo_audit_task_' . str_replace('.', '_', $checkId);
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
