<?php

/**
 * Übersicht (Startseite): was zu prüfen ist, Stand der Website, wichtigste Aufgaben, letzte Prüfung.
 * Vor der Einrichtung sehen Admins nur die Checkliste.
 *
 * @var rex_addon $this
 */

use SeoAudit\Redaxo\BatchBox;
use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\Kpis;
use SeoAudit\Redaxo\Notices;
use SeoAudit\Redaxo\OldAddress;
use SeoAudit\Redaxo\Overview;
use SeoAudit\Redaxo\PageFilter;
use SeoAudit\Redaxo\Setup\Answers;
use SeoAudit\Redaxo\Setup\Checklist;
use SeoAudit\Redaxo\Setup\CronSetup;
use SeoAudit\Redaxo\Setup\View;
use SeoAudit\Redaxo\SiteChecks;
use SeoAudit\Redaxo\StartPage;
use SeoAudit\Redaxo\UnreachableReasons;

$old = OldAddress::target($_GET);
if ($old !== null) {
    rex_response::sendRedirect(rex_url::backendPage($old['page'], $old['params'], false));
}

$isAdmin = rex::requireUser()->isAdmin();
$pending = Answers::pending();
if ($pending && $isAdmin) {
    // Der Komplettlauf erscheint, wenn die Checkliste ihn startet.
    $content = View::form(Checklist::rows(), true) . '<div class="seo-audit-setup-batch" hidden>' . BatchBox::html(true, '', false, false) . '</div>';
} else {
    $rows = Overview::rows(PageFilter::none()->query());
    $first = $rows === [] || max(array_column($rows, 'checkedAt')) === '';
    $batch = BatchBox::html($first, SiteChecks::stored()['checked_at'] ?? '', CronSetup::available() && CronSetup::state() === 'ok', rex_get('start', 'bool', false));
    $content = $pending
        ? '<div class="seo-audit-notice">' . Display::symbol('grey') . '<div><p>' . rex_escape(rex_i18n::rawMsg('seo_audit_setup_not_admin')) . '</p></div></div>'
        : '';
    $content .= Notices::html($isAdmin ? Checklist::warnings() : [], UnreachableReasons::group($rows), Kpis::compute($rows)['missing'] > 0);
    // Vor der ersten Prüfung ist der Knopf das Einzige, was hier weiterhilft.
    $content .= $first ? $batch : StartPage::html($rows) . $batch;
}

$fragment = new rex_fragment();
$fragment->setVar('body', '<div class="seo-audit-overview">' . $content . '</div>', false);
echo $fragment->parse('core/page/section.php');
