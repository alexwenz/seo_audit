<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_i18n;

/**
 * HTML der Befunde im Panel „SEO-Prüfung“ (Fragment seo_audit/panel.php). Je Panel ein Objekt: Es zählt die
 * Fundstellen durch, damit deren IDs eindeutig bleiben.
 *
 * `text`, `name` und `explain` kommen als sicheres HTML aus PanelEntries, alles andere wird hier maskiert.
 *
 * @phpstan-import-type PanelBlock from PanelEntries
 * @phpstan-import-type PanelEntry from PanelEntries
 * @phpstan-import-type PanelItem from PanelEntries
 * @phpstan-import-type PlainItem from PanelEntries
 */
final class PanelHtml
{
    private int $counter = 0;

    /**
     * Ein Eintrag je Prüfung als <details>: Summary mit Symbol, Titel, Unterzeile, Pille.
     *
     * @param PanelEntry $entry
     */
    public function entry(array $entry): string
    {
        $pill = '';
        if ($entry['impact'] > 0) {
            $sr = 1 === $entry['impact']
                ? rex_i18n::rawMsg('seo_audit_impact_sr_one')
                : rex_i18n::rawMsg('seo_audit_impact_sr', (string) $entry['impact']);
            $pill = ' <span class="seo-audit-pill"><span aria-hidden="true">+' . $entry['impact'] . '</span>'
                . '<span class="sr-only">' . rex_escape($sr) . '</span></span>';
        }
        $sub = '' !== $entry['sub'] ? ' <span class="seo-audit-entry__sub">' . rex_escape($entry['sub']) . '</span>' : '';

        $html = '<details class="seo-audit-entry seo-audit-entry--' . rex_escape($entry['color']) . '">'
            . '<summary class="seo-audit-entry__summary">' . Display::symbol($entry['color'])
            . ' <span class="seo-audit-entry__head"><span class="seo-audit-entry__title">' . rex_escape($entry['title']) . '</span>' . $sub . '</span>'
            . $pill . '</summary>'
            . '<div class="seo-audit-entry__body">';
        foreach ($entry['blocks'] as $block) {
            $html .= $this->block($block);
        }

        return $html . '</div></details>';
    }

    /**
     * Grüne und Info-Gruppe: Liste der Hinweissätze.
     *
     * @param list<PlainItem> $list
     */
    public function items(array $list): string
    {
        $html = '<ul class="seo-audit__items">';
        foreach ($list as $item) {
            $html .= '<li class="seo-audit__item"><p class="seo-audit__item-text">' . $item['text'] . '</p>';
            if ('' !== $item['locator']) {
                $html .= '<p class="seo-audit__locator">' . self::t('seo_audit_locator') . ': <code>' . rex_escape($item['locator']) . '</code></p>';
            }
            $html .= self::otherPages($item) . '</li>';
        }

        return $html . '</ul>';
    }

    /** @param PanelBlock $block */
    private function block(array $block): string
    {
        $html = '<div class="seo-audit-block">';
        if (null !== $block['explain']) {
            $html .= '<p class="seo-audit-block__explain">' . $block['explain'] . '</p>';
        }
        if (null !== $block['example']) {
            $html .= '<div class="seo-audit-example">'
                . '<p class="seo-audit-example__label">' . self::t('seo_audit_example_before') . '</p>'
                . '<p class="seo-audit-example__text">' . rex_escape($block['example']['before']) . '</p>'
                . '<p class="seo-audit-example__label">' . self::t('seo_audit_example_after') . '</p>'
                . '<p class="seo-audit-example__text">' . rex_escape($block['example']['after']) . '</p></div>';
        }
        if (null !== $block['outline']) {
            $html .= '<div class="seo-audit-outline"><h4 class="seo-audit-outline__heading">' . self::t('seo_audit_outline') . '</h4><ol class="seo-audit-outline__list">';
            foreach ($block['outline'] as $row) {
                $level = max(1, min(6, $row['level']));
                $html .= '<li class="seo-audit-outline__item seo-audit-outline__item--l' . $level . ($row['jump'] ? ' is-jump' : '') . '">'
                    . '<span class="seo-audit-outline__level">H' . $level . '</span> ' . rex_escape($row['text']);
                if ($row['jump']) {
                    $html .= ' <strong class="seo-audit-outline__jump">(' . self::t('seo_audit_outline_jump') . ')</strong>';
                }
                $html .= '</li>';
            }
            $html .= '</ol></div>';
        }
        if (count($block['items']) > 1) {
            $html .= '<ul class="seo-audit-occ">';
            foreach ($block['items'] as $item) {
                $html .= '<li class="seo-audit-occ__item' . (null !== $item['thumb'] ? ' has-thumb' : '') . '">' . $this->occurrence($item, true) . '</li>';
            }
            $html .= '</ul>';
        } else {
            $item = $block['items'][0];
            $html .= '<div class="seo-audit-occ seo-audit-occ--single"><div class="seo-audit-occ__item' . (null !== $item['thumb'] ? ' has-thumb' : '') . '">'
                . $this->occurrence($item, false) . '</div></div>';
        }

        return $html . '</div>';
    }

    /**
     * Eine Fundstelle: Vorschaubild, Name oder Hinweissatz, Kontext, Button.
     *
     * @param PanelItem $item
     */
    private function occurrence(array $item, bool $several): string
    {
        ++$this->counter;
        $textId = 'seo-audit-occ-' . $this->counter;
        // Gleich beschriftete Buttons: der Fundort gehört in den zugänglichen Namen, auch im Textmodus.
        // name ist schon maskiert (Display::breakable, <wbr> zählt nicht zum Namen).
        $suffix = $several && null !== $item['name'] ? '<span class="sr-only">: ' . $item['name'] . '</span>' : '';

        $html = '';
        if (null !== $item['thumb']) {
            $html .= '<img class="seo-audit-occ__thumb" src="' . rex_escape($item['thumb']) . '" alt="" width="40" height="40" loading="lazy">';
        }
        $html .= '<div class="seo-audit-occ__main">';
        if (null !== $item['text']) {
            $html .= '<p class="seo-audit-occ__text" id="' . $textId . '">' . $item['text'] . '</p>';
            if (null !== $item['name']) {
                $html .= '<p class="seo-audit-occ__meta">' . self::t('seo_audit_locator') . ': <span class="seo-audit-occ__locator">' . $item['name'] . '</span></p>';
            }
        } elseif (null !== $item['name']) {
            $html .= '<p class="seo-audit-occ__name">' . $item['name'] . '</p>';
        }
        if (null !== $item['context']) {
            $html .= '<p class="seo-audit-occ__meta">' . rex_escape(strtr(rex_i18n::rawMsg('seo_audit_context'), ['{0}' => $item['context']])) . '</p>';
        }
        $html .= self::otherPages($item);
        if (null !== $item['draft']) {
            // Entwurf als Zitat mit Beschriftung und Zeichenzahl; Klartext, hier maskiert.
            $html .= '<figure class="seo-audit-draft">'
                . '<figcaption class="seo-audit-draft__label">' . rex_escape((string) $item['draftLabel']) . ' <span class="seo-audit-draft__chars">('
                . rex_escape(strtr(rex_i18n::rawMsg('seo_audit_draft_chars'), ['{0}' => (string) mb_strlen($item['draft'])])) . ')</span></figcaption>'
                . '<blockquote class="seo-audit-draft__text">' . rex_escape($item['draft']) . '</blockquote>';
            if (null !== $item['copyField']) {
                $html .= '<button type="button" class="btn btn-default btn-xs seo-audit__copy" data-seo-audit-action="copy-field"'
                    . ' data-seo-audit-field="' . rex_escape($item['copyField']) . '" data-seo-audit-text="' . rex_escape($item['draft']) . '">'
                    . self::t('seo_audit_draft_copy') . $suffix . '</button>';
            }
            $html .= '</figure>';
        }
        $html .= '</div>';

        $describedBy = null !== $item['text'] ? ' aria-describedby="' . $textId . '"' : '';
        // Zweiter Button (Block bearbeiten) bei Medienbefunden, die in einem Slice stehen.
        foreach ([[$item['fixUrl'], $item['fixLabel']], [$item['sliceUrl'], rex_i18n::rawMsg('seo_audit_fix_slice')]] as [$url, $label]) {
            if (null !== $url) {
                $html .= '<a class="btn btn-default btn-xs seo-audit__fix" href="' . rex_escape($url) . '"' . $describedBy . '>' . rex_escape($label) . $suffix . '</a>';
            }
        }

        return $html;
    }

    /**
     * Andere Seiten mit derselben Angabe (Dubletten).
     *
     * @param PanelItem|PlainItem $item
     */
    private static function otherPages(array $item): string
    {
        if ([] === $item['pages'] && 0 === $item['pagesMore']) {
            return '';
        }

        return '<p class="seo-audit-occ__meta">' . self::t('seo_audit_other_pages') . ':</p><ul class="seo-audit-pages">'
            . PageLinks::listItems($item['pages'], $item['pagesMore']) . '</ul>';
    }

    private static function t(string $key): string
    {
        return rex_escape(rex_i18n::rawMsg($key));
    }
}
