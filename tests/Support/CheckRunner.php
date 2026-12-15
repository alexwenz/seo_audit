<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Support;

use PHPUnit\Framework\Assert;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckContext;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Html\Document;
use SeoAudit\Core\PageSnapshot;

/** Runs one check against an HTML snippet and verifies that every message key exists in the lang file. */
final class CheckRunner
{
    /** @return non-empty-list<Finding> */
    public static function run(CheckInterface $check, string $body, ?CheckContext $c = null, string $head = '', bool $wrapInMain = true): array
    {
        $inner = $wrapInMain ? '<main>' . $body . '</main>' : $body;
        $html = '<!doctype html><html lang="de"><head><title>T</title>' . $head . '</head><body>' . $inner . '</body></html>';
        $doc = Document::fromHtml($html);
        $c ??= ContextBuilder::create()->build();
        $res = $check->run($doc, $doc->main($c->mainSelector), new PageSnapshot('https://example.test/seite', $html, 200), $c);
        self::assertKeys($res);

        return $res;
    }

    /** @param list<Finding> $findings */
    public static function assertKeys(array $findings): void
    {
        static $keys = null;
        if ($keys === null) {
            $keys = [];
            foreach (file(__DIR__ . '/../../lang/de_de.lang', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $pos = strpos($line, ' = ');
                if ($pos !== false) {
                    $keys[substr($line, 0, $pos)] = substr($line, $pos + 3);
                }
            }
        }
        foreach ($findings as $f) {
            Assert::assertArrayHasKey($f->messageKey, $keys, 'missing lang key ' . $f->messageKey);
            // Jeder Platzhalter {n} braucht einen Param an Position n, sonst erscheint er wörtlich.
            if (preg_match_all('/\{(\d+)\}/', $keys[$f->messageKey], $m) > 0) {
                Assert::assertLessThan(
                    count($f->params),
                    max(array_map('intval', $m[1])),
                    $f->messageKey . ' hat Platzhalter ohne Param',
                );
            }
        }
    }
}
