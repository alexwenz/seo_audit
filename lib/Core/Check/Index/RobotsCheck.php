<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Index;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class RobotsCheck implements CheckInterface
{
    public function id(): string
    {
        return 'index.robots';
    }

    public function group(): Group
    {
        return Group::Index;
    }

    public function weight(): int
    {
        return 5;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return $c->autoIndex;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        if (!self::isNoindex($doc->robots())) {
            return [new Finding($this->id(), Severity::Ok, 'seo_audit_index_robots_ok')];
        }
        if ($c->intentionalNoindex) {
            return [new Finding($this->id(), Severity::Info, 'seo_audit_index_robots_noindex_intentional')];
        }

        return [new Finding($this->id(), Severity::Blocker, 'seo_audit_index_robots_noindex', [], null, FixTarget::SEO_META)];
    }

    public static function isNoindex(?string $robots): bool
    {
        if ($robots === null) {
            return false;
        }
        foreach (explode(',', strtolower($robots)) as $token) {
            $token = trim($token);
            if ($token === 'noindex' || $token === 'none') {
                return true;
            }
        }

        return false;
    }
}
