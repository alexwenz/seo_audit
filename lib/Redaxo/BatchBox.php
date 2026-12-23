<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;
use rex_url;
use rex_view;
use SeoAudit\Redaxo\Api\BatchApi;
use SeoAudit\Redaxo\Api\SiteApi;

/** Letzter Lauf und Knopf „Alle Seiten prüfen“ mit Fortschritt. Verhalten: SeoAuditBatch in seo_audit.js. */
final class BatchBox
{
    /**
     * @param bool $first noch keine Seite geprüft
     * @param string $lastRun Zeitpunkt des letzten Laufs, nicht der letzten Seite: Schon ein geöffnetes Panel prüft eine. Leer, wenn unbekannt
     * @param bool $nightly der nächtliche Lauf ist eingeschaltet und funktioniert
     * @param bool $focusStart Fokus auf den Knopf setzen (Link von der Keywords-Seite); gestartet wird per Klick
     */
    public static function html(bool $first, string $lastRun, bool $nightly, bool $focusStart): string
    {
        $queued = (new PageRepository())->countQueued();
        $html = '<section class="seo-audit-batch' . ($first ? ' seo-audit-batch--first' : '') . '" id="seo-audit-batch" aria-label="' . self::t('seo_audit_batch_label') . '"';
        foreach (self::attributes($queued, $focusStart) as $name => $value) {
            $html .= ' ' . $name . '="' . rex_escape($value) . '"';
        }
        $html .= '>';
        if ($focusStart) {
            $html .= rex_view::warning(self::t('seo_audit_batch_start_hint') . ' <a href="' . rex_escape(rex_url::backendPage('seo_audit/keywords', [], false)) . '">' . self::t('seo_audit_batch_start_back') . '</a>');
        }
        // „vor 5 Min.“ bringt seinen Punkt schon mit.
        $last = $lastRun === '' ? '' : str_replace('.</time>.', '.</time>', strtr(self::t('seo_audit_batch_checked'), ['{0}' => self::time($lastRun)])) . ' ';
        $intro = $first ? self::t('seo_audit_batch_intro_first') : $last . '<span class="seo-audit-batch__hint">' . self::t($nightly ? 'seo_audit_batch_nightly' : 'seo_audit_batch_intro') . '</span>';

        return $html . '<div class="seo-audit-batch__head"><p class="seo-audit-batch__intro">' . $intro . '</p>'
            . '<p class="seo-audit-batch__actions">'
            . '<button type="button" class="btn ' . ($first ? 'btn-primary' : 'btn-default') . '" data-seo-audit-batch-action="start">' . self::t('seo_audit_batch_start') . '</button> '
            . '<button type="button" class="btn btn-default" data-seo-audit-batch-action="resume"' . ($queued > 0 ? '' : ' hidden') . '>' . self::t('seo_audit_batch_resume', (string) $queued) . '</button> '
            . '<button type="button" class="btn btn-default" data-seo-audit-batch-action="cancel" hidden>' . self::t('seo_audit_batch_cancel') . '</button>'
            . '</p></div>'
            . '<p class="seo-audit-batch__progress" hidden>'
            . '<progress class="seo-audit-batch__bar" id="seo-audit-batch-bar" max="1" value="0" aria-label="' . self::t('seo_audit_batch_progress_label') . '" aria-describedby="seo-audit-batch-label"></progress> '
            . '<span class="seo-audit-batch__label" id="seo-audit-batch-label"></span></p>'
            . '<p class="seo-audit-batch__status" role="status" aria-live="polite"></p>'
            . '<p class="seo-audit-batch__reload" hidden><a href="' . rex_escape(rex_url::backendPage('seo_audit/overview', [], false)) . '">' . self::t('seo_audit_batch_reload') . '</a></p>'
            . '</section>';
    }

    /** Zeitpunkt als <time>, angezeigt als „vor 7 Tagen“. */
    public static function time(string $checkedAt): string
    {
        return '<time datetime="' . rex_escape(str_replace(' ', 'T', $checkedAt)) . '">' . rex_escape(Sidebar::ago($checkedAt)) . '</time>';
    }

    /** @return array<string, string> */
    private static function attributes(int $queued, bool $focusStart): array
    {
        $attributes = [
            'data-seo-audit-batch' => '1',
            // Mit page-Parameter: Ohne ihn leitet der Core bei abgelehnter Anfrage auf die Startseite um, statt 403 zu antworten.
            'data-url' => rex_url::backendPage('seo_audit/overview', [], false),
            'data-batch' => (string) json_encode(BatchApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
            // Der Komplettlauf stößt auch die Prüfung der ganzen Website an.
            'data-site' => (string) json_encode(SiteApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
            'data-queued' => (string) $queued,
            'data-focus-start' => $focusStart ? '1' : '0',
        ];
        $texts = [
            'progress' => 'seo_audit_batch_progress',
            'start' => 'seo_audit_batch_started',
            'done' => 'seo_audit_batch_done',
            'cancelled' => 'seo_audit_batch_cancelled',
            'cancelled-one' => 'seo_audit_batch_cancelled_one',
            'cancelling' => 'seo_audit_batch_cancelling',
            'stalled' => 'seo_audit_batch_stalled',
            'stalled-one' => 'seo_audit_batch_stalled_one',
            'failed' => 'seo_audit_js_failed',
            'failed-network' => 'seo_audit_js_failed_network',
            'resume' => 'seo_audit_batch_resume',
        ];
        foreach ($texts as $name => $key) {
            $attributes['data-text-' . $name] = rex_i18n::rawMsg($key);
        }

        return $attributes;
    }

    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
