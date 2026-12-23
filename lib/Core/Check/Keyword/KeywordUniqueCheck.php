<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Keyword;

use SeoAudit\Core\Check\AbstractCheck;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\OtherPages;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Params: keyword, count. Locator und pages: die anderen Seiten. */
final class KeywordUniqueCheck extends AbstractCheck
{
    public function id(): string
    {
        return 'keyword.unique';
    }

    public function group(): Group
    {
        return Group::Keyword;
    }

    public function weight(): int
    {
        return 2;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $others = $c->site->pagesWithKeyword((string) $c->keyword);
        if ($others === []) {
            return [$this->finding(Severity::Ok, 'ok', ['keyword' => $c->keyword])];
        }
        $params = ['keyword' => $c->keyword, 'count' => count($others)];
        $names = OtherPages::names($others);
        $keys = OtherPages::keys($others);
        if ($c->offline) {
            // Nicht öffentlich, also noch keine Konkurrenz: Das Ok hält das Gewicht in der Rechnung, der Hinweis nennt die andere Seite.
            return [
                $this->finding(Severity::Ok, 'ok_offline'),
                $this->finding(Severity::Info, 'offline', $params, $names, pages: $keys),
            ];
        }

        return [$this->finding(Severity::Warning, 'duplicate', $params, $names, pages: $keys)];
    }
}
