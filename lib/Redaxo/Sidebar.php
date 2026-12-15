<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_extension_point;
use rex_formatter;
use rex_fragment;
use rex_i18n;
use rex_logger;
use rex_url;
use rex_yrewrite;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\CheckOutcome;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\Scorer;
use SeoAudit\Core\Text\PixelWidth;
use SeoAudit\Redaxo\Api\CheckApi;
use SeoAudit\Redaxo\Api\KeywordApi;
use Throwable;

/** Panel „SEO-Prüfung“ in der rechten Spalte der Artikelbearbeitung. */
final class Sidebar
{
    private const PLACEHOLDER = '<!-- seo_audit:sidebar -->';

    /** Extension Point STRUCTURE_CONTENT_SIDEBAR, EARLY: merkt die Stelle für das Panel vor. */
    public static function placeholder(rex_extension_point $ep): string
    {
        return (string) $ep->getSubject() . self::PLACEHOLDER;
    }

    /** Extension Point STRUCTURE_CONTENT_SIDEBAR, LATE: setzt das Panel am Platzhalter ein. */
    public static function render(rex_extension_point $ep): string
    {
        $subject = (string) $ep->getSubject();
        $empty = str_replace(self::PLACEHOLDER, '', $subject);
        $user = rex::getUser();
        if ($user === null || !$user->hasPerm('seo_audit[]')) {
            return $empty;
        }

        try {
            $id = (int) $ep->getParam('article_id', 0);
            $clang = (int) $ep->getParam('clang', 0);
            $ref = self::articleRef($id, $clang);
            if ($ref === null) {
                return $empty;
            }

            // Einmal lesen: Kopfzeile und Panel zeigen denselben Stand.
            $row = (new PageRepository())->find($ref);
            $stale = self::isStale($ref, $row);

            $fragment = new rex_fragment();
            $fragment->setVar('title', self::toggle($row, $stale), false);
            // Eigener Aufklappbereich statt collapse des Core-Fragments: Der Knopf in der Kopfzeile ist
            // per Tastatur bedienbar (feste ID für aria-controls). Den Auf-/Zu-Zustand merkt sich der
            // Core für alle Panels der Seitenleiste (structure/content.js, localStorage).
            $fragment->setVar('content', '<div id="seo-audit-sidebar-body" class="panel-collapse collapse">'
                . '<div class="panel-body">' . self::container($ref, $row, $stale) . '</div></div>', false);
            $fragment->setVar('sectionAttributes', ['class' => 'seo-audit-section'], false);
            $section = $fragment->parse('core/page/section.php');

            // Am Platz des Platzhalters einsetzen; fehlt er (ein anderes Addon hat den Inhalt ersetzt), ans Ende.
            if (str_contains($subject, self::PLACEHOLDER)) {
                return str_replace(self::PLACEHOLDER, $section, $subject);
            }

            return $subject . $section;
        } catch (Throwable $e) {
            rex_logger::logException($e);

            return $empty;
        }
    }

    /**
     * Knopf der Kopfzeile: Titel und Punktzahl. Die Zahl steht nur bei aktuellem Ergebnis da,
     * sonst „–“; nach einer Neuprüfung setzt das JS sie aus data-score des neuen Panels.
     */
    /** @param array<string, mixed>|null $row */
    private static function toggle(?array $row, bool $stale): string
    {
        $score = null;
        if ($row !== null && (string) ($row['state'] ?? '') === 'ok' && !$stale && isset($row['score'])) {
            $score = (int) $row['score'];
        }
        $color = Display::band($score);
        $title = rex_i18n::rawMsg('seo_audit_panel_title');
        $sr = $score === null ? rex_i18n::rawMsg('seo_audit_score_none') : rex_i18n::rawMsg('seo_audit_score_sr', (string) $score);

        return '<button type="button" class="seo-audit-toggle collapsed" data-toggle="collapse" data-target="#seo-audit-sidebar-body"'
            . ' aria-expanded="false" aria-controls="seo-audit-sidebar-body"'
            . ' data-text-score="' . rex_escape(rex_i18n::rawMsg('seo_audit_score_sr'), 'html_attr') . '"'
            . ' data-text-none="' . rex_escape(rex_i18n::rawMsg('seo_audit_score_none'), 'html_attr') . '">'
            . '<span class="seo-audit-toggle__title"><i class="rex-icon fa-search" aria-hidden="true"></i> ' . rex_escape($title) . '</span>'
            . '<span class="seo-audit-badge" data-seo-audit-badge>'
            . Display::symbol($color)
            . '<span class="seo-audit-badge__value" aria-hidden="true">' . ($score === null ? '–' : (string) $score) . '</span>'
            . '<span class="sr-only">, ' . rex_escape($sr) . '</span>'
            . '</span></button>';
    }

    /**
     * Das Panel samt Rahmen, den das JS steuert (Sidebar und Detailseite). Der Aufrufer prüft
     * vorher das Recht auf die Seite.
     *
     * @param array<string, mixed>|null $row  schon gelesene Zeile (Seitenleiste), sonst wird sie hier gelesen
     */
    public static function container(PageRef $ref, ?array $row = null, ?bool $stale = null): string
    {
        if ($stale === null) {
            $row = (new PageRepository())->find($ref);
            $stale = self::isStale($ref, $row);
        }

        // Bei Vormerkung oder abweichendem Stand lädt das JS die Prüfung nach. Gibt es schon ein
        // Ergebnis mit Befunden, steht es bis dahin mit Hinweis da (auch ohne JavaScript).
        if (!$stale) {
            $body = self::panel($ref, $row);
        } elseif (self::hasStoredResult($row)) {
            $body = self::panel($ref, $row, true);
        } else {
            $body = '<p class="seo-audit__loading">' . rex_escape(rex_i18n::rawMsg('seo_audit_panel_loading')) . '</p>'
                . '<noscript><p>' . rex_escape(rex_i18n::rawMsg('seo_audit_panel_no_script')) . '</p></noscript>';
        }

        $attributes = [
            'class' => 'seo-audit',
            'data-seo-audit' => '1',
            // Mit page-Parameter: Ohne ihn leitet der Core bei abgelehnter Anfrage auf die Startseite um, statt 403 zu antworten.
            'data-url' => rex_url::backendPage('seo_audit/overview', [], false),
            'data-type' => $ref->type,
            'data-id' => (string) $ref->id,
            'data-profile' => (string) $ref->profile,
            'data-clang' => (string) $ref->clang,
            'data-check' => (string) json_encode(CheckApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
            'data-keyword' => (string) json_encode(KeywordApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
            'data-auto' => $stale ? '1' : '0',
            'data-text-loading' => rex_i18n::rawMsg('seo_audit_panel_loading'),
            'data-text-updated' => rex_i18n::rawMsg('seo_audit_panel_updated'),
            'data-text-failed' => rex_i18n::rawMsg('seo_audit_js_failed'),
            'data-text-failed-network' => rex_i18n::rawMsg('seo_audit_js_failed_network'),
            'data-text-retry' => rex_i18n::rawMsg('seo_audit_recheck'),
            'data-text-newer' => rex_i18n::rawMsg('seo_audit_panel_newer'),
            'data-text-apply' => rex_i18n::rawMsg('seo_audit_panel_apply'),
            'data-text-copied' => rex_i18n::rawMsg('seo_audit_draft_copied'),
        ];
        $html = '<div';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . rex_escape($value, 'html_attr') . '"';
        }

        return $html . '>'
            . '<p class="seo-audit__status" role="status" aria-live="polite"></p>'
            . '<div class="seo-audit__body">' . $body . '</div>'
            . '</div>';
    }

    /**
     * Fehlt das Ergebnis, ist die Seite vorgemerkt oder hat sich der Artikel seit der Prüfung geändert?
     *
     * @param array<string, mixed>|null $row
     */
    public static function isStale(PageRef $ref, ?array $row): bool
    {
        return $row === null
            || (int) ($row['queued'] ?? 0) === 1
            || !PageRepository::isCurrent($row)
            || (string) ($row['fingerprint'] ?? '') !== self::fingerprint($ref);
    }

    /** Stand der Seite je Typ. */
    public static function fingerprint(PageRef $ref): string
    {
        return $ref->type === PageRef::TYPE_URL
            ? Fingerprint::forUrl($ref->profile, $ref->id, $ref->clang)
            : Fingerprint::forArticle($ref->id, $ref->clang);
    }

    /**
     * Gespeicherte Zeile mit Status ok und Befunden, die sich auch veraltet noch zeigen lässt.
     *
     * @param array<string, mixed>|null $row
     */
    private static function hasStoredResult(?array $row): bool
    {
        if ($row === null || (string) ($row['state'] ?? '') !== 'ok') {
            return false;
        }
        $findings = json_decode((string) ($row['findings'] ?? '[]'), true);

        return is_array($findings) && $findings !== [];
    }

    /**
     * Keywords der Projektliste für die Vorschläge am Fokus-Keyword-Feld.
     * Fehlt die Tabelle (Addon noch nicht neu installiert), gibt es keine Vorschläge.
     *
     * @return list<string>
     */
    private static function keywordSuggestions(int $clang): array
    {
        try {
            return array_map(static fn (array $k): string => $k['keyword'], (new KeywordRepository())->all($clang));
        } catch (Throwable $e) {
            rex_logger::logException($e);

            return [];
        }
    }

    /** Referenz auf den Artikel; null, wenn es ihn in dieser Sprache nicht gibt. */
    public static function articleRef(int $id, int $clang): ?PageRef
    {
        if ($id <= 0 || $clang <= 0) {
            return null;
        }
        $article = rex_article::get($id, $clang);

        return $article !== null ? new PageRef(PageSource::TYPE_ARTICLE, $id, $clang, (string) $article->getName()) : null;
    }

    /**
     * HTML des Panels (ohne Rahmen) zu einer gespeicherten Zeile. Mit $stale steht oben der
     * Hinweis, dass die Angaben veraltet sind und neu geprüft wird.
     *
     * @param array<string, mixed>|null $row
     */
    public static function panel(PageRef $ref, ?array $row, bool $stale = false): string
    {
        $row ??= [];
        $state = (string) ($row['state'] ?? 'ok');
        $fragment = new rex_fragment();
        $fragment->setVar('state', $state, false);
        $fragment->setVar('keyword', (string) ($row['focus_keyword'] ?? ''), false);
        $fragment->setVar('synonyms', implode(', ', PageRepository::synonyms($row)), false);
        $fragment->setVar('clang', $ref->clang, false);
        // Ohne Bearbeitungsrecht (url-Seite, nur Leserecht auf die Tabelle) gäbe das Speichern 403: Werte nur anzeigen.
        $fragment->setVar('canEdit', PageRefRequest::mayEdit($ref), false);
        $fragment->setVar('keywordSuggestions', self::keywordSuggestions($ref->clang), false);
        $fragment->setVar('checkedAgo', self::ago((string) ($row['checked_at'] ?? '')), false);
        $fragment->setVar('checkedAt', (string) ($row['checked_at'] ?? ''), false);

        if ($state !== 'ok') {
            $reason = (string) ($row['state_reason'] ?? '');
            if ($state === 'redirect') {
                // Der Hinweis nennt das Ziel selbst; eine eigene Überschrift braucht es nicht.
                $fragment->setVar('stateTitle', '', false);
                $fragment->setVar('stateReason', Messages::redirectInfo($reason, $ref), false);
            } else {
                $fragment->setVar('stateTitle', rex_i18n::rawMsg('seo_audit_state_unreachable'), false);
                $fragment->setVar('stateReason', Messages::reason($reason), false);
            }

            return $fragment->parse('seo_audit/panel.php');
        }

        $score = isset($row['score']) ? (int) $row['score'] : null;
        $entries = PanelEntries::forRow($ref, $row);
        $fragment->setVar('score', $score, false);
        $fragment->setVar('band', Display::band($score), false);
        $fragment->setVar('ring', Display::ring($score, 84), false);
        $fragment->setVar('areas', self::areas($row), false);
        $fragment->setVar('groups', $entries['groups'], false);
        $fragment->setVar('blockerNote', $entries['blockerNote'], false);
        $fragment->setVar('offlineNote', $entries['offlineNote'], false);
        $checkedOn = self::checkedOn((string) ($row['checked_at'] ?? ''));
        // Mit JS prüft die Seitenleiste gleich neu; ohne JS bleibt es beim alten Stand.
        $fragment->setVar('staleNote', $stale ? rex_i18n::rawMsg('seo_audit_stale_note', $checkedOn) : null, false);
        $fragment->setVar('staleNoteNoscript', $stale ? rex_i18n::rawMsg('seo_audit_stale_note_noscript', $checkedOn) : null, false);
        $fragment->setVar('snippet', self::snippet($ref, $row), false);

        return $fragment->parse('seo_audit/panel.php');
    }

    /**
     * Bereichszeilen SEO, Lesbarkeit, GEO. Zahlen und Zählung gibt es nur aus der aktuellen Rechnung;
     * ohne Zahl steht „–“. Bei aktueller Rechnung zeigt das Symbol trotzdem die Ampel, auch wenn zu
     * wenige Prüfungen für eine Zahl zählten; bei alter Rechnung ist es grau.
     *
     * @param array<string, mixed> $row
     * @return list<array{key: string, name: string, score: ?int, color: string, status: string, counted: ?int, total: ?int}>
     */
    private static function areas(array $row): array
    {
        $current = PageRepository::isCurrent($row);
        $counts = $current ? self::areaCounts($row) : null;
        $areas = [];
        foreach (['seo', 'readability', 'geo'] as $area) {
            $value = $row['score_' . $area] ?? null;
            $score = $current && $value !== null && $value !== '' ? max(0, min(100, (int) $value)) : null;
            $light = (string) ($row['light_' . $area] ?? '');
            $color = $current && in_array($light, ['red', 'yellow', 'green'], true) ? $light : 'grey';
            $areas[] = [
                'key' => $area,
                'name' => rex_i18n::rawMsg('seo_audit_light_' . $area),
                'score' => $score,
                'color' => $color,
                'status' => rex_i18n::rawMsg('seo_audit_area_status_' . $color),
                'counted' => $counts[$area]['counted'] ?? null,
                'total' => $counts[$area]['total'] ?? null,
            ];
        }

        return $areas;
    }

    /**
     * Gezählte und mögliche Prüfungen je Bereich aus den gespeicherten Ergebnissen; null, wenn die
     * Zeile keine hat.
     *
     * @param array<string, mixed> $row
     * @return array<string, array{counted: int, total: int}>|null
     */
    private static function areaCounts(array $row): ?array
    {
        $json = $row['outcomes'] ?? null;
        $data = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        if (!is_array($data) || $data === []) {
            return null;
        }
        $outcomes = [];
        foreach ($data as $id => $item) {
            if (is_array($item)) {
                $impact = CheckImpact::fromArray(['checkId' => (string) $id] + $item);
                $outcomes[] = new CheckOutcome($impact->checkId, $impact->group, $impact->weight, $impact->worst);
            }
        }

        return Scorer::areaCounts($outcomes);
    }

    /** Datum der Prüfung für den Stand-Hinweis. */
    private static function checkedOn(string $checkedAt): string
    {
        $time = $checkedAt !== '' ? strtotime($checkedAt) : false;

        if ($time === false) {
            return '–';
        }
        // Datum und Uhrzeit nach der Sprache des Backends; ohne die intl-Erweiterung die Formatierung des Cores.
        $text = class_exists(\IntlDateFormatter::class)
            ? rex_formatter::intlDateTime($time, [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT])
            : rex_formatter::strftime($time, 'datetime');

        return $text !== '' ? $text : '–';
    }

    /**
     * @param array<string, mixed> $row
     * @return array{title: string, url: string, description: string, hasTitle: bool, hasDescription: bool}
     */
    private static function snippet(PageRef $ref, array $row): array
    {
        $thresholds = Settings::thresholds();
        $title = self::collapse((string) ($row['title'] ?? ''));
        $description = self::collapse((string) ($row['description'] ?? ''));

        return [
            'title' => self::truncate($title, $thresholds->titleMaxPx, PixelWidth::title(...)),
            'url' => self::displayUrl($ref),
            'description' => self::truncate($description, $thresholds->descMaxPx, PixelWidth::description(...)),
            'hasTitle' => $title !== '',
            'hasDescription' => $description !== '',
        ];
    }

    private static function collapse(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    /** Kürzt wie Google bei der Pixelgrenze und hängt „…“ an. */
    private static function truncate(string $s, int $maxPx, callable $width): string
    {
        if ($s === '' || $width($s) <= $maxPx) {
            return $s;
        }
        $lo = 0;
        $hi = mb_strlen($s);
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if ($width(rtrim(mb_substr($s, 0, $mid)) . '…') <= $maxPx) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }

        return rtrim(mb_substr($s, 0, $lo)) . '…';
    }

    /** Adresse im Stil der Suchergebnisse: Host › Pfad › Pfad. */
    public static function displayUrl(PageRef $ref): string
    {
        if ($ref->type === PageRef::TYPE_URL) {
            // Host und Pfad der url-Zeile (nach einem Dump-Import gilt die Adresse der Herkunftsumgebung, nur zur Anzeige).
            $location = UrlPageSource::locate($ref);
            if ($location === null) {
                return '';
            }
            $parts = ['host' => $location['host'], 'path' => (string) parse_url($location['path'], PHP_URL_PATH)];
        } else {
            try {
                $url = (string) rex_yrewrite::getFullUrlByArticleId($ref->id, $ref->clang);
            } catch (Throwable) {
                return '';
            }
            $parts = parse_url($url);
        }
        if (!is_array($parts) || !isset($parts['host'])) {
            return '';
        }
        $segments = array_filter(explode('/', (string) ($parts['path'] ?? '')), static fn (string $s): bool => $s !== '');

        return implode(' › ', [$parts['host'], ...array_map('rawurldecode', $segments)]);
    }

    public static function ago(string $checkedAt): string
    {
        $time = $checkedAt !== '' ? strtotime($checkedAt) : false;
        if ($time === false) {
            return '';
        }
        $seconds = max(0, time() - $time);
        if ($seconds < 60) {
            return rex_i18n::rawMsg('seo_audit_ago_now');
        }
        if ($seconds < 3600) {
            return rex_i18n::rawMsg('seo_audit_ago_minutes', (string) intdiv($seconds, 60));
        }
        if ($seconds < 86400) {
            return rex_i18n::rawMsg('seo_audit_ago_hours', (string) intdiv($seconds, 3600));
        }

        $days = intdiv($seconds, 86400);

        return rex_i18n::rawMsg(Display::plural($days, 'seo_audit_ago_days'), (string) $days);
    }
}
