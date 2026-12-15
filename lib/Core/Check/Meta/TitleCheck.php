<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Meta;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;
use SeoAudit\Core\Text\PixelWidth;

/** Params der Meldungen too_short/too_long: pixel, chars, min, max. */
final class TitleCheck implements CheckInterface
{
    public function id(): string
    {
        return 'meta.title';
    }

    public function group(): Group
    {
        return Group::Meta;
    }

    public function weight(): int
    {
        return 5;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return false;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $title = $doc->title();
        if ($title === null || $title === '') {
            return [new Finding($this->id(), Severity::Blocker, 'seo_audit_meta_title_missing', [], null, FixTarget::SEO_META)];
        }
        $px = PixelWidth::title($title);
        $params = ['pixel' => $px, 'chars' => mb_strlen($title), 'min' => $c->thresholds->titleMinPx, 'max' => $c->thresholds->titleMaxPx];
        if ($px < $c->thresholds->titleMinPx) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_title_too_short', $params, $title, FixTarget::SEO_META)];
        }
        if ($px > $c->thresholds->titleMaxPx) {
            return [new Finding($this->id(), Severity::Warning, 'seo_audit_meta_title_too_long', $params, $title, FixTarget::SEO_META)];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_meta_title_ok', $params)];
    }
}
