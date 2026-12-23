<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/** Hinweiskasten der Übersicht: wie viele Seiten sich nicht abrufen ließen und warum. */
final class UnreachableNotice
{
    /**
     * @param list<array{reason: string, detail: string, count: int}> $groups    aus UnreachableReasons::group()
     * @param bool                                                    $hasResult gibt es überhaupt geprüfte Seiten?
     * @param ?string                                                 $listUrl   Übersicht der ungeprüften Seiten; null, wenn sie schon offen ist
     * @return string leer, wenn sich alle Seiten abrufen ließen
     */
    public static function html(array $groups, bool $hasResult, ?string $listUrl): string
    {
        if ($groups === []) {
            return '';
        }
        $count = array_sum(array_column($groups, 'count'));
        $html = '<p><strong>' . self::t(Display::plural($count, 'seo_audit_unreachable_notice'), (string) $count) . '</strong></p><ul>';
        foreach ($groups as $group) {
            $html .= '<li>' . self::t(Display::plural($group['count'], 'seo_audit_unreachable_notice_item'), self::reason($group), (string) $group['count']) . '</li>';
        }
        $html .= '</ul>';
        if (in_array('connect', array_column($groups, 'reason'), true)) {
            $html .= '<p>' . self::t('seo_audit_unreachable_notice_connect') . '</p>';
        }
        if ($listUrl !== null) {
            $html .= '<p><a href="' . rex_escape($listUrl) . '">' . self::t('seo_audit_unreachable_notice_link') . '</a></p>';
        }

        // Ohne ein einziges Ergebnis stimmt etwas Grundsätzliches nicht, einzelne Seiten sind nur eine Angabe.
        return '<div class="seo-audit-notice' . ($hasResult ? '' : ' seo-audit-notice--warning') . '">' . Display::symbol($hasResult ? 'grey' : 'yellow') . '<div>' . $html . '</div></div>';
    }

    /**
     * Kurzer Grund als Klartext.
     *
     * @param array{reason: string, detail: string} $reason aus UnreachableReasons
     */
    public static function reason(array $reason): string
    {
        return rex_i18n::rawMsg('seo_audit_reason_' . $reason['reason'], $reason['detail']);
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
