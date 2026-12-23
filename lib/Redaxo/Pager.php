<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/** Seitenzahlen unter Tabelle und Aufgabengruppe: erste, letzte und die Nachbarn der aktuellen. */
final class Pager
{
    /**
     * @param callable(array<string, int>): string $url Adresse zu den Parametern: leer für die erste Seite, sonst ['p' => n]
     * @return string leer, wenn alles auf eine Seite passt
     */
    public static function html(int $total, int $perPage, int $current, callable $url): string
    {
        $last = (int) ceil($total / max(1, $perPage));
        if ($last <= 1) {
            return '';
        }
        $link = static fn (int $n, string $label, string $attributes = ''): string => '<li' . ($n === $current ? ' class="active"' : '') . '>'
            . '<a href="' . rex_escape($url($n > 1 ? ['p' => $n] : [])) . '"' . $attributes . '>' . $label . '</a></li>';
        $html = '<nav class="seo-audit-pager" aria-label="' . self::t('seo_audit_pager_label') . '"><ul class="pagination">';
        if ($current > 1) {
            $html .= $link($current - 1, self::t('seo_audit_pager_prev'), ' rel="prev"');
        }
        $before = 0;
        foreach (range(1, $last) as $n) {
            if ($n !== 1 && $n !== $last && abs($n - $current) > 2) {
                continue;
            }
            if ($n > $before + 1) {
                $html .= '<li class="disabled" aria-hidden="true"><span>…</span></li>';
            }
            $html .= $link($n, '<span class="sr-only">' . self::t('seo_audit_pager_page') . ' </span>' . $n, $n === $current ? ' aria-current="page"' : '');
            $before = $n;
        }
        if ($current < $last) {
            $html .= $link($current + 1, self::t('seo_audit_pager_next'), ' rel="next"');
        }

        return $html . '</ul></nav>';
    }

    private static function t(string $key): string
    {
        return rex_escape(rex_i18n::rawMsg($key));
    }
}
