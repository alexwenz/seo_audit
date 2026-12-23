<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/** Hinweiskasten über Seiten und Aufgaben: wie viele Seiten sich nicht abrufen ließen und warum. */
final class UnreachableNotice
{
    /**
     * @param list<array{reason: string, detail: string, count: int}> $groups    aus UnreachableReasons::group()
     * @param bool                                                    $hasResult gibt es überhaupt geprüfte Seiten?
     * @param ?string                                                 $listUrl   Liste der ungeprüften Seiten; null, wenn sie schon offen ist
     * @return string leer, wenn sich alle Seiten abrufen ließen
     */
    public static function html(array $groups, bool $hasResult, ?string $listUrl): string
    {
        if ($groups === []) {
            return '';
        }
        $html = '<p><strong>' . rex_escape(self::title($groups)) . '</strong></p><ul>';
        foreach (self::reasons($groups) as $reason) {
            $html .= '<li>' . rex_escape($reason) . '</li>';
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
     * „12 Seiten konnten nicht geprüft werden.“ als Klartext.
     *
     * @param list<array{reason: string, detail: string, count: int}> $groups
     */
    public static function title(array $groups): string
    {
        $count = array_sum(array_column($groups, 'count'));

        return rex_i18n::rawMsg(Display::plural($count, 'seo_audit_unreachable_notice'), (string) $count);
    }

    /**
     * Gründe mit Zahl der Seiten als Klartext, z.B. „Fehlercode 500 (9 Seiten)“.
     *
     * @param list<array{reason: string, detail: string, count: int}> $groups
     * @return list<string>
     */
    public static function reasons(array $groups): array
    {
        return array_map(static fn (array $group): string => rex_i18n::rawMsg(Display::plural($group['count'], 'seo_audit_unreachable_notice_item'), self::reason($group), (string) $group['count']), $groups);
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
