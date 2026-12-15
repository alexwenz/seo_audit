<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Meta;

use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\Html\MainArea;
use SeoAudit\Core\PageSnapshot;
use SeoAudit\Core\Severity;

/** Params von wrong: found, expected. */
final class HtmlLangCheck implements CheckInterface
{
    public function id(): string
    {
        return 'meta.html_lang';
    }

    public function group(): Group
    {
        return Group::Meta;
    }

    public function weight(): int
    {
        return 2;
    }

    public function statusDependent(CheckContext $c): bool
    {
        return false;
    }

    public function run(Document $doc, MainArea $main, PageSnapshot $page, CheckContext $c): array
    {
        $lang = $doc->htmlLang();
        if ($lang === null || $lang === '') {
            return [new Finding($this->id(), Severity::Error, 'seo_audit_meta_html_lang_missing')];
        }
        if (self::primary($lang) !== self::primary($c->clangCode)) {
            return [new Finding($this->id(), Severity::Error, 'seo_audit_meta_html_lang_wrong', ['found' => $lang, 'expected' => $c->clangCode])];
        }

        return [new Finding($this->id(), Severity::Ok, 'seo_audit_meta_html_lang_ok', ['lang' => $lang])];
    }

    private static function primary(string $code): string
    {
        return strtolower(preg_split('/[-_]/', trim($code))[0]);
    }
}
