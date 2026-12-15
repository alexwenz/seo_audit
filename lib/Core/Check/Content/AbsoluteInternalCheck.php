<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Content;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\FixTarget;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

final class AbsoluteInternalCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'content.absolute_internal';
    }

    public function group(): Group
    {
        return Group::Content;
    }

    public function weight(): int
    {
        return 1;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $current = strtolower($c->currentHost);
        $own = array_map('strtolower', $c->ownHosts);
        $out = [];
        foreach ($doc->links($main->element) as $l) {
            if (preg_match('~^(https?:)?//~i', $l->href) !== 1) {
                continue;
            }
            $host = parse_url(str_starts_with($l->href, '//') ? 'https:' . $l->href : $l->href, PHP_URL_HOST);
            if (!is_string($host) || $host === '') {
                continue;
            }
            $host = strtolower($host);
            if ($host === $current) {
                $out[] = $this->finding(Severity::Info, 'absolute', [], $l->href, FixTarget::CONTENT, $l->context, slice: $l->slice);
            } elseif (in_array($host, $own, true)) {
                $out[] = $this->finding(Severity::Warning, 'other_host', ['host' => $host], $l->href, FixTarget::CONTENT, $l->context, slice: $l->slice);
            }
        }

        return $out === [] ? [$this->finding(Severity::Ok, 'ok')] : $out;
    }
}
