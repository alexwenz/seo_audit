<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

use rex_i18n;
use rex_url;
use SeoAudit\Redaxo\Api\SetupApi;
use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\Settings;

/**
 * HTML der Einrichtungs-Checkliste. Verhalten: SeoAuditSetup in seo_audit.js. Den Kasten auf der Übersicht baut Notices.
 *
 * @phpstan-import-type RowData from Row
 */
final class View
{
    private const COLORS = ['ok' => 'green', 'open' => 'yellow', 'problem' => 'red', 'question' => 'grey', 'hint' => 'grey'];

    /**
     * @param list<Row> $rows
     * @param bool      $run  vor der Einrichtung (Übersicht): danach alle Seiten prüfen, „Überspringen“ anbieten
     */
    public static function form(array $rows, bool $run): string
    {
        return '<section class="seo-audit-setup" aria-labelledby="seo-audit-setup-title"' . self::attributes($run) . '>'
            . '<h2 class="seo-audit-setup__title" id="seo-audit-setup-title">' . self::t('seo_audit_setup_title') . '</h2>'
            . '<p>' . self::t($run ? 'seo_audit_setup_intro' : 'seo_audit_setup_intro_settings') . '</p>'
            . '<form method="post" action="' . rex_escape(rex_url::currentBackendPage([], false)) . '">'
            . '<ul class="seo-audit-setup__list">' . self::rows($rows) . '</ul>'
            . '<p class="seo-audit-setup__actions"><button type="submit" class="btn btn-primary">' . self::t($run ? 'seo_audit_setup_run' : 'seo_audit_setup_apply') . '</button>'
            . ($run ? ' <button type="button" class="btn btn-default" data-setup-action="skip">' . self::t('seo_audit_setup_skip') . '</button>' : '')
            . '</p></form><p class="seo-audit-setup__status" role="status"></p></section>';
    }

    /**
     * @param list<Row>             $rows
     * @param array<string, string> $errors Zeilenschlüssel => Klartext
     */
    public static function rows(array $rows, array $errors = []): string
    {
        $html = '';
        foreach ($rows as $row) {
            $html .= self::row($row, $errors[$row->key] ?? '');
            // Bei mehreren Rollen den Fehler nur einmal nennen.
            unset($errors[$row->key]);
        }

        return $html;
    }

    public static function row(Row $row, string $error = ''): string
    {
        $data = $row->data;
        $attributes = ' data-setup-row="' . rex_escape($row->key) . '"';
        if (isset($data['site'])) {
            $attributes .= ' data-site="' . rex_escape($data['site']) . '"';
        }
        if ($data['probe'] ?? false) {
            $attributes .= ' data-probe="1"';
        }

        return '<li class="seo-audit-setup__row" tabindex="-1"' . $attributes . '>' . Display::symbol(self::COLORS[$row->state->value])
            . '<div><p><span class="sr-only">' . self::t('seo_audit_setup_state_' . $row->state->value) . ': </span>' . rex_escape($row->text)
            . ($row->declined ? ' <span class="seo-audit-label">' . self::t('seo_audit_setup_declined') . '</span>' : '') . '</p>'
            . ($error !== '' ? '<p class="seo-audit-setup__error">' . rex_escape($error) . '</p>' : '')
            . self::controls($row) . '</div></li>';
    }

    /**
     * Wo sich der Punkt einer Zeile erledigen lässt.
     *
     * @return array<string, string> Sprachschlüssel => Adresse
     */
    public static function targets(Row $row): array
    {
        $targets = [];
        if ($row->data['system'] ?? false) {
            $targets['seo_audit_setup_system'] = rex_url::backendPage('system/settings', [], false);
        }
        if ($row->data['base_urls'] ?? false) {
            $targets['seo_audit_settings_base_urls'] = rex_url::backendPage('seo_audit/settings', [], false) . '#seo-audit-base-urls';
        }
        if ($row->data['list'] ?? false) {
            $targets['seo_audit_setup_cron_list'] = rex_url::backendPage('cronjob/cronjobs', [], false);
        }
        if ($row->data['settings'] ?? false) {
            $targets['seo_audit_settings_restricted_categories'] = rex_url::backendPage('seo_audit/settings', [], false) . '#seo-audit-restricted-categories';
        }

        return $targets;
    }

    private static function controls(Row $row): string
    {
        $data = $row->data;
        $html = match ($row->key) {
            'site' => self::access($data),
            'cron' => ($data['state'] ?? '') === 'missing' ? self::checkbox('cron', '1', 'seo_audit_setup_cron_create', !$row->declined, $row->text) : '',
            'import' => isset($data['count']) ? self::checkbox('import', '1', 'seo_audit_setup_import_do', !$row->declined, $row->text) : '',
            'role' => self::checkbox('roles[]', (string) ($data['id'] ?? 0), 'seo_audit_setup_role_grant', false, $row->text),
            'protected' => $row->state === State::Question ? self::protected($data) : '',
            default => '',
        };
        if (isset($data['command'])) {
            $html .= '<pre class="seo-audit-setup__command" tabindex="0"><code>' . rex_escape($data['command']) . '</code></pre>';
        }

        $links = [];
        foreach (self::targets($row) as $key => $url) {
            $links[] = self::link($url, $key);
        }
        if (isset($data['ignore']) && ($row->declined || $row->state === State::Problem)) {
            $links[] = self::button($row->declined ? 'unignore' : 'ignore', $data['ignore'], $row->text);
        }

        return $html . ($links !== [] ? '<p class="seo-audit-setup__links">' . implode(' ', $links) . '</p>' : '');
    }

    /**
     * Felder für Zugangsdaten bzw. SSL-Schalter, nur wo sie helfen. Das gespeicherte Passwort steht nie im HTML.
     *
     * @param RowData $data
     */
    private static function access(array $data): string
    {
        $html = '';
        $id = 'seo-audit-setup-' . substr(md5($data['site'] ?? ''), 0, 8);
        if ($data['credentials'] ?? false) {
            // data-setup-shared: Die Angabe gilt für alle Domains, das Skript lässt sie nur in der ersten Zeile stehen.
            $html .= '<div class="seo-audit-setup__fields" data-setup-shared="credentials"><div><label for="' . $id . '-user">' . self::t('seo_audit_settings_basic_auth_user') . '</label>'
                . '<input class="form-control" type="text" id="' . $id . '-user" name="basic_auth_user" value="' . rex_escape(Settings::string('basic_auth_user')) . '" autocomplete="off"></div>'
                . '<div><label for="' . $id . '-password">' . self::t('seo_audit_settings_basic_auth_password') . '</label>'
                . '<input class="form-control" type="password" id="' . $id . '-password" name="basic_auth_password" value="" autocomplete="new-password"></div></div>';
        }
        if ($data['ssl'] ?? false) {
            $checked = in_array(Settings::get('ssl_verify', true), [false, 0, '0', '', 'false'], true);
            $html .= '<div data-setup-shared="ssl"><input type="hidden" name="ssl_offered" value="1"><div class="checkbox"><label><input type="checkbox" name="ssl_skip" value="1"' . ($checked ? ' checked' : '') . ' aria-describedby="' . $id . '-ssl"> '
                . self::t('seo_audit_settings_ssl_skip') . '</label><p class="help-block" id="' . $id . '-ssl">' . self::t('seo_audit_settings_ssl_hint') . '</p></div></div>';
        }
        if (isset($data['backend'])) {
            $html .= '<p>' . self::t('seo_audit_setup_open_server_hint') . ' ' . self::link($data['backend'], 'seo_audit_setup_open_server') . '</p>';
        }

        return $html;
    }

    /** @param RowData $data */
    private static function protected(array $data): string
    {
        $suggested = $data['suggested'] ?? [];
        $singles = $data['singles'] ?? 0;
        $options = '';
        foreach (Overview::categories() as $category) {
            $options .= '<option value="' . $category['id'] . '"' . (in_array($category['id'], $suggested, true) ? ' selected' : '') . '>' . rex_escape($category['label']) . '</option>';
        }
        $radio = static fn (string $value, string $key, bool $checked): string => '<div class="radio"><label><input type="radio" name="protected" value="' . $value . '"' . ($checked ? ' checked' : '') . '> '
            . self::t($key) . '</label></div>';
        $label = self::t('seo_audit_setup_protected_select');

        return '<fieldset><legend class="sr-only">' . self::t('seo_audit_setup_protected_question') . '</legend>'
            // Vor der Auswahl, damit „Nein“ nicht an einzeln geschützten Artikeln vorbei beantwortet wird.
            . ($singles > 0 ? '<p>' . self::t(Display::plural($singles, 'seo_audit_setup_protected_singles'), (string) $singles) . ' ' . self::help() . '</p>' : '')
            . $radio('no', 'seo_audit_setup_protected_no', $suggested === [])
            . $radio('yes', 'seo_audit_setup_protected_yes', $suggested !== [])
            . '<div class="seo-audit-setup__categories"' . ($suggested === [] ? ' hidden' : '') . '><label for="seo-audit-setup-categories">' . $label . '</label>'
            . '<select class="form-control" multiple size="6" id="seo-audit-setup-categories" name="categories[]"' . ($suggested !== [] ? ' required' : '') . ' aria-describedby="seo-audit-setup-categories-hint">' . $options . '</select>'
            . '<p class="help-block" id="seo-audit-setup-categories-hint">' . self::t('seo_audit_setup_protected_hint') . ' ' . self::help() . '</p></div></fieldset>';
    }

    /** Link zum Abschnitt im README, das die Hilfe in der Sprache des Nutzers zeigt. */
    private static function help(): string
    {
        return self::link(rex_url::backendPage('seo_audit/help', [], false) . '#' . (rex_i18n::getLanguage() === 'en' ? 'protected-areas' : 'gesperrte-bereiche'), 'seo_audit_setup_protected_help');
    }

    private static function checkbox(string $name, string $value, string $key, bool $checked, string $context): string
    {
        return '<div class="checkbox"><label><input type="checkbox" name="' . $name . '" value="' . rex_escape($value) . '"' . ($checked ? ' checked' : '') . '> '
            . self::t($key) . '<span class="sr-only">: ' . rex_escape($context) . '</span></label></div>';
    }

    public static function button(string $action, string $key, string $context): string
    {
        return '<button type="button" class="btn btn-default btn-xs" data-setup-action="' . $action . '" data-key="' . rex_escape($key) . '">'
            . self::t('seo_audit_setup_' . $action) . '<span class="sr-only">: ' . rex_escape($context) . '</span></button>';
    }

    private static function link(string $url, string $key): string
    {
        return '<a href="' . rex_escape($url) . '">' . self::t($key) . '</a>';
    }

    /** Attribute für SeoAuditSetup: Adresse, Token und Texte. */
    public static function attributes(bool $run): string
    {
        $attributes = [
            'data-seo-audit-setup' => $run ? 'run' : 'apply',
            // Mit page-Parameter, siehe BatchBox.
            'data-url' => rex_url::backendPage('seo_audit/overview', [], false),
            'data-params' => (string) json_encode(SetupApi::getUrlParams(), JSON_UNESCAPED_SLASHES),
        ];
        foreach (['working', 'done', 'done_run', 'not_reachable', 'partly', 'failed', 'probed_ok', 'probed_problem'] as $text) {
            $attributes['data-text-' . str_replace('_', '-', $text)] = rex_i18n::rawMsg('seo_audit_setup_' . $text);
        }
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . rex_escape($value) . '"';
        }

        return $html;
    }

    /** Text als sicheres HTML. */
    private static function t(string $key, string ...$params): string
    {
        return rex_escape(rex_i18n::rawMsg($key, ...$params));
    }
}
