<?php

/**
 * Panel „SEO-Prüfung“ im Artikel. Alle Werte werden hier escaped; als sicheres HTML kommen nur
 * stateReason, ring, die Finding-Texte (`text`), Fundort-Namen (`name`) und Erklärtexte
 * (`explain`) aus Messages, Display und Titles.
 *
 * Reihenfolge: Kopf (Ring, Bereiche) → Geprüft · Neu prüfen → Offline-Hinweis → Blocker-Hinweis → Befundgruppen
 * → Snippet-Vorschau → Fokus-Keyword.
 *
 * @var rex_fragment $this
 * @psalm-scope-this rex_fragment
 */

use SeoAudit\Redaxo\Display;

$esc = static fn (mixed $value): string => rex_escape((string) $value);
$state = (string) $this->state;
$recheck = '<button type="button" class="btn btn-default btn-xs seo-audit__recheck" data-seo-audit-action="recheck">'
    . $esc(rex_i18n::rawMsg('seo_audit_recheck')) . '</button>';
$checked = '';
if ('' !== (string) $this->checkedAgo) {
    $checked = $esc(rex_i18n::rawMsg('seo_audit_checked_at')) . ' '
        . '<time datetime="' . $esc(str_replace(' ', 'T', (string) $this->checkedAt)) . '">' . $esc($this->checkedAgo) . '</time>';
}

$counter = 0;

/** Andere Seiten mit derselben Angabe (Dubletten): Pfad mit ID, mit passendem Recht als Link zum Bearbeiten. */
$otherPages = static function (array $item) use ($esc): string {
    if ([] === $item['pages']) {
        return '';
    }
    $html = '<p class="seo-audit-occ__meta">' . $esc(rex_i18n::rawMsg('seo_audit_other_pages')) . ':</p><ul class="seo-audit-pages">';
    foreach ($item['pages'] as $page) {
        $html .= '<li>' . (null !== $page['url'] ? '<a href="' . $esc($page['url']) . '">' . $esc($page['label']) . '</a>' : $esc($page['label'])) . '</li>';
    }
    if ($item['pagesMore'] > 0) {
        $html .= '<li>' . $esc(rex_i18n::rawMsg(Display::plural($item['pagesMore'], 'seo_audit_tasks_more_pages'), (string) $item['pagesMore'])) . '</li>';
    }

    return $html . '</ul>';
};

/** Grüne und Info-Gruppe: Liste der Hinweissätze wie bisher. */
$items = static function (array $list) use ($esc, $otherPages): string {
    $html = '<ul class="seo-audit__items">';
    foreach ($list as $item) {
        $html .= '<li class="seo-audit__item"><p class="seo-audit__item-text">' . $item['text'] . '</p>';
        if ('' !== $item['locator']) {
            $html .= '<p class="seo-audit__locator">' . $esc(rex_i18n::rawMsg('seo_audit_locator')) . ': <code>' . $esc($item['locator']) . '</code></p>';
        }
        $html .= $otherPages($item) . '</li>';
    }

    return $html . '</ul>';
};

/** Eine Fundstelle: Vorschaubild, Name oder Hinweissatz, Kontext, Button. */
$occurrence = static function (array $item, bool $several) use ($esc, $otherPages, &$counter): string {
    ++$counter;
    $textId = 'seo-audit-occ-' . $counter;
    $html = '';
    if (null !== $item['thumb']) {
        $html .= '<img class="seo-audit-occ__thumb" src="' . $esc($item['thumb']) . '" alt="" width="40" height="40" loading="lazy">';
    }
    $html .= '<div class="seo-audit-occ__main">';
    if (null !== $item['text']) {
        $html .= '<p class="seo-audit-occ__text" id="' . $textId . '">' . $item['text'] . '</p>';
        if (null !== $item['name']) {
            $html .= '<p class="seo-audit-occ__meta">' . $esc(rex_i18n::rawMsg('seo_audit_locator')) . ': <span class="seo-audit-occ__locator">' . $item['name'] . '</span></p>';
        }
    } elseif (null !== $item['name']) {
        $html .= '<p class="seo-audit-occ__name">' . $item['name'] . '</p>';
    }
    if (null !== $item['context']) {
        $html .= '<p class="seo-audit-occ__meta">' . $esc(strtr(rex_i18n::rawMsg('seo_audit_context'), ['{0}' => $item['context']])) . '</p>';
    }
    $html .= $otherPages($item);
    if (null !== $item['draft']) {
        // Entwurf als Zitat mit Beschriftung und Zeichenzahl; Klartext, hier maskiert.
        $html .= '<figure class="seo-audit-draft">'
            . '<figcaption class="seo-audit-draft__label">' . $esc($item['draftLabel']) . ' <span class="seo-audit-draft__chars">('
            . $esc(strtr(rex_i18n::rawMsg('seo_audit_draft_chars'), ['{0}' => (string) mb_strlen($item['draft'])])) . ')</span></figcaption>'
            . '<blockquote class="seo-audit-draft__text">' . $esc($item['draft']) . '</blockquote>';
        if (null !== $item['copyField']) {
            $copy = $esc(rex_i18n::rawMsg('seo_audit_draft_copy'));
            if ($several && null !== $item['name']) {
                $copy .= '<span class="sr-only">: ' . $item['name'] . '</span>';
            }
            $html .= '<button type="button" class="btn btn-default btn-xs seo-audit__copy" data-seo-audit-action="copy-field"'
                . ' data-seo-audit-field="' . $esc($item['copyField']) . '" data-seo-audit-text="' . $esc($item['draft']) . '">' . $copy . '</button>';
        }
        $html .= '</figure>';
    }
    $html .= '</div>';
    // Zweiter Button (Block bearbeiten) bei Medienbefunden, die in einem Slice stehen.
    foreach ([[$item['fixUrl'], $item['fixLabel']], [$item['sliceUrl'], rex_i18n::rawMsg('seo_audit_fix_slice')]] as [$url, $text]) {
        if (null === $url) {
            continue;
        }
        $label = $esc($text);
        $describedBy = '';
        if ($several && null !== $item['name']) {
            // Gleich beschriftete Buttons: der Fundort gehört in den zugänglichen Namen, auch im Textmodus.
            // name ist schon maskiert (Display::breakable, <wbr> zählt nicht zum Namen).
            $label .= '<span class="sr-only">: ' . $item['name'] . '</span>';
        }
        if (null !== $item['text']) {
            $describedBy = ' aria-describedby="' . $textId . '"';
        }
        $html .= '<a class="btn btn-default btn-xs seo-audit__fix" href="' . $esc($url) . '"' . $describedBy . '>' . $label . '</a>';
    }

    return $html;
};

/** Ein Eintrag je Prüfung als <details>: Summary mit Symbol, Titel, Unterzeile, Pille. */
$entry = static function (array $entry) use ($esc, $occurrence): string {
    $pill = '';
    if ($entry['impact'] > 0) {
        $sr = 1 === $entry['impact']
            ? rex_i18n::rawMsg('seo_audit_impact_sr_one')
            : rex_i18n::rawMsg('seo_audit_impact_sr', (string) $entry['impact']);
        $pill = ' <span class="seo-audit-pill"><span aria-hidden="true">+' . (int) $entry['impact'] . '</span>'
            . '<span class="sr-only">' . $esc($sr) . '</span></span>';
    }
    $sub = '' !== $entry['sub'] ? ' <span class="seo-audit-entry__sub">' . $esc($entry['sub']) . '</span>' : '';

    $html = '<details class="seo-audit-entry seo-audit-entry--' . $esc($entry['color']) . '">'
        . '<summary class="seo-audit-entry__summary">' . Display::symbol($entry['color'])
        . ' <span class="seo-audit-entry__head"><span class="seo-audit-entry__title">' . $esc($entry['title']) . '</span>' . $sub . '</span>'
        . $pill . '</summary>'
        . '<div class="seo-audit-entry__body">';
    foreach ($entry['blocks'] as $block) {
        $html .= '<div class="seo-audit-block">';
        if (null !== $block['explain']) {
            $html .= '<p class="seo-audit-block__explain">' . $block['explain'] . '</p>';
        }
        if (null !== $block['example']) {
            $html .= '<div class="seo-audit-example">'
                . '<p class="seo-audit-example__label">' . $esc(rex_i18n::rawMsg('seo_audit_example_before')) . '</p>'
                . '<p class="seo-audit-example__text">' . $esc($block['example']['before']) . '</p>'
                . '<p class="seo-audit-example__label">' . $esc(rex_i18n::rawMsg('seo_audit_example_after')) . '</p>'
                . '<p class="seo-audit-example__text">' . $esc($block['example']['after']) . '</p></div>';
        }
        if (null !== $block['outline']) {
            $html .= '<div class="seo-audit-outline"><h4 class="seo-audit-outline__heading">' . $esc(rex_i18n::rawMsg('seo_audit_outline')) . '</h4><ol class="seo-audit-outline__list">';
            foreach ($block['outline'] as $row) {
                $level = max(1, min(6, (int) ($row['level'] ?? 1)));
                $html .= '<li class="seo-audit-outline__item seo-audit-outline__item--l' . $level . (!empty($row['jump']) ? ' is-jump' : '') . '">'
                    . '<span class="seo-audit-outline__level">H' . $level . '</span> ' . $esc($row['text'] ?? '');
                if (!empty($row['jump'])) {
                    $html .= ' <strong class="seo-audit-outline__jump">(' . $esc(rex_i18n::rawMsg('seo_audit_outline_jump')) . ')</strong>';
                }
                $html .= '</li>';
            }
            $html .= '</ol></div>';
        }
        $several = count($block['items']) > 1;
        if ($several) {
            $html .= '<ul class="seo-audit-occ">';
            foreach ($block['items'] as $item) {
                $html .= '<li class="seo-audit-occ__item' . (null !== $item['thumb'] ? ' has-thumb' : '') . '">' . $occurrence($item, true) . '</li>';
            }
            $html .= '</ul>';
        } else {
            $item = $block['items'][0];
            $html .= '<div class="seo-audit-occ seo-audit-occ--single"><div class="seo-audit-occ__item' . (null !== $item['thumb'] ? ' has-thumb' : '') . '">'
                . $occurrence($item, false) . '</div></div>';
        }
        $html .= '</div>';
    }

    return $html . '</div></details>';
};
?>
<?php
// Punktzahl für die Kopfzeile der Seitenleiste: nur bei aktuellem Ergebnis, sonst „–“.
$headScore = ('ok' === $state && null === ($this->staleNote ?? null) && null !== ($this->score ?? null)) ? (int) $this->score : null;
?>
<div class="seo-audit__panel" tabindex="-1" data-seo-audit-panel data-score="<?= null === $headScore ? '' : $headScore ?>">
<?php if ('ok' !== $state): ?>
    <div class="seo-audit__state">
        <?php if ('' !== (string) $this->stateTitle): ?>
            <p class="seo-audit__state-title"><strong><?= $esc($this->stateTitle) ?></strong></p>
        <?php endif ?>
        <?php if ('' !== (string) $this->stateReason): ?>
            <p><?= $this->stateReason ?></p>
        <?php endif ?>
    </div>
    <?php if ('' !== $checked): ?>
        <p class="seo-audit__checked"><?= $checked ?></p>
    <?php endif ?>
    <p class="seo-audit__actions"><?= $recheck ?></p>
<?php else: ?>
    <?php if (null !== $this->staleNote): ?>
        <?php /* Das JS blendet den Hinweis ein und prüft neu; ohne JS steht nur die noscript-Fassung da.
                 Scheitert die Prüfung oder wird das Ergebnis zurückgehalten, setzt das JS den Text aus data-seo-audit-stale. */ ?>
        <p class="seo-audit__stale" data-seo-audit-stale="<?= $esc($this->staleNoteNoscript) ?>" hidden><?= $esc($this->staleNote) ?></p>
        <noscript><p class="seo-audit__stale"><?= $esc($this->staleNoteNoscript) ?></p></noscript>
    <?php endif ?>

    <div class="seo-audit-head">
        <div class="seo-audit-score seo-audit-score--<?= $esc($this->band) ?>">
            <?= $this->ring ?>
            <?php if (null !== $this->score): ?>
                <p class="seo-audit-score__value">
                    <span aria-hidden="true"><b><?= (int) $this->score ?></b> <small><?= $esc(rex_i18n::rawMsg('seo_audit_score_of')) ?></small></span>
                    <span class="sr-only"><?= $esc(rex_i18n::rawMsg('seo_audit_score_sr', (string) $this->score)) ?></span>
                </p>
            <?php else: ?>
                <p class="seo-audit-score__value">
                    <span aria-hidden="true"><b>–</b></span>
                    <span class="sr-only"><?= $esc(rex_i18n::rawMsg('seo_audit_score_none')) ?></span>
                </p>
            <?php endif ?>
        </div>
        <ul class="seo-audit-areas" aria-label="<?= $esc(rex_i18n::rawMsg('seo_audit_lights_label')) ?>">
            <?php foreach ($this->areas as $area): ?>
                <li class="seo-audit-area seo-audit-area--<?= $esc($area['color']) ?>">
                    <span class="seo-audit-area__name"><?= $esc($area['name']) ?></span>
                    <svg class="seo-audit-bar" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="seo-audit-bar__track" width="100" height="6"/><?php if ((int) $area['score'] > 0): ?><rect class="seo-audit-bar__value" width="<?= (int) $area['score'] ?>" height="6"/><?php endif ?></svg>
                    <?php if (null !== $area['score']): ?>
                        <span class="seo-audit-area__score"><?= (int) $area['score'] ?></span>
                    <?php else: ?>
                        <span class="seo-audit-area__score" aria-hidden="true">–</span>
                    <?php endif ?>
                    <?= Display::symbol($area['color']) ?>
                    <span class="sr-only">: <?= $esc($area['status']) ?></span>
                    <?php if (null !== $area['total'] && $area['total'] > 0 && $area['counted'] > 0): ?>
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

    <?php if (null !== $this->offlineNote): ?>
        <p class="seo-audit__note"><?= $esc($this->offlineNote) ?></p>
    <?php endif ?>

    <?php if (null !== $this->blockerNote): ?>
        <p class="seo-audit__blocker"><?= $esc($this->blockerNote) ?></p>
    <?php endif ?>

    <?php foreach ($this->groups as $group): ?>
        <?php if ($group['open']): ?>
            <section class="seo-audit__group seo-audit__group--<?= $esc($group['key']) ?>">
                <h3 class="seo-audit__heading seo-audit__heading--group"><?= $esc($group['label']) ?></h3>
                <?php foreach ($group['entries'] as $item): ?>
                    <?= $entry($item) ?>
                <?php endforeach ?>
            </section>
        <?php else: ?>
            <details class="seo-audit__group seo-audit__group--<?= $esc($group['key']) ?>">
                <summary><?= $esc($group['label']) ?></summary>
                <?= $items($group['items']) ?>
            </details>
        <?php endif ?>
    <?php endforeach ?>

    <h3 class="seo-audit__heading"><?= $esc(rex_i18n::rawMsg('seo_audit_snippet_heading')) ?></h3>
    <div class="seo-audit__snippet">
        <p class="seo-audit__snippet-url"><?= $esc($this->snippet['url']) ?></p>
        <p class="seo-audit__snippet-title<?= $this->snippet['hasTitle'] ? '' : ' is-empty' ?>"><?= $esc($this->snippet['hasTitle'] ? $this->snippet['title'] : rex_i18n::rawMsg('seo_audit_snippet_no_title')) ?></p>
        <p class="seo-audit__snippet-description<?= $this->snippet['hasDescription'] ? '' : ' is-empty' ?>"><?= $esc($this->snippet['hasDescription'] ? $this->snippet['description'] : rex_i18n::rawMsg('seo_audit_snippet_no_description')) ?></p>
    </div>
    <p class="seo-audit__note"><?= $esc(rex_i18n::rawMsg('seo_audit_snippet_note')) ?></p>

    <?php if (false === $this->canEdit): ?>
        <dl class="seo-audit__facts">
            <dt><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_label')) ?></dt>
            <dd><?= '' !== (string) $this->keyword ? $esc($this->keyword) : $esc(rex_i18n::rawMsg('seo_audit_keyword_none')) ?></dd>
            <dt><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_label')) ?></dt>
            <dd><?= '' !== (string) $this->synonyms ? $esc($this->synonyms) : $esc(rex_i18n::rawMsg('seo_audit_keyword_none')) ?></dd>
        </dl>
        <p class="seo-audit__note"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_readonly')) ?></p>
    <?php else: ?>
    <form class="seo-audit__form" method="post" data-seo-audit-form>
        <div class="form-group">
            <label for="seo-audit-keyword"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_label')) ?></label>
            <input type="text" class="form-control" id="seo-audit-keyword" name="keyword" maxlength="191" value="<?= $esc($this->keyword) ?>" aria-describedby="seo-audit-keyword-hint"<?= [] !== $this->keywordSuggestions ? ' list="seo-audit-keywords-' . (int) $this->clang . '"' : '' ?>>
            <?php if ([] !== $this->keywordSuggestions): ?>
                <datalist id="seo-audit-keywords-<?= (int) $this->clang ?>">
                    <?php foreach ($this->keywordSuggestions as $suggestion): ?>
                        <option value="<?= $esc($suggestion) ?>"></option>
                    <?php endforeach ?>
                </datalist>
            <?php endif ?>
            <p class="help-block" id="seo-audit-keyword-hint"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_hint')) ?></p>
        </div>
        <div class="form-group">
            <label for="seo-audit-synonyms"><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_label')) ?></label>
            <input type="text" class="form-control" id="seo-audit-synonyms" name="synonyms" value="<?= $esc($this->synonyms) ?>" aria-describedby="seo-audit-synonyms-hint">
            <p class="help-block" id="seo-audit-synonyms-hint"><?= $esc(rex_i18n::rawMsg('seo_audit_synonyms_hint')) ?></p>
        </div>
        <p class="seo-audit__actions">
            <button type="submit" class="btn btn-save btn-xs seo-audit__save" data-seo-audit-action="save"><?= $esc(rex_i18n::rawMsg('seo_audit_keyword_save')) ?></button>
        </p>
    </form>
    <?php endif ?>
<?php endif ?>
</div>
