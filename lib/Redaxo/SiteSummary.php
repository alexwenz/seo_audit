<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;
use rex_logger;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Severity;
use Throwable;

/** Kasten „Ganze Website“ der Übersicht: robots.txt und llms.txt kurz, „Einzelheiten“ klappt alle Sätze auf. */
final class SiteSummary
{
    private const ORDER = ['yellow' => 0, 'green' => 1, 'grey' => 2];

    /** Inhalt ohne Überschrift, als sicheres HTML. */
    public static function html(): string
    {
        try {
            $stored = SiteChecks::stored();
            if ($stored === null) {
                return '<p>' . self::t('seo_audit_site_never') . '</p>';
            }
            $sites = [];
            foreach ($stored['sites'] as $site) {
                $sites[] = ['domain' => $site['domain'], 'findings' => array_map(Finding::fromArray(...), $site['findings'])];
            }

            return self::summary($sites) . '<details class="seo-audit-site"><summary>' . self::t('seo_audit_site_details') . '</summary>' . self::details($sites)
                . '<p class="seo-audit-site__checked">' . strtr(self::t('seo_audit_site_checked'), ['{0}' => BatchBox::time($stored['checked_at'])]) . '</p></details>';
        } catch (Throwable $e) {
            // Unbrauchbarer gespeicherter Stand: Der nächste Komplettlauf überschreibt ihn.
            rex_logger::logException($e);

            return '<p>' . self::t('seo_audit_site_never') . '</p>';
        }
    }

    /**
     * Gleiche Ergebnisse mehrerer Domains stehen einmal da, mit deren Zahl.
     *
     * @param list<array{domain: string, findings: list<Finding>}> $sites
     */
    private static function summary(array $sites): string
    {
        $lines = [];
        foreach ($sites as $site) {
            foreach ($site['findings'] as $finding) {
                $color = self::color($finding->severity);
                $title = Titles::entry($finding->messageKey, 1, Messages::render($finding));
                $lines[$color . $title] ??= ['color' => $color, 'title' => $title, 'count' => 0];
                ++$lines[$color . $title]['count'];
            }
        }
        usort($lines, static fn (array $a, array $b): int => self::ORDER[$a['color']] <=> self::ORDER[$b['color']]);
        $html = '';
        foreach ($lines as $line) {
            $count = count($sites) > 1 ? ' <span class="seo-audit-card__muted">' . self::t(Display::plural($line['count'], 'seo_audit_site_domains'), (string) $line['count']) . '</span>' : '';
            $html .= self::item($line['color'], rex_escape($line['title']) . $count);
        }

        return '<ul class="seo-audit-card__list" role="list">' . $html . '</ul>';
    }

    /** @param list<array{domain: string, findings: list<Finding>}> $sites */
    private static function details(array $sites): string
    {
        $html = '';
        foreach ($sites as $site) {
            $items = '';
            foreach ($site['findings'] as $finding) {
                $items .= self::item(self::color($finding->severity), Messages::render($finding));
            }
            // Bei mehreren Domains steht der Name über jeder Liste.
            $html .= (count($sites) > 1 ? '<h3 class="seo-audit-site__domain">' . rex_escape($site['domain']) . '</h3>' : '') . '<ul class="seo-audit-card__list" role="list">' . $items . '</ul>';
        }

        return $html;
    }

    /** Symbol und verstecktes Statuswort tragen den Stand, die Farbe kommt dazu. Reine Angaben (grau) brauchen kein Wort. */
    private static function item(string $color, string $html): string
    {
        return '<li>' . Display::symbol($color) . '<span>' . ($color === 'grey' ? '' : '<span class="sr-only">' . self::t('seo_audit_area_status_' . $color) . ': </span>') . $html . '</span></li>';
    }

    /** @return key-of<self::ORDER> */
    private static function color(Severity $severity): string
    {
        return match ($severity) {
            Severity::Ok => 'green',
            Severity::Info, Severity::Na => 'grey',
            default => 'yellow',
        };
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
