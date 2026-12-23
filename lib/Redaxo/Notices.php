<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;
use rex_url;
use SeoAudit\Redaxo\Setup\Row as SetupRow;
use SeoAudit\Redaxo\Setup\View;

/**
 * Kasten „Bitte prüfen“ oben auf der Übersicht: Störungen aus Checklist::warnings() (nur für Admins), Seiten ohne
 * Ergebnis und veraltete Bewertungen. „Nicht mehr melden“ bedient SeoAuditSetup in seo_audit.js.
 */
final class Notices
{
    /**
     * @param list<SetupRow> $setup
     * @param list<array{reason: string, detail: string, count: int}> $unreachable aus UnreachableReasons::group()
     * @param bool $rescore es gibt Seiten, deren Punktzahl aus der alten Bewertung stammt
     * @return string leer, wenn nichts anliegt
     */
    public static function html(array $setup, array $unreachable, bool $rescore): string
    {
        $items = '';
        foreach ($setup as $row) {
            $links = '';
            // Ohne eigenes Ziel (nächtlicher Lauf fehlt) hilft die Checkliste, dort lässt er sich anlegen.
            foreach (View::targets($row) ?: ['seo_audit_setup_warnings_link' => rex_url::backendPage('seo_audit/settings', [], false)] as $key => $url) {
                $links .= self::link($url, $key);
            }
            $items .= self::item($row->key, $row->text, isset($row->data['ignore']) ? View::button('ignore', $row->data['ignore'], $row->text) . $links : $links);
        }
        if ($unreachable !== []) {
            $items .= self::item(
                'pages',
                UnreachableNotice::title($unreachable) . ' ' . implode(', ', UnreachableNotice::reasons($unreachable)),
                self::link(rex_url::backendPage('seo_audit/pages', ['light' => 'grey'], false), 'seo_audit_unreachable_notice_link'),
            );
        }
        if ($rescore) {
            $items .= self::item('rescore', rex_i18n::rawMsg('seo_audit_rescore_notice'), '');
        }
        if ($items === '') {
            return '';
        }

        return '<section class="seo-audit-notices" aria-labelledby="seo-audit-notices-title" tabindex="-1"' . ($setup !== [] ? View::attributes(false) : '') . '>'
            . '<h2 class="seo-audit-notices__title" id="seo-audit-notices-title">' . Display::symbol('yellow') . self::t('seo_audit_setup_warnings') . '</h2>'
            . '<ul class="seo-audit-notices__list" role="list">' . $items . '</ul>'
            . '<p class="seo-audit-setup__status" role="status"></p></section>';
    }

    /** Eine Zeile: erster Satz fett, der Rest darunter, rechts die Knöpfe. Jede trägt data-setup-row, damit der Kasten bleibt, solange eine übrig ist. */
    private static function item(string $key, string $text, string $actions): string
    {
        $first = Display::firstSentence($text, PHP_INT_MAX, rex_i18n::getLocale());
        $rest = str_starts_with($text, $first) ? trim(substr($text, strlen($first))) : '';

        return '<li class="seo-audit-notices__item" data-setup-row="' . rex_escape($key) . '"><div class="seo-audit-notices__text"><b>' . rex_escape($rest === '' ? $text : $first) . '</b>'
            . ($rest !== '' ? ' <span>' . rex_escape($rest) . '</span>' : '') . '</div>'
            . ($actions !== '' ? '<div class="seo-audit-notices__actions">' . $actions . '</div>' : '') . '</li>';
    }

    private static function link(string $url, string $key): string
    {
        return '<a class="btn btn-default" href="' . rex_escape($url) . '">' . self::t($key) . '</a>';
    }

    private static function t(string $key): string
    {
        return rex_escape(rex_i18n::rawMsg($key));
    }
}
