<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Meta;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\Intro;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\Excerpt;
use SeoAudit\Core\Text\PixelWidth;

/** Params der Meldungen too_short/too_long: pixel, chars, min, max. */
final class DescriptionCheck implements CheckInterface
{
    public function id(): string
    {
        return 'meta.description';
    }

    public function group(): Group
    {
        return Group::Meta;
    }

    public function weight(): int
    {
        return 4;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return false;
    }

    /** Entwurf, der auch die Pixelgrenze der Längenprüfung einhält; Excerpt rechnet nur in Zeichen. */
    private function draft(string $intro, CheckContext $c): ?string
    {
        $min = 50;
        for ($max = 155; $max >= $min; $max -= 5) {
            $draft = Excerpt::description($intro, $max, $min, $c->language);
            if ($draft === null || PixelWidth::description($draft) <= $c->thresholds->descMaxPx) {
                return $draft;
            }
        }

        return null;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $desc = $doc->meta('description');
        if ($desc === null || $desc === '') {
            $intro = Intro::candidates($doc, $main)[0]['text'] ?? null;
            $draft = $intro !== null ? $this->draft($intro, $c) : null;

            return [new Finding($this->id(), Severity::Error, 'seo_audit_meta_description_missing', [], null, FixTarget::SEO_META, draft: $draft)];
        }
        $px = PixelWidth::description($desc);
        $params = ['pixel' => $px, 'chars' => mb_strlen($desc), 'min' => $c->thresholds->descMinPx, 'max' => $c->thresholds->descMaxPx];
        if ($px < $c->thresholds->descMinPx) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_description_too_short', $params, $desc, FixTarget::SEO_META)];
        }
        if ($px > $c->thresholds->descMaxPx) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_description_too_long', $params, $desc, FixTarget::SEO_META)];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_meta_description_ok', $params)];
    }
}
