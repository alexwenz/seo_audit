<?php

/**
 * Panel „SEO-Prüfung“ im Artikel. Alle Werte werden hier escaped; als sicheres HTML kommen nur
 * stateReason und ring sowie die Befunde aus PanelHtml.
 *
 * Reihenfolge: Kopf (Ring, Bereiche) → Geprüft · Neu prüfen → Offline-Hinweis → Blocker-Hinweis → Befundgruppen
 * → Snippet-Vorschau → Fokus-Keyword.
 *
 * @var rex_fragment $this
 * @psalm-scope-this rex_fragment
 */

use SeoAudit\Redaxo\Display;
use SeoAudit\Redaxo\PanelHtml;
use SeoAudit\Redaxo\PanelView;

$view = $this->getVar('view');
if (!$view instanceof PanelView) {
    throw new InvalidArgumentException('seo_audit/panel.php expects a PanelView as "view".');
}
$result = $view->result;
$findings = new PanelHtml();
$esc = static fn (?string $value): string => rex_escape((string) $value);
$recheck = '<button type="button" class="btn btn-default btn-xs seo-audit__recheck" data-seo-audit-action="recheck">'
    . $esc(rex_i18n::rawMsg('seo_audit_recheck')) . '</button>';
$checked = '';
if ('' !== $view->checkedAgo) {
    $checked = $esc(rex_i18n::rawMsg('seo_audit_checked_at')) . ' '
        . '<time datetime="' . $esc(str_replace(' ', 'T', $view->checkedAt)) . '">' . $esc($view->checkedAgo) . '</time>';
}
// Punktzahl für die Kopfzeile der Seitenleiste: nur bei aktuellem Ergebnis, sonst „–“.
$headScore = null === $result?->staleNote ? $result?->score : null;
?>
<div class="seo-audit__panel" tabindex="-1" data-seo-audit-panel data-score="<?= $headScore ?>">
<?php if (null === $result): ?>
    <div class="seo-audit__state">
        <?php if ('' !== $view->stateTitle): ?>
            <p class="seo-audit__state-title"><strong><?= $esc($view->stateTitle) ?></strong></p>
        <?php endif ?>
        <?php if ('' !== $view->stateReason): ?>
            <p><?= $view->stateReason ?></p>
        <?php endif ?>
    </div>
    <?php if ('' !== $checked): ?>
        <p class="seo-audit__checked"><?= $checked ?></p>
    <?php endif ?>
    <p class="seo-audit__actions"><?= $recheck ?></p>
<?php else: ?>
    <?php if (null !== $result->staleNote): ?>
        <?php /* Das JS blendet den Hinweis ein und prüft neu; ohne JS steht nur die noscript-Fassung da.
                 Scheitert die Prüfung oder wird das Ergebnis zurückgehalten, setzt das JS den Text aus data-seo-audit-stale. */ ?>
        <p class="seo-audit__stale" data-seo-audit-stale="<?= $esc($result->staleNoteNoscript) ?>" hidden><?= $esc($result->staleNote) ?></p>
        <noscript><p class="seo-audit__stale"><?= $esc($result->staleNoteNoscript) ?></p></noscript>
    <?php endif ?>

    <div class="seo-audit-head">
        <div class="seo-audit-score seo-audit-score--<?= $esc($result->band) ?>">
            <?= $result->ring ?>
            <?php if (null !== $result->score): ?>
                <p class="seo-audit-score__value">
                    <span aria-hidden="true"><b><?= $result->score ?></b> <small><?= $esc(rex_i18n::rawMsg('seo_audit_score_of')) ?></small></span>
                    <span class="sr-only"><?= $esc(rex_i18n::rawMsg('seo_audit_score_sr', (string) $result->score)) ?></span>
                </p>
            <?php else: ?>
                <p class="seo-audit-score__value">
                    <span aria-hidden="true"><b>–</b></span>
                    <span class="sr-only"><?= $esc(rex_i18n::rawMsg('seo_audit_score_none')) ?></span>
                </p>
            <?php endif ?>
        </div>
        <ul class="seo-audit-areas" aria-label="<?= $esc(rex_i18n::rawMsg('seo_audit_lights_label')) ?>">
            <?php foreach ($result->areas as $area): ?>
                <li class="seo-audit-area seo-audit-area--<?= $esc($area['color']) ?>">
                    <span class="seo-audit-area__name"><?= $esc($area['name']) ?></span>
                    <svg class="seo-audit-bar" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="seo-audit-bar__track" width="100" height="6"/><?php if ($area['score'] > 0): ?><rect class="seo-audit-bar__value" width="<?= $area['score'] ?>" height="6"/><?php endif ?></svg>
                    <?php if (null !== $area['score']): ?>
                        <span class="seo-audit-area__score"><?= $area['score'] ?></span>
                    <?php else: ?>
                        <span class="seo-audit-area__score" aria-hidden="true">–</span>
                    <?php endif ?>
                    <?= Display::symbol($area['color']) ?>
                    <span class="sr-only">: <?= $esc($area['status']) ?></span>
                    <?php if ($area['total'] > 0 && $area['counted'] > 0): ?>
                        <span class="seo-audit-area__count"><?= $esc(rex_i18n::rawMsg('seo_audit_area_counted', (string) $area['counted'], (string) $area['total'])) ?><?= null === $area['score'] ? '.' : '' ?></span>
                        <?php if (null === $area['score']): ?>
                            <span class="seo-audit-area__count"><?= $esc(rex_i18n::rawMsg('seo_audit_area_too_few')) ?></span>
                        <?php endif ?>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </div>

    <p class="seo-audit__checked">
        <?php if ('' !== $checked): ?><span><?= $checked ?></span><span aria-hidden="true"> · </span><?php endif ?>
        <?= $recheck ?>
    </p>

    <?php if (null !== $result->offlineNote): ?>
        <p class="seo-audit__note"><?= $esc($result->offlineNote) ?></p>
    <?php endif ?>

    <?php if (null !== $result->blockerNote): ?>
        <p class="seo-audit__blocker"><?= $esc($result->blockerNote) ?></p>
    <?php endif ?>

    <?php foreach ($result->groups as $group): ?>
        <?php if ($group['open']): ?>
            <section class="seo-audit__group seo-audit__group--<?= $esc($group['key']) ?>">
                <h3 class="seo-audit__heading seo-audit__heading--group"><?= $esc($group['label']) ?></h3>
                <?php foreach ($group['entries'] as $item): ?>
                    <?= $findings->entry($item) ?>
                <?php endforeach ?>
            </section>
        <?php else: ?>
            <details class="seo-audit__group seo-audit__group--<?= $esc($group['key']) ?>">
                <summary><?= $esc($group['label']) ?></summary>
                <?= $findings->items($group['items']) ?>
            </details>
        <?php endif ?>
    <?php endforeach ?>

    <h3 class="seo-audit__heading"><?= $esc(rex_i18n::rawMsg('seo_audit_snippet_heading')) ?></h3>
    <div class="seo-audit__snippet">
        <p class="seo-audit__snippet-url"><?= $esc($result->snippet['url']) ?></p>
        <p class="seo-audit__snippet-title<?= $result->snippet['hasTitle'] ? '' : ' is-empty' ?>"><?= $esc($result->snippet['hasTitle'] ? $result->snippet['title'] : rex_i18n::rawMsg('seo_audit_snippet_no_title')) ?></p>
        <p class="seo-audit__snippet-description<?= $result->snippet['hasDescription'] ? '' : ' is-empty' ?>"><?= $esc($result->snippet['hasDescription'] ? $result->snippet['description'] : rex_i18n::rawMsg('seo_audit_snippet_no_description')) ?></p>
    </div>
    <p class="seo-audit__note"><?= $esc(rex_i18n::rawMsg('seo_audit_snippet_note')) ?></p>

    <?php if (!$view->canEdit): ?>
        <dl class="seo-audit__facts">
            <dt><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_label')) ?></dt>
            <dd><?= '' !== $view->keyword ? $esc($view->keyword) : $esc(rex_i18n::rawMsg('seo_audit_keyword_none')) ?></dd>
            <dt><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_label')) ?></dt>
            <dd><?= '' !== $view->synonyms ? $esc($view->synonyms) : $esc(rex_i18n::rawMsg('seo_audit_keyword_none')) ?></dd>
        </dl>
        <p class="seo-audit__note"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_readonly')) ?></p>
    <?php else: ?>
    <form class="seo-audit__form" method="post" data-seo-audit-form>
        <div class="form-group">
            <label for="seo-audit-keyword"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_label')) ?></label>
            <input type="text" class="form-control" id="seo-audit-keyword" name="keyword" maxlength="191" value="<?= $esc($view->keyword) ?>" aria-describedby="seo-audit-keyword-hint"<?= [] !== $view->keywordSuggestions ? ' list="seo-audit-keywords-' . $view->clang . '"' : '' ?>>
            <?php if ([] !== $view->keywordSuggestions): ?>
                <datalist id="seo-audit-keywords-<?= $view->clang ?>">
                    <?php foreach ($view->keywordSuggestions as $suggestion): ?>
                        <option value="<?= $esc($suggestion) ?>"></option>
                    <?php endforeach ?>
                </datalist>
            <?php endif ?>
            <p class="help-block" id="seo-audit-keyword-hint"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_hint')) ?></p>
        </div>
        <div class="form-group">
            <label for="seo-audit-synonyms"><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_label')) ?></label>
            <input type="text" class="form-control" id="seo-audit-synonyms" name="synonyms" value="<?= $esc($view->synonyms) ?>" aria-describedby="seo-audit-synonyms-hint">
            <p class="help-block" id="seo-audit-synonyms-hint"><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_hint')) ?></p>
        </div>
        <p class="seo-audit__actions">
            <button type="submit" class="btn btn-save btn-xs seo-audit__save" data-seo-audit-action="save"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_save')) ?></button>
        </p>
    </form>
    <?php endif ?>
<?php endif ?>
</div>
