<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_clang;
use rex_i18n;
use rex_url;

/**
 * Filterleiste über Seiten und Aufgaben: Kategorie, Seitentyp, Sprache, Offline-Seiten. Beide Ansichten reichen
 * die Werte mit params() aneinander weiter.
 */
final readonly class PageFilter
{
    private function __construct(
        private int $category = 0,
        private int $language = 0,
        private bool $hideOffline = false,
        private string $type = '',
        private bool $hasUrlPages = false,
    ) {
    }

    public static function fromRequest(): self
    {
        $type = rex_get('type', 'string', '');
        $hasUrlPages = Overview::hasUrlPages();

        return new self(
            max(0, rex_get('category', 'int', 0)),
            // Nicht „clang“ nennen: Den Parameter liest der Core beim Start selbst und bricht bei 0 (alle Sprachen) ab.
            max(0, rex_get('language', 'int', 0)),
            rex_get('hide_offline', 'bool', false),
            // Ohne url-Seiten gibt es den Filter nicht; ein alter Link mit type soll nichts ausblenden.
            $hasUrlPages && in_array($type, ['article', 'url'], true) ? $type : '',
            $hasUrlPages,
        );
    }

    /** Alle Seiten, die der Nutzer sehen darf. */
    public static function none(): self
    {
        return new self();
    }

    /**
     * Abfrage für Overview::rows().
     *
     * @return array{category: int, clang: int, red: bool, hideOffline: bool, type: string, sort: string, dir: string}
     */
    public function query(string $sort = 'page', string $dir = 'asc'): array
    {
        return [
            'category' => $this->category,
            'clang' => $this->language,
            'red' => false,
            'hideOffline' => $this->hideOffline,
            'type' => $this->type,
            'sort' => $sort,
            'dir' => $dir,
        ];
    }

    /** @return array<string, int|string> Parameter für Links, nur gesetzte */
    public function params(): array
    {
        return array_filter([
            'category' => $this->category,
            'language' => $this->language,
            'hide_offline' => $this->hideOffline ? 1 : 0,
            'type' => $this->type,
        ]);
    }

    public function active(): bool
    {
        return $this->params() !== [];
    }

    /**
     * @param array<string, string> $hidden weitere Parameter der Seite, die beim Filtern stehen bleiben
     * @param bool $reset „Filter zurücksetzen“ auch ohne eigenen Filter anbieten; es hebt den nach Ergebnis (light) mit auf
     */
    public function form(string $page, array $hidden = [], bool $reset = false): string
    {
        $html = '<form class="seo-audit-filter" method="get" action="index.php"><input type="hidden" name="page" value="' . rex_escape($page) . '">';
        foreach ($hidden as $name => $value) {
            $html .= '<input type="hidden" name="' . rex_escape($name) . '" value="' . rex_escape($value) . '">';
        }
        $html .= self::select(
            'category',
            'seo_audit_filter_category',
            [0 => rex_i18n::rawMsg('seo_audit_filter_all_categories')] + array_column(Overview::categories(), 'label', 'id'),
            (string) $this->category,
            ' seo-audit-filter__field--wide',
        );
        if ($this->hasUrlPages) {
            $html .= self::select('type', 'seo_audit_filter_type', [
                '' => rex_i18n::rawMsg('seo_audit_filter_all_types'),
                'article' => rex_i18n::rawMsg('seo_audit_filter_type_article'),
                'url' => rex_i18n::rawMsg('seo_audit_filter_type_url'),
            ], $this->type);
        }
        if (rex_clang::count() > 1) {
            $html .= self::select(
                'language',
                'seo_audit_filter_clang',
                [0 => rex_i18n::rawMsg('seo_audit_filter_all_clangs')] + array_map(static fn (rex_clang $clang): string => $clang->getName(), rex_clang::getAll()),
                (string) $this->language,
            );
        }
        $html .= '<label class="seo-audit-switch"><input type="checkbox" name="hide_offline" value="1"' . ($this->hideOffline ? ' checked' : '') . '> '
            . '<span>' . self::t('seo_audit_filter_hide_offline') . '</span></label>'
            . '<div class="seo-audit-filter__actions"><button type="submit" class="btn btn-primary">' . self::t('seo_audit_filter_apply') . '</button>';
        if ($reset || $this->active()) {
            $html .= ' <a href="' . rex_escape(rex_url::backendPage($page, array_diff_key($hidden, ['light' => '']), false)) . '">' . self::t('seo_audit_filter_reset') . '</a>';
        }

        return $html . '</div></form>';
    }

    /** @param array<array-key, string> $options */
    private static function select(string $name, string $label, array $options, string $current, string $class = ''): string
    {
        $id = 'seo-audit-filter-' . $name;
        $html = '<div class="seo-audit-filter__field' . $class . '"><label for="' . $id . '">' . self::t($label) . '</label>'
            . '<select class="form-control" id="' . $id . '" name="' . $name . '">';
        foreach ($options as $value => $text) {
            $html .= '<option value="' . rex_escape((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . rex_escape($text) . '</option>';
        }

        return $html . '</select></div>';
    }

    private static function t(string $key): string
    {
        return rex_escape(rex_i18n::rawMsg($key));
    }
}
