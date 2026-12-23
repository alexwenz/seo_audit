<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\LinkKind;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Ein Finding je Link mit nichtssagendem Text. */
final class LinkTextCheck extends AbstractCheck
{
    private const VAGUE = [
        'de' => ['hier', 'mehr', 'weiterlesen', 'mehr erfahren', 'klicken sie hier', 'link'],
        'en' => ['here', 'more', 'read more', 'click here', 'link'],
    ];

    public function id(): string
    {
        return 'content.link_text';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $code = strtolower(substr($c->language, 0, 2));
        $vague = self::VAGUE[$code] ?? array_merge(self::VAGUE['de'], self::VAGUE['en']);
        $out = [];
        foreach ($doc->links($main->element) as $l) {
            $text = trim($l->text);
            if ($text === '') {
                continue;
            }
            if (in_array(self::normalize($text), $vague, true) || self::isUrl($text, $l->href)) {
                $out[] = $this->finding(Severity::Warning, 'vague', ['text' => $text], $text, FixTarget::CONTENT, $l->context, slice: $l->slice, draft: $this->draft($l->href, $vague, $c));
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }

    /**
     * Linkziel-Label als Textvorschlag, nur für eine erreichbare interne Seite und nur, wenn es selbst aussagekräftig ist.
     *
     * @param list<string> $vague
     */
    private function draft(string $href, array $vague, CheckContext $c): ?string
    {
        $target = $c->links->resolve($href);
        if ($target->kind !== LinkKind::InternalOnline || $target->page === null) {
            return null;
        }
        $label = trim($target->page->label);
        if ($label === '' || in_array(self::normalize($label), $vague, true)) {
            return null;
        }

        return $label;
    }

    private static function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private static function isUrl(string $text, string $href): bool
    {
        return $text === $href || preg_match('~^(https?://|www\.)\S+$~i', $text) === 1;
    }
}
