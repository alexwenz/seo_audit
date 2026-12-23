<?php

/**
 * Keyword-Liste je Sprache. Lesen: seo_audit[]; Anlegen, Ändern, Löschen:
 * seo_audit[keywords] oder Admin. Jede Änderung ist POST mit CSRF-Token und
 * wird hier serverseitig geprüft, nicht nur durch ausgeblendete Formulare.
 *
 * @var rex_addon $this
 */

use SeoAudit\Core\Value;
use SeoAudit\Redaxo\Coverage;
use SeoAudit\Redaxo\KeywordRepository;

$esc = static fn (mixed $value): string => rex_escape(Value::string($value));
$t = static fn (string $key, string ...$params): string => rex_i18n::rawMsg($key, ...$params);
$user = rex::requireUser();
$canEdit = $user->isAdmin() || $user->hasPerm('seo_audit[keywords]');
$csrf = rex_csrf_token::factory('seo_audit_keywords');
$repository = new KeywordRepository();
$clangPerm = $user->getComplexPerm('clang');
// Nur Sprachen, für die der Benutzer das Recht hat (Admins: alle).
$clangs = array_filter(rex_clang::getAll(), static fn (rex_clang $c): bool => $user->isAdmin() || $clangPerm->hasPerm($c->getId()));
$messages = '';
if ($clangs === []) {
    echo rex_view::error($esc($t('seo_audit_keywords_no_clang')));

    return;
}

$clangId = rex_request('clang', 'int', 0);
if (!isset($clangs[$clangId])) {
    $clangId = array_key_first($clangs);
}
$pageUrl = static fn (array $params = []): string => rex_url::backendPage('seo_audit/keywords', ['clang' => $clangId] + $params, false);

$editId = rex_get('edit', 'int', 0);
$deleteId = rex_get('delete', 'int', 0);
$emptyForm = ['keyword' => '', 'synonyms' => '', 'note' => ''];
$form = $emptyForm;
$formErrors = false;
$flag = rex_get('ok', 'string', '');
if (in_array($flag, ['saved', 'deleted'], true)) {
    $messages .= rex_view::success($esc($t('seo_audit_keywords_' . $flag, mb_substr(trim((string) rex_get('kw', 'string', '')), 0, 191))));
}
$isSave = rex_post('seo_audit_keyword_save', 'bool', false);
$isDelete = rex_post('seo_audit_keyword_delete', 'bool', false);

// --- Schreibende Aktionen: nur POST, Recht, CSRF ------------------------------
if ($isSave || $isDelete) {
    $postId = rex_post('id', 'int', 0);
    if (!$canEdit) {
        $messages .= rex_view::error($esc($t('seo_audit_api_forbidden')));
    } elseif (!$csrf->isValid()) {
        $messages .= rex_view::error($esc($t('csrf_token_invalid')));
    } elseif ($isDelete) {
        $existing = $repository->find($postId);
        if ($existing === null || $existing['clang'] !== $clangId) {
            $messages .= rex_view::error($esc($t('seo_audit_keywords_not_found')));
        } else {
            $repository->delete($postId);
            rex_response::sendRedirect($pageUrl(['ok' => 'deleted', 'kw' => $existing['keyword']]));
        }
    } else {
        $keyword = trim((string) rex_post('keyword', 'string', ''));
        $synonymsRaw = (string) rex_post('synonyms', 'string', '');
        $note = (string) rex_post('note', 'string', '');
        $form = ['keyword' => $keyword, 'synonyms' => $synonymsRaw, 'note' => $note];
        $editId = $postId;
        if ($keyword === '') {
            $messages .= rex_view::error($esc($t('seo_audit_keywords_err_empty')));
            $formErrors = true;
        } elseif ($postId > 0 && ($repository->find($postId)['clang'] ?? null) !== $clangId) {
            $messages .= rex_view::error($esc($t('seo_audit_keywords_not_found')));
            $formErrors = true;
        } else {
            try {
                $repository->save($postId > 0 ? $postId : null, $clangId, $keyword, array_map('trim', explode(',', $synonymsRaw)), $note);
                rex_response::sendRedirect($pageUrl(['ok' => 'saved', 'kw' => mb_substr($keyword, 0, 191)]));
            } catch (RuntimeException $e) {
                if ($e->getMessage() !== KeywordRepository::DUPLICATE) {
                    throw $e;
                }
                $messages .= rex_view::error($esc($t(KeywordRepository::DUPLICATE, $keyword)));
                $formErrors = true;
            }
        }
    }
}

// --- Bearbeiten vorbelegen / Löschen bestätigen -------------------------------
$editing = null;
if ($canEdit && $editId > 0) {
    $editing = $repository->find($editId);
    if ($editing !== null && $editing['clang'] !== $clangId) {
        $editing = null;
    }
    if ($editing !== null && !$formErrors && !$isSave) {
        $form = ['keyword' => $editing['keyword'], 'synonyms' => implode(', ', $editing['synonyms']), 'note' => $editing['note']];
    }
}
$deleting = null;
if ($canEdit && $deleteId > 0 && !$isDelete) {
    $deleting = $repository->find($deleteId);
    if ($deleting !== null && $deleting['clang'] !== $clangId) {
        $deleting = null;
    }
}

if ($canEdit && !$isSave && !$isDelete && (($editId > 0 && $editing === null) || ($deleteId > 0 && $deleting === null))) {
    $messages .= rex_view::error($esc($t('seo_audit_keywords_not_found')));
}

// --- Sprachumschalter -----------------------------------------------------------
$content = '';
if (count($clangs) > 1) {
    $content .= '<nav aria-label="' . $esc($t('seo_audit_keywords_clang_nav')) . '"><ul class="nav nav-pills seo-audit-keywords__clangs">';
    foreach ($clangs as $clang) {
        $current = $clang->getId() === $clangId;
        $content .= '<li' . ($current ? ' class="active"' : '') . '><a href="' . $esc(rex_url::backendPage('seo_audit/keywords', ['clang' => $clang->getId()], false)) . '"'
            . ($current ? ' aria-current="page"' : '') . '>' . $esc($clang->getName()) . '</a></li>';
    }
    $content .= '</ul></nav>';
}

$content .= '<p class="seo-audit-keywords__intro">' . $esc($t($canEdit ? 'seo_audit_keywords_intro' : 'seo_audit_keywords_intro_readonly')) . '</p>';

// --- Löschbestätigung ----------------------------------------------------------
if ($deleting !== null) {
    $content .= '<form action="' . $esc($pageUrl()) . '" method="post" class="seo-audit-keywords__confirm" role="group" aria-labelledby="seo-audit-keywords-confirm">'
        . $csrf->getHiddenField() . '<input type="hidden" name="id" value="' . (int) $deleting['id'] . '">'
        . '<p id="seo-audit-keywords-confirm"><strong>' . $esc($t('seo_audit_keywords_confirm', $deleting['keyword'])) . '</strong></p>'
        . '<p><button type="submit" class="btn btn-delete" name="seo_audit_keyword_delete" value="1">' . $esc($t('seo_audit_keywords_delete_yes')) . '</button> '
        . '<a class="btn btn-default" href="' . $esc($pageUrl()) . '">' . $esc($t('seo_audit_keywords_cancel')) . '</a></p></form>';
}

// --- Tabelle -------------------------------------------------------------------
$rows = $repository->all($clangId);
if ($rows === []) {
    $content .= '<p class="seo-audit-keywords__empty">' . $esc($t('seo_audit_keywords_empty')) . '</p>';
} else {
    // data-title: Spaltenname je Zelle, be_style zeigt ihn in der schmalen Ansicht vor dem Wert.
    $dt = static fn (string $column): string => ' data-title="' . $esc($t('seo_audit_keywords_col_' . $column)) . '"';
    $content .= '<div class="table-responsive"><table class="table table-striped table-hover seo-audit-table">'
        . '<caption>' . $esc($t('seo_audit_keywords_caption', (string) count($rows))) . '</caption><thead><tr>'
        . '<th scope="col">' . $esc($t('seo_audit_keywords_col_keyword')) . '</th>'
        . '<th scope="col">' . $esc($t('seo_audit_keywords_col_synonyms')) . '</th>'
        . '<th scope="col">' . $esc($t('seo_audit_keywords_col_note')) . '</th>'
        . ($canEdit ? '<th scope="col">' . $esc($t('seo_audit_keywords_col_actions')) . '</th>' : '')
        . '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $content .= '<tr><th scope="row">' . $esc($row['keyword']) . '</th>'
            . '<td' . $dt('synonyms') . '>' . $esc(implode(', ', $row['synonyms'])) . '</td>'
            . '<td' . $dt('note') . '>' . $esc($row['note']) . '</td>';
        if ($canEdit) {
            $content .= '<td' . $dt('actions') . '>'
                . '<a href="' . $esc($pageUrl(['edit' => $row['id']])) . '">' . $esc($t('seo_audit_keywords_edit')) . '<span class="sr-only"> ' . $esc($row['keyword']) . '</span></a> '
                . '<a href="' . $esc($pageUrl(['delete' => $row['id']])) . '">' . $esc($t('seo_audit_keywords_delete')) . '<span class="sr-only"> ' . $esc($row['keyword']) . '</span></a></td>';
        }
        $content .= '</tr>';
    }
    $content .= '</tbody></table></div>';
}

// --- Abdeckung -----------------------------------------------------------------
if ($rows !== []) {
    $coverage = Coverage::forClang($clangId);
    // $pages: Adresse => Pfad
    $pageLinks = static function (array $pages) use ($esc): string {
        $items = '';
        foreach ($pages as $url => $path) {
            $items .= '<li><a href="' . $esc($url) . '">' . $esc($path) . '</a></li>';
        }

        return '<ul class="seo-audit-coverage__pages">' . $items . '</ul>';
    };
    $stale = $coverage !== [] && $coverage[0]['stale'];

    $content .= '<section class="seo-audit-coverage" aria-labelledby="seo-audit-coverage-title"><h2 id="seo-audit-coverage-title">' . $esc($t('seo_audit_coverage_title')) . '</h2>'
        . '<p>' . $esc($t('seo_audit_coverage_intro')) . '</p>';
    if ($stale) {
        $content .= '<div class="seo-audit-coverage__stale">' . rex_view::warning($esc($t('seo_audit_coverage_stale')))
            . '<p><a class="btn btn-default" href="' . $esc(rex_url::backendPage('seo_audit/overview', ['start' => 1], false)) . '">' . $esc($t('seo_audit_coverage_stale_button')) . '</a></p></div>';
    }
    $dt = static fn (string $column): string => ' data-title="' . $esc($t('seo_audit_coverage_col_' . $column)) . '"';
    $content .= '<div class="table-responsive"><table class="table table-striped table-hover seo-audit-table">'
        . '<caption>' . $esc($t('seo_audit_coverage_caption', (string) count($coverage))) . '</caption><thead><tr>'
        . '<th scope="col">' . $esc($t('seo_audit_keywords_col_keyword')) . '</th>'
        . '<th scope="col">' . $esc($t('seo_audit_coverage_col_status')) . '</th>'
        . '<th scope="col">' . $esc($t('seo_audit_coverage_col_pages')) . '</th>'
        . '</tr></thead><tbody>';
    foreach ($coverage as $entry) {
        $notes = '';
        if ($entry['assigned'] === []) {
            $color = 'red';
            $label = 'none';
            $notes .= '<li>' . $esc($t('seo_audit_coverage_none')) . '</li>';
        } else {
            $inactive = array_values(array_filter($entry['assigned'], static fn (array $p): bool => $p['state'] !== 'ok' || in_array('offline', $p['status'], true)));
            $color = $entry['competing'] || $entry['mentionsWithoutLink'] !== [] || $inactive !== [] ? 'yellow' : 'green';
            $label = $entry['competing'] ? 'competing' : ($inactive !== [] ? 'problem' : ($entry['mentionsWithoutLink'] !== [] ? 'unlinked' : 'ok'));
            $notes .= '<li>' . $esc($t($entry['competing'] ? 'seo_audit_coverage_competing' : 'seo_audit_coverage_assigned')) . $pageLinks(array_column($entry['assigned'], 'path', 'url')) . '</li>';
            if ($inactive !== []) {
                $notes .= '<li>' . $esc($t('seo_audit_coverage_problem')) . $pageLinks(array_column($inactive, 'path', 'url')) . '</li>';
            }
            if ($entry['mentionsWithoutLink'] !== []) {
                $notes .= '<li>' . $esc($t('seo_audit_coverage_unlinked')) . $pageLinks(array_column($entry['mentionsWithoutLink'], 'path', 'url')) . '</li>';
            }
        }
        // Die Ampelfarbe steht zusätzlich als Wort im Text, nicht nur als Punkt.
        $content .= '<tr><th scope="row">' . $esc($entry['keyword']['keyword']) . '</th>'
            . '<td' . $dt('status') . '><span class="seo-audit__light seo-audit__light--' . $color . '"><span class="seo-audit__dot" aria-hidden="true"></span>'
            . '<span><span class="sr-only">' . $esc($t('seo_audit_light_' . $color)) . ': </span>' . $esc($t('seo_audit_coverage_' . $label . ($label === 'ok' ? '' : '_label'))) . '</span></span></td>'
            . '<td' . $dt('pages') . '><ul class="seo-audit-coverage__notes">' . $notes . '</ul></td></tr>';
    }
    $content .= '</tbody></table></div></section>';
}

// --- Formular ------------------------------------------------------------------
if ($canEdit) {
    $field = static function (string $id, string $label, string $control, string $hint = '') use ($esc): string {
        return '<dl class="rex-form-group form-group"><dt><label for="' . $id . '">' . $esc($label) . '</label></dt><dd>' . $control
            . ($hint !== '' ? '<p class="help-block" id="' . $id . '-hint">' . $esc($hint) . '</p>' : '') . '</dd></dl>';
    };
    $legend = $editing !== null ? $t('seo_audit_keywords_form_edit') : $t('seo_audit_keywords_form_new');
    $content .= '<form action="' . $esc($pageUrl()) . '" method="post" class="seo-audit-keywords__form">' . $csrf->getHiddenField()
        . '<input type="hidden" name="id" value="' . ($editing !== null ? (int) $editing['id'] : 0) . '">'
        . '<fieldset><legend>' . $esc($legend) . '</legend>'
        . $field('seo-audit-keywords-keyword', $t('seo_audit_keywords_col_keyword'),
            '<input class="form-control" type="text" id="seo-audit-keywords-keyword" name="keyword" maxlength="191" required aria-describedby="seo-audit-keywords-keyword-hint" value="' . $esc($form['keyword']) . '">',
            $t('seo_audit_keywords_keyword_hint'))
        . $field('seo-audit-keywords-synonyms', $t('seo_audit_keywords_col_synonyms'),
            '<input class="form-control" type="text" id="seo-audit-keywords-synonyms" name="synonyms" aria-describedby="seo-audit-keywords-synonyms-hint" value="' . $esc($form['synonyms']) . '">',
            $t('seo_audit_keywords_synonyms_hint'))
        . $field('seo-audit-keywords-note', $t('seo_audit_keywords_col_note'),
            '<textarea class="form-control" rows="3" id="seo-audit-keywords-note" name="note">' . $esc($form['note']) . '</textarea>')
        . '</fieldset><p><button type="submit" class="btn btn-save" name="seo_audit_keyword_save" value="1">' . $esc($t('seo_audit_keywords_save')) . '</button>'
        . ($editing !== null ? ' <a class="btn btn-default" href="' . $esc($pageUrl()) . '">' . $esc($t('seo_audit_keywords_cancel')) . '</a>' : '')
        . '</p></form>';
}

$fragment = new rex_fragment();
$fragment->setVar('title', $t('seo_audit_keywords'), false);
$fragment->setVar('body', '<div class="seo-audit-keywords">' . $content . '</div>', false);
echo $messages . $fragment->parse('core/page/section.php');
