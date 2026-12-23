<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_clang;
use rex_i18n;
use rex_url;

/**
 * Hauptteil der Übersicht: Stand, die wichtigsten Aufgaben und je ein Kasten zu Seiten, Keywords und Website.
 * Alle Zahlen kommen aus denselben Zeilen und Regeln wie die Seiten, auf die sie verlinken.
 *
 * @phpstan-import-type Row from Overview
 */
final class StartPage
{
    private const TOP = 5;

    /** @param non-empty-list<Row> $rows alle Seiten, die der Nutzer sehen darf */
    public static function html(array $rows): string
    {
        $k = Kpis::compute($rows);
        $keywords = self::keywords($rows);

        return '<div class="seo-audit-start"><div class="seo-audit-start__top">' . self::score($k['avg'], $k['gain']) . self::tasks($rows) . '</div>'
            . '<div class="seo-audit-start__cards">'
            . self::card('pages', self::t(Display::plural($k['total'], 'seo_audit_kpi_pages'), (string) $k['total']), self::pages(array_intersect_key($k, array_flip(Kpis::COLORS))))
            . ($keywords !== '' ? $keywords : '')
            . self::card('site', self::t('seo_audit_site_title'), SiteSummary::html())
            . '</div></div>';
    }

    /** @param ?int $avg null: noch keine Seite mit Punktzahl */
    private static function score(?int $avg, ?int $gain): string
    {
        $gain = $avg === null ? 0 : min((int) $gain, 100 - $avg);
        $html = '<p class="seo-audit-total">' . Display::ring($avg, 150, $gain) . '<span>' . ($avg === null
            ? '<b aria-hidden="true">–</b><span class="sr-only">' . self::t('seo_audit_score_none') . '</span>'
            : '<b>' . $avg . '</b> <small>' . self::t('seo_audit_kpi_of_100') . '</small>') . '</span></p>';
        if ($gain > 0) {
            $html .= '<p class="seo-audit-total__gain">' . strtr(self::t(Display::plural($gain, 'seo_audit_kpi_left')), ['{0}' => '<b>+' . $gain . '</b>']) . '</p>'
                . '<p class="seo-audit-card__muted">' . self::t('seo_audit_kpi_reachable', (string) ($avg + $gain)) . '</p>';
        }

        return self::card('score', self::t(Overview::limited() ? 'seo_audit_start_score_own' : 'seo_audit_start_score'), $html);
    }

    /** @param list<Row> $rows */
    private static function tasks(array $rows): string
    {
        $groups = Tasks::groups($rows, 0);
        $total = array_sum(array_column($groups, 'count'));
        if ($groups === []) {
            // Ohne ein einziges Ergebnis wäre „nichts offen“ eine gute Nachricht, die keine ist.
            $html = '<p>' . self::t(Overview::anyChecked($rows) ? 'seo_audit_start_tasks_none' : 'seo_audit_start_tasks_unknown') . '</p>';
        } else {
            $html = '<ul class="seo-audit-top" role="list">';
            foreach (array_slice($groups, 0, self::TOP) as $group) {
                $html .= '<li><a href="' . rex_escape(rex_url::backendPage('seo_audit/tasks', ['check' => $group['checkId']], false)) . '">' . TaskList::head($group) . '</a></li>';
            }
            $html .= '</ul><p><a class="btn seo-audit-btn" href="' . rex_escape(rex_url::backendPage('seo_audit/tasks', [], false)) . '">'
                . self::t(Display::plural($total, 'seo_audit_start_tasks_all'), (string) $total) . '</a></p>';
        }

        return self::card('tasks', self::t('seo_audit_start_tasks'), $html);
    }

    /** @param array<string, int> $counts Ergebnis => Zahl der Seiten */
    private static function pages(array $counts): string
    {
        $html = Display::distribution($counts) . '<ul class="seo-audit-card__list" role="list">';
        foreach (array_filter($counts) as $color => $count) {
            $html .= '<li>' . Display::symbol($color) . '<a href="' . rex_escape(rex_url::backendPage('seo_audit/pages', ['light' => $color], false)) . '"><b>' . $count . '</b> ' . self::t('seo_audit_kpi_light_' . $color) . '</a></li>';
        }

        return $html . '</ul>' . self::more(rex_url::backendPage('seo_audit/pages', [], false), 'seo_audit_start_pages_all');
    }

    /** @param list<Row> $rows */
    private static function keywords(array $rows): string
    {
        $user = rex::requireUser();
        $mayEdit = $user->isAdmin() || $user->hasPerm('seo_audit[keywords]');
        $clangPerm = $user->getComplexPerm('clang');
        $repository = new KeywordRepository();
        $total = 0;
        $assigned = 0;
        // Der Link führt zur ersten Sprache, in der etwas fehlt, sonst zur ersten mit Keywords.
        $target = null;
        $incomplete = false;
        foreach (rex_clang::getAllIds() as $clang) {
            $keywords = $user->isAdmin() || $clangPerm->hasPerm($clang) ? $repository->all($clang) : [];
            if ($keywords === []) {
                continue;
            }
            $with = Coverage::countAssigned($keywords, array_column(array_filter($rows, static fn (array $row): bool => $row['clang'] === $clang), 'keyword'));
            $total += count($keywords);
            $assigned += $with;
            $target ??= $clang;
            if (!$incomplete && $with < count($keywords)) {
                $target = $clang;
                $incomplete = true;
            }
        }
        if ($total === 0) {
            // Wer keine Keywords anlegen darf, kann mit einem leeren Kasten nichts anfangen.
            return !$mayEdit ? '' : self::card('keywords', self::t('seo_audit_keywords'), '<p>' . self::t('seo_audit_start_keywords_empty') . '</p>'
                . self::more(rex_url::backendPage('seo_audit/keywords', [], false), 'seo_audit_start_keywords_add'));
        }
        $html = '<ul class="seo-audit-card__list" role="list">';
        foreach (['green' => [$assigned, 'seo_audit_start_keywords_with'], 'red' => [$total - $assigned, 'seo_audit_start_keywords_without']] as $color => [$count, $key]) {
            if ($count > 0) {
                $html .= '<li>' . Display::symbol($color) . '<span>' . strtr(self::t(Display::plural($count, $key)), ['{0}' => '<b>' . $count . '</b>']) . '</span></li>';
            }
        }

        return self::card('keywords', self::t(Display::plural($total, 'seo_audit_start_keywords'), (string) $total), $html . '</ul>'
            . self::more(rex_url::backendPage('seo_audit/keywords', ['clang' => $target], false), $mayEdit ? 'seo_audit_start_keywords_edit' : 'seo_audit_start_keywords_show'));
    }

    /** @param string $title sicheres HTML */
    private static function card(string $name, string $title, string $html): string
    {
        $id = 'seo-audit-start-' . $name;

        return '<section class="seo-audit-card seo-audit-card--' . $name . '" aria-labelledby="' . $id . '"><h2 class="seo-audit-card__title" id="' . $id . '">' . $title . '</h2>' . $html . '</section>';
    }

    private static function more(string $url, string $key): string
    {
        return '<p class="seo-audit-card__more"><a href="' . rex_escape($url) . '">' . self::t($key) . '</a></p>';
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
