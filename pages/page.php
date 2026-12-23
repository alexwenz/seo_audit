<?php

/**
 * Detailseite einer Seite (Artikel oder Datensatz-Seite des url-Addons): Kopf mit Titel, Adresse und
 * Link zur Bearbeitung, darunter das Panel „SEO-Prüfung“. Die Seite kommt aus type, id, profile
 * und clang (GET) und muss der Seitenquelle bekannt sein.
 *
 * @var rex_addon $this
 */

use SeoAudit\Core\PageRef;
use SeoAudit\Core\Value;
use SeoAudit\Redaxo\PageRefRequest;
use SeoAudit\Redaxo\Sidebar;
use SeoAudit\Redaxo\UrlPageSource;

$esc = static fn (mixed $value): string => rex_escape(Value::string($value));
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);
$back = '<p class="seo-audit-page__back"><a href="' . $esc(rex_url::backendPage('seo_audit/overview', [], false)) . '">' . $esc($t('seo_audit_page_back')) . '</a></p>';

$ref = PageRefRequest::fromRequest();
if ($ref === null) {
    echo rex_view::error($esc($t('seo_audit_page_not_found'))) . $back;

    return;
}
if (!PageRefRequest::mayView($ref)) {
    echo rex_view::error($esc($t('seo_audit_page_forbidden'))) . $back;

    return;
}

$isUrl = $ref->type === PageRef::TYPE_URL;
$meta = '';
if ($isUrl) {
    $meta .= '<span class="seo-audit-label">' . $esc($t('seo_audit_source_url', UrlPageSource::profileNamespace($ref->profile))) . '</span> ';
}
$address = Sidebar::displayUrl($ref);
if ($address !== '') {
    $meta .= strtr($esc($t('seo_audit_page_address')), ['{0}' => '<span class="seo-audit-page__address">' . $esc($address) . '</span>']);
}
$head = $meta !== '' ? '<p class="seo-audit-page__meta">' . $meta . '</p>' : '';

$editUrl = PageRefRequest::editUrl($ref);
if ($editUrl !== null) {
    $head .= '<p class="seo-audit-page__actions"><a class="btn btn-default" href="' . $esc($editUrl) . '">'
        . $esc($t($isUrl ? 'seo_audit_page_edit_url' : 'seo_audit_page_edit_article')) . '</a></p>';
}
$head .= $back;

// Seitenname als Überschrift der Ebene 2 (unter dem h1 der Backend-Seite), damit sich der Abschnitt per Überschriften ansteuern lässt.
$fragment = new rex_fragment();
$fragment->setVar('title', '<h2 class="seo-audit-page__title">' . $esc($ref->label) . '</h2>', false);
$fragment->setVar('body', '<div class="seo-audit-page">' . $head . '</div>', false);
echo $fragment->parse('core/page/section.php');

$panel = new rex_fragment();
$panel->setVar('title', '<i class="rex-icon fa-search"></i> ' . $esc($t('seo_audit_panel_title')), false);
$panel->setVar('body', Sidebar::container($ref), false);
echo $panel->parse('core/page/section.php');
