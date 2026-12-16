<?php

/**
 * Einstellungen der SEO-Prüfung (nur Admins, siehe package.yml).
 *
 * Schlüssel wie in lib/Redaxo/Settings.php dokumentiert. Das Passwort für die
 * Basic-Auth wird nie ausgegeben; ein leeres Feld lässt es unverändert.
 *
 * @var rex_addon $this
 */

use SeoAudit\Core\Thresholds;
use SeoAudit\Redaxo\AltText\MediaColumns;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\SeocheckupImport;
use SeoAudit\Redaxo\Settings;

$addon = rex_addon::get('seo_audit');
$esc = static fn (mixed $value): string => rex_escape((string) $value);
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);
$csrf = rex_csrf_token::factory('seo_audit_settings');
$messages = '';

// Zusaetzlich zum Recht der Seite (package.yml): Nur Admins duerfen hier etwas tun.
if (!rex::requireUser()->isAdmin()) {
    echo rex_view::error($esc($t('seo_audit_api_forbidden')));

    return;
}

$numbers = [
    'title_min_px' => 'titleMinPx', 'title_max_px' => 'titleMaxPx',
    'desc_min_px' => 'descMinPx', 'desc_max_px' => 'descMaxPx',
    'min_words' => 'minWords', 'density_min' => 'densityMin', 'density_max' => 'densityMax',
];
$readabilityNumbers = [
    'long_sentence_words' => 'longSentenceWords', 'long_sentence_share' => 'longSentenceSharePct',
    'paragraph_max_words' => 'paragraphMaxWords', 'subheading_max_words' => 'subheadingMaxWords',
    'passive_share' => 'passiveSharePct', 'section_min_words' => 'sectionMinWords',
];
$numbers += $readabilityNumbers;
$defaults = new Thresholds();

/** @return list<int> */
$ints = static function (mixed $value): array {
    $out = [];
    foreach (is_array($value) ? $value : [] as $v) {
        if (is_numeric($v) && (int) $v > 0) {
            $out[] = (int) $v;
        }
    }

    return array_values(array_unique($out));
};
$post = static fn (string $name): string => trim((string) rex_post($name, 'string', ''));

// --- Feld „dekorativ“ anlegen -----------------------------------------------
if (rex_post('seo_audit_create_decorative', 'bool', false)) {
    if (!$csrf->isValid()) {
        $messages .= rex_view::error($esc($t('csrf_token_invalid')));
    } elseif (Settings::string('alt_source') !== 'med_alt' || MediaColumns::has('med_alt_decorative')) {
        $messages .= rex_view::warning($esc($t('seo_audit_settings_decorative_not_needed')));
    } elseif (!rex_addon::get('metainfo')->isAvailable()) {
        $messages .= rex_view::error($esc($t('seo_audit_settings_decorative_failed', $t('seo_audit_settings_decorative_no_metainfo'))));
    } else {
        // rex_metainfo_add_field() liegt in functions/function_metainfo.php des Addons.
        require_once rex_path::addon('metainfo', 'functions/function_metainfo.php');
        $result = rex_metainfo_add_field(
            $t('seo_audit_settings_decorative_label'),
            'med_alt_decorative',
            0,
            '',
            rex_metainfo_table_manager::FIELD_CHECKBOX,
            '',
            '1:' . $t('seo_audit_settings_decorative_option'),
        );
        $messages .= $result === true
            ? rex_view::success($esc($t('seo_audit_settings_decorative_done')))
            : rex_view::error($esc($t('seo_audit_settings_decorative_failed', is_string($result) ? $result : '')));
    }
}

// --- Prüfschlüssel neu erzeugen ---------------------------------------------
if (rex_post('seo_audit_regenerate_secret', 'bool', false)) {
    if (!$csrf->isValid()) {
        $messages .= rex_view::error($esc($t('csrf_token_invalid')));
    } else {
        \SeoAudit\Redaxo\AuditRequest::secret(true);
        $messages .= rex_view::success($esc($t('seo_audit_settings_secret_done')));
    }
}

// --- Nächtlichen Lauf anlegen (Cronjob) --------------------------------------
$cronAvailable = rex_addon::get('cronjob')->isAvailable();
$cronClass = \SeoAudit\Redaxo\AuditCronjob::class;
$cronTable = rex::getTable('cronjob');
if ($cronAvailable && rex_post('seo_audit_create_cronjob', 'bool', false)) {
    if (!$csrf->isValid()) {
        $messages .= rex_view::error($esc($t('csrf_token_invalid')));
    } elseif (rex_sql::factory()->getArray('SELECT id FROM ' . $cronTable . ' WHERE type = ? LIMIT 1', [$cronClass]) !== []) {
        $messages .= rex_view::warning($esc($t('seo_audit_settings_cron_exists')));
    } else {
        $interval = '{"minutes":[0],"hours":[3],"days":"all","weekdays":"all","months":"all"}';
        try {
            $sql = rex_sql::factory();
            $sql->setTable($cronTable);
            $sql->setValue('name', $t('seo_audit_cronjob_name'));
            $sql->setValue('description', '');
            $sql->setValue('type', $cronClass);
            $sql->setValue('parameters', json_encode([rex_string::normalize($cronClass) . '_max_seconds' => '300']));
            $sql->setValue('interval', $interval);
            $sql->setValue('nexttime', null);
            $sql->setValue('environment', '|backend|script|');
            $sql->setValue('execution_moment', 0);
            $sql->setValue('execution_start', '0000-00-00 00:00:00');
            $sql->setValue('status', 1);
            $sql->addGlobalCreateFields();
            $sql->addGlobalUpdateFields();
            $sql->insert();
            rex_cronjob_manager_sql::factory()->setNextTime((int) $sql->getLastId(), $interval);
            $messages .= rex_view::success($esc($t('seo_audit_settings_cron_created')));
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $messages .= rex_view::error($esc($t('seo_audit_settings_cron_failed')));
        }
    }
}

// --- Übernahme aus SEO-CheckUp ----------------------------------------------
$importAvailable = SeocheckupImport::available();
$importDone = false;
if ($importAvailable && rex_post('seo_audit_import_seocheckup', 'bool', false)) {
    if (!$csrf->isValid()) {
        $messages .= rex_view::error($esc($t('csrf_token_invalid')));
    } else {
        try {
            $result = SeocheckupImport::run();
            $importDone = true;
            $messages .= rex_view::success($esc($t('seo_audit_settings_import_done', (string) $result['imported'], (string) $result['skippedExisting'], (string) $result['skippedEmpty'])));
            if ($result['skippedUnknownUrl'] > 0) {
                $messages .= rex_view::warning($esc($t('seo_audit_settings_import_urls_skipped', (string) $result['skippedUnknownUrl'])));
            }
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $messages .= rex_view::error($esc($t('seo_audit_settings_import_failed')));
        }
    }
}

// --- Speichern ---------------------------------------------------------------
$errors = [];
if (rex_post('seo_audit_save', 'bool', false)) {
    if (!$csrf->isValid()) {
        $errors[] = $t('csrf_token_invalid');
    } else {
        $values = [];

        // Grenzwerte: leer = Standard.
        foreach ($numbers as $key => $property) {
            $raw = str_replace(',', '.', $post($key));
            if ($raw === '') {
                $values[$key] = null;
            } elseif (!is_numeric($raw) || (float) $raw <= 0) {
                $errors[] = $t('seo_audit_settings_err_number', $t('seo_audit_settings_' . $key));
            } else {
                $values[$key] = str_starts_with($key, 'density') ? (float) $raw : (int) $raw;
                if (in_array($key, ['long_sentence_share', 'passive_share'], true) && $values[$key] > 100) {
                    $errors[] = $t('seo_audit_settings_err_percent', $t('seo_audit_settings_' . $key));
                }
            }
        }
        $effective = static fn (string $key, int|float $default): int|float => $values[$key] ?? $default;
        if ($effective('title_min_px', $defaults->titleMinPx) >= $effective('title_max_px', $defaults->titleMaxPx)
            || $effective('desc_min_px', $defaults->descMinPx) >= $effective('desc_max_px', $defaults->descMaxPx)
            || $effective('density_min', $defaults->densityMin) >= $effective('density_max', $defaults->densityMax)) {
            $errors[] = $t('seo_audit_settings_err_range');
        }

        $values['restricted_categories'] = $ints(rex_post('restricted_categories', 'array', []));
        $values['length_exempt_categories'] = $ints(rex_post('length_exempt_categories', 'array', []));
        $values['length_exempt_templates'] = $ints(rex_post('length_exempt_templates', 'array', []));
        // Linkliste-Widget: versteckte Komma-Liste.
        $values['offline_link_targets'] = $ints(explode(',', $post('offline_link_targets')));
        $values['main_selector'] = $post('main_selector');

        // base_urls: "domain = url"; ungültige Zeilen verhindern das Speichern.
        $baseLines = [];
        foreach (preg_split('/\R/', (string) rex_post('base_urls', 'string', '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode('=', $line, 2);
            $domain = count($parts) === 2 ? Settings::authority($parts[0]) : null;
            $origin = count($parts) === 2 ? Settings::origin($parts[1]) : null;
            if ($domain === null || $origin === null) {
                $errors[] = $t('seo_audit_settings_err_base_url', $line);
            } else {
                $baseLines[] = $domain . ' = ' . $origin;
            }
        }
        $values['base_urls'] = implode("\n", $baseLines);

        $hostLines = [];
        foreach (preg_split('/\R/', (string) rex_post('own_hosts', 'string', '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $host = Settings::host($line);
            if ($host === null) {
                $errors[] = $t('seo_audit_settings_err_host', $line);
            } else {
                $hostLines[] = $host;
            }
        }
        $values['own_hosts'] = implode("\n", array_values(array_unique($hostLines)));

        $altSource = $post('alt_source');
        $values['alt_source'] = in_array($altSource, ['media_srcset', 'med_alt', 'custom'], true) ? $altSource : '';
        foreach (['alt_field', 'alt_decorative_field'] as $key) {
            $name = $post($key);
            if ($name !== '' && 1 !== preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                $errors[] = $t('seo_audit_settings_err_field', $name);
            }
            $values[$key] = $name;
        }

        // Pause: leer = Standard, 0 = keine.
        $pause = $post('request_pause');
        if ($pause === '') {
            $values['request_pause'] = null;
        } elseif (!ctype_digit($pause) || (int) $pause > Settings::PAUSE_MAX) {
            $errors[] = $t('seo_audit_settings_err_pause', $t('seo_audit_settings_request_pause'), (string) Settings::PAUSE_MAX);
        } else {
            $values['request_pause'] = (int) $pause;
        }

        $newPassword = (string) rex_post('basic_auth_password', 'string', '');
        if ($newPassword !== '' && rex_post('basic_auth_password_remove', 'bool', false)) {
            $errors[] = $t('seo_audit_settings_err_password_both');
        }

        $values['basic_auth_user'] = $post('basic_auth_user');
        $values['ssl_verify'] = rex_post('ssl_skip', 'bool', false) ? 0 : 1;
        $values['structure_column'] = rex_post('structure_column', 'bool', false) ? 1 : 0;

        if ($errors === []) {
            foreach ($values as $key => $value) {
                if ($value === null) {
                    $addon->removeConfig($key);
                } else {
                    $addon->setConfig($key, $value);
                }
            }
            // Passwort: leer ändert nichts, es sei denn, „entfernen“ ist angehakt.
            $password = (string) rex_post('basic_auth_password', 'string', '');
            if (rex_post('basic_auth_password_remove', 'bool', false)) {
                $addon->setConfig('basic_auth_password', '');
            } elseif ($password !== '') {
                $addon->setConfig('basic_auth_password', $password);
            }
            $messages .= rex_view::success($esc($t('seo_audit_settings_saved')));
        }
    }
    if ($errors !== [] && (string) rex_post('basic_auth_password', 'string', '') !== '') {
        $errors[] = $t('seo_audit_settings_err_password_lost');
    }
    foreach ($errors as $error) {
        $messages .= rex_view::error($esc($error));
    }
}

// --- Formular ---------------------------------------------------------------
$hasPost = $errors !== [];
$value = static function (string $key, string $default = '') use ($hasPost): string {
    if ($hasPost && null !== rex_post($key, 'string', null)) {
        return (string) rex_post($key, 'string', '');
    }

    return $default;
};
$config = static fn (string $key): string => is_scalar($addon->getConfig($key)) ? (string) $addon->getConfig($key) : '';

$field = static function (string $id, string $label, string $control, string $hint = '') use ($esc): string {
    return '<dl class="rex-form-group form-group"><dt><label for="' . $id . '">' . $esc($label) . '</label></dt><dd>' . $control
        . ($hint !== '' ? '<p class="help-block" id="' . $id . '-hint">' . $esc($hint) . '</p>' : '') . '</dd></dl>';
};
$describedBy = static fn (string $id, string $hint): string => $hint !== '' ? ' aria-describedby="' . $id . '-hint"' : '';

$text = static function (string $name, string $label, string $current, string $hint = '', string $placeholder = '', string $type = 'text', string $extra = '') use ($field, $esc, $describedBy): string {
    $id = 'seo-audit-' . str_replace('_', '-', $name);

    return $field($id, $label, '<input class="form-control" type="' . $type . '" id="' . $id . '" name="' . $name . '" value="' . $esc($current) . '"'
        . ($placeholder !== '' ? ' placeholder="' . $esc($placeholder) . '"' : '') . $describedBy($id, $hint) . $extra . '>', $hint);
};
$textarea = static function (string $name, string $label, string $current, string $hint = '') use ($field, $esc, $describedBy): string {
    $id = 'seo-audit-' . str_replace('_', '-', $name);

    return $field($id, $label, '<textarea class="form-control" rows="4" id="' . $id . '" name="' . $name . '"' . $describedBy($id, $hint) . '>' . $esc($current) . '</textarea>', $hint);
};
$multi = static function (string $name, string $label, array $options, array $selected, string $hint = '') use ($field, $esc, $describedBy): string {
    $id = 'seo-audit-' . str_replace('_', '-', $name);
    $html = '<select class="form-control" multiple size="8" id="' . $id . '" name="' . $name . '[]"' . $describedBy($id, $hint) . '>';
    foreach ($options as $option) {
        $html .= '<option value="' . (int) $option['id'] . '"' . (in_array((int) $option['id'], $selected, true) ? ' selected' : '') . '>' . $esc($option['label']) . '</option>';
    }

    return $field($id, $label, $html . '</select>', $hint);
};

$selectedIds = static function (string $key) use ($hasPost, $ints): array {
    return $hasPost ? $ints(rex_post($key, 'array', [])) : Settings::idList($key);
};

$categories = Overview::categories();
$templates = [];
foreach (rex_sql::factory()->getArray('SELECT id, name FROM ' . rex::getTable('template') . ' ORDER BY name') as $template) {
    $templates[] = ['id' => (int) $template['id'], 'label' => (string) $template['name']];
}

$hasPassword = '' !== (string) $addon->getConfig('basic_auth_password', '');
$altSource = $value('alt_source', Settings::string('alt_source'));
$content = '<form action="' . $esc(rex_url::currentBackendPage([], false)) . '" method="post" class="seo-audit-settings">' . $csrf->getHiddenField();

// Grenzwerte
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_thresholds')) . '</legend>';
foreach (array_diff_key($numbers, $readabilityNumbers) as $key => $property) {
    $default = (string) $defaults->$property;
    $content .= $text($key, $t('seo_audit_settings_' . $key), $value($key, $config($key)), $t('seo_audit_settings_' . $key . '_hint', $default), $default, 'text', ' inputmode="decimal"');
}
$content .= '</fieldset>';

// Lesbarkeit
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_readability')) . '</legend>';
foreach ($readabilityNumbers as $key => $property) {
    $default = (string) $defaults->$property;
    $content .= $text($key, $t('seo_audit_settings_' . $key), $value($key, $config($key)), $t('seo_audit_settings_' . $key . '_hint', $default), $default, 'text', ' inputmode="numeric"');
}
$content .= '</fieldset>';

// Bereiche
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_scope')) . '</legend>';
$content .= $multi('restricted_categories', $t('seo_audit_settings_restricted_categories'), $categories, $selectedIds('restricted_categories'), $t('seo_audit_settings_restricted_categories_hint'));
$content .= $multi('length_exempt_categories', $t('seo_audit_settings_length_exempt_categories'), $categories, $selectedIds('length_exempt_categories'), $t('seo_audit_settings_length_exempt_hint'));
$content .= $multi('length_exempt_templates', $t('seo_audit_settings_length_exempt_templates'), $templates, $selectedIds('length_exempt_templates'), $t('seo_audit_settings_length_exempt_hint'));
$offlineIds = $hasPost ? $ints(explode(',', $post('offline_link_targets'))) : Settings::idList('offline_link_targets');
$offlineWidget = str_replace(
    'id="REX_LINKLIST_SELECT_seoaudit_offline"',
    'id="REX_LINKLIST_SELECT_seoaudit_offline" aria-describedby="REX_LINKLIST_SELECT_seoaudit_offline-hint"',
    rex_var_linklist::getWidget('seoaudit_offline', 'offline_link_targets', implode(',', $offlineIds)),
);
$content .= $field('REX_LINKLIST_SELECT_seoaudit_offline', $t('seo_audit_settings_offline_link_targets'), $offlineWidget, $t('seo_audit_settings_offline_link_targets_hint'));
$content .= $text('main_selector', $t('seo_audit_settings_main_selector'), $value('main_selector', Settings::string('main_selector')), $t('seo_audit_settings_main_selector_hint'), 'main');
$content .= '</fieldset>';

// Adressen
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_addresses')) . '</legend>';
$content .= $textarea('base_urls', $t('seo_audit_settings_base_urls'), $value('base_urls', implode("\n", array_map(static fn (string $d, string $u): string => $d . ' = ' . $u, array_keys(Settings::baseUrls()), Settings::baseUrls()))), $t('seo_audit_settings_base_urls_hint'));
$content .= $textarea('own_hosts', $t('seo_audit_settings_own_hosts'), $value('own_hosts', implode("\n", Settings::ownHosts())), $t('seo_audit_settings_own_hosts_hint'));
$content .= '</fieldset>';

// Alt-Texte
$options = ['' => 'seo_audit_settings_alt_auto', 'media_srcset' => 'seo_audit_settings_alt_media_srcset', 'med_alt' => 'seo_audit_settings_alt_med_alt', 'custom' => 'seo_audit_settings_alt_custom'];
$select = '<select class="form-control" id="seo-audit-alt-source" name="alt_source" aria-describedby="seo-audit-alt-source-hint">';
foreach ($options as $key => $label) {
    $select .= '<option value="' . $esc($key) . '"' . ($altSource === (string) $key ? ' selected' : '') . '>' . $esc($t($label)) . '</option>';
}
$select .= '</select>';
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_alt')) . '</legend>';
$content .= $field('seo-audit-alt-source', $t('seo_audit_settings_alt_source'), $select, $t('seo_audit_settings_alt_source_hint'));
$content .= $text('alt_field', $t('seo_audit_settings_alt_field'), $value('alt_field', Settings::string('alt_field')), $t('seo_audit_settings_alt_field_hint'));
$content .= $text('alt_decorative_field', $t('seo_audit_settings_alt_decorative_field'), $value('alt_decorative_field', Settings::string('alt_decorative_field')), $t('seo_audit_settings_alt_decorative_field_hint'));
$content .= '</fieldset>';

// Zugang
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_access')) . '</legend>';
$content .= $text('basic_auth_user', $t('seo_audit_settings_basic_auth_user'), $value('basic_auth_user', Settings::string('basic_auth_user')), $t('seo_audit_settings_basic_auth_hint'), '', 'text', ' autocomplete="off"');
$passwordHint = $hasPassword ? $t('seo_audit_settings_password_saved') : $t('seo_audit_settings_password_none');
$content .= $field('seo-audit-basic-auth-password', $t('seo_audit_settings_basic_auth_password'),
    '<input class="form-control" type="password" id="seo-audit-basic-auth-password" name="basic_auth_password" value="" autocomplete="new-password" aria-describedby="seo-audit-basic-auth-password-hint">',
    $passwordHint);
if ($hasPassword) {
    $content .= '<div class="checkbox"><label><input type="checkbox" name="basic_auth_password_remove" value="1"> ' . $esc($t('seo_audit_settings_password_remove')) . '</label></div>';
}
$skipSsl = $hasPost ? rex_post('ssl_skip', 'bool', false) : !in_array($addon->getConfig('ssl_verify', true), [true, 1, '1', 'true'], true);
$content .= '<div class="checkbox"><label><input type="checkbox" name="ssl_skip" value="1"' . ($skipSsl ? ' checked' : '') . ' aria-describedby="seo-audit-ssl-hint"> ' . $esc($t('seo_audit_settings_ssl_skip')) . '</label>'
    . '<p class="help-block" id="seo-audit-ssl-hint">' . $esc($t('seo_audit_settings_ssl_hint')) . '</p></div>';
$content .= '</fieldset>';

// Serverlast
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_load')) . '</legend>'
    . $text('request_pause', $t('seo_audit_settings_request_pause'), $value('request_pause', $config('request_pause')), $t('seo_audit_settings_request_pause_hint', (string) Settings::PAUSE_DEFAULT), (string) Settings::PAUSE_DEFAULT, 'text', ' inputmode="numeric"')
    . '</fieldset>';

// Strukturverwaltung
$structureColumn = $hasPost ? rex_post('structure_column', 'bool', false) : Settings::structureColumn();
$content .= '<fieldset><legend>' . $esc($t('seo_audit_settings_structure')) . '</legend>';
$content .= '<div class="checkbox"><label><input type="checkbox" name="structure_column" value="1"' . ($structureColumn ? ' checked' : '') . ' aria-describedby="seo-audit-structure-hint"> ' . $esc($t('seo_audit_settings_structure_column')) . '</label>'
    . '<p class="help-block" id="seo-audit-structure-hint">' . $esc($t('seo_audit_settings_structure_hint')) . '</p></div>';
$content .= '</fieldset>';

$content .= '<p><button type="submit" class="btn btn-save rex-form-aligned" name="seo_audit_save" value="1">' . $esc($t('seo_audit_settings_save')) . '</button></p></form>';

// Zugang, zweiter Teil: eigenes Formular, weil Formulare sich nicht verschachteln lassen.
$content .= '<form action="' . $esc(rex_url::currentBackendPage([], false)) . '" method="post" class="seo-audit-settings seo-audit-settings--secret">' . $csrf->getHiddenField()
    . '<p class="help-block" id="seo-audit-secret-hint">' . $esc($t('seo_audit_settings_secret_hint')) . '</p>'
    . '<p><button type="submit" class="btn btn-default" name="seo_audit_regenerate_secret" value="1" aria-describedby="seo-audit-secret-hint">' . $esc($t('seo_audit_settings_secret_regenerate')) . '</button></p></form>';

// Nächtlicher Lauf: nur mit Cronjob-Addon. Eigenes Formular, eigenes Token.
if ($cronAvailable) {
    $job = rex_sql::factory()->getArray('SELECT name, status, nexttime FROM ' . $cronTable . ' WHERE type = ? ORDER BY id LIMIT 1', [$cronClass])[0] ?? null;
    $content .= '<fieldset class="seo-audit-settings seo-audit-settings--cron"><legend>' . $esc($t('seo_audit_settings_cron')) . '</legend>'
        . '<p class="help-block">' . $esc($t('seo_audit_settings_cron_hint')) . '</p>';
    if ($job === null) {
        $content .= '<p>' . $esc($t('seo_audit_settings_cron_none')) . '</p>'
            . '<form action="' . $esc(rex_url::currentBackendPage([], false)) . '" method="post">' . $csrf->getHiddenField()
            . '<p><button type="submit" class="btn btn-default" name="seo_audit_create_cronjob" value="1">' . $esc($t('seo_audit_settings_cron_create')) . '</button></p></form>';
    } else {
        $next = (string) $job['nexttime'] !== '' ? rex_formatter::intlDateTime(strtotime((string) $job['nexttime']), [IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]) : $t('seo_audit_settings_cron_never');
        $content .= '<p>' . $esc($t('seo_audit_settings_cron_state', (string) $job['name'], $t((int) $job['status'] === 1 ? 'seo_audit_settings_cron_active' : 'seo_audit_settings_cron_inactive'), $next)) . '</p>';
    }
    $content .= '</fieldset>';
}

// Eigenes Formular mit eigenem Token: Enter in einem Textfeld oben darf das Feld nicht anlegen.
if (Settings::string('alt_source') === 'med_alt' && !MediaColumns::has('med_alt_decorative')) {
    $content .= '<form action="' . $esc(rex_url::currentBackendPage([], false)) . '" method="post" class="seo-audit-settings seo-audit-settings--decorative">' . $csrf->getHiddenField()
        . '<p class="help-block">' . $esc($t('seo_audit_settings_decorative_missing')) . '</p>'
        . '<p><button type="submit" class="btn btn-default" name="seo_audit_create_decorative" value="1">' . $esc($t('seo_audit_settings_decorative_create')) . '</button></p></form>';
}

// Übernahme aus SEO-CheckUp: nur, solange dessen Spalte existiert. Eigenes Formular, eigenes Token.
if ($importAvailable) {
    $content .= '<fieldset class="seo-audit-settings seo-audit-settings--import"><legend>' . $esc($t('seo_audit_settings_import')) . '</legend>'
        . '<p class="help-block" id="seo-audit-import-hint">' . $esc($t('seo_audit_settings_import_hint')) . '</p>';
    if ($importDone) {
        $content .= '<p>' . $esc($t('seo_audit_settings_import_uninstall')) . '</p>';
    } else {
        $count = count(SeocheckupImport::candidates());
        $content .= '<p>' . $esc($t('seo_audit_settings_import_count', (string) $count)) . '</p>'
            . '<form action="' . $esc(rex_url::currentBackendPage([], false)) . '" method="post">' . $csrf->getHiddenField()
            . '<p><button type="submit" class="btn btn-default" name="seo_audit_import_seocheckup" value="1" aria-describedby="seo-audit-import-hint">' . $esc($t('seo_audit_settings_import_button')) . '</button></p></form>';
    }
    $content .= '</fieldset>';
}

$fragment = new rex_fragment();
$fragment->setVar('title', $t('seo_audit_settings'), false);
$fragment->setVar('body', $content, false);
echo $messages . $fragment->parse('core/page/section.php');
