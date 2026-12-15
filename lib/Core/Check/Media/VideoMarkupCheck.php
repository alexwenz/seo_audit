<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Media;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\Check\Geo\JsonLdNodes;
use SeoAudit\Core\Check\StructuredTypes;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Videos im Hauptbereich (video, YouTube, Vimeo) brauchen die Auszeichnung „VideoObject“. */
final class VideoMarkupCheck extends AbstractCheck
{
    private const EMBED = '~youtube\.com/embed|youtube-nocookie\.com/embed|player\.vimeo\.com~i';

    public function id(): string
    {
        return 'media.video_markup';
    }

    public function group(): Group
    {
        return Group::Media;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if ($c->restricted) {
            return [new Finding($this->id(), Severity::Na, 'seo_audit_na_restricted')];
        }
        $count = 0;
        foreach ($doc->elements($main->element, 'video') as $el) {
            if (!$doc->isHidden($el) && !self::isBackgroundVideo($el)) {
                ++$count;
            }
        }
        foreach ($doc->elements($main->element, 'iframe') as $el) {
            if (!$doc->isHidden($el)
                && (preg_match(self::EMBED, $el->getAttribute('src')) === 1 || preg_match(self::EMBED, $el->getAttribute('data-src')) === 1)) {
                ++$count;
            }
        }
        if ($count === 0) {
            return [$this->finding(Severity::Na, 'na')];
        }
        if (StructuredTypes::has(StructuredTypes::present($doc), ['VideoObject'])) {
            return [$this->finding(Severity::Ok, 'ok')];
        }

        if (JsonLdNodes::parse($doc->jsonLd())['invalid'] !== []) {
            // Der ungültige Block ist schon als Blocker gemeldet.
            return [$this->finding(Severity::Na, 'invalid_block')];
        }

        return [$this->finding(Severity::Warning, 'warning', ['count' => $count])];
    }

    /** Hintergrundvideo: autoplay und muted, aber ohne Bedienelemente. */
    private static function isBackgroundVideo(\DOMElement $el): bool
    {
        return $el->hasAttribute('autoplay') && $el->hasAttribute('muted') && !$el->hasAttribute('controls');
    }
}
