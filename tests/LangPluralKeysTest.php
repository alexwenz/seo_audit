<?php

declare(strict_types=1);

namespace SeoAudit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Jeder Mengentext braucht Grundschlüssel und Einzahlfassung (_one) in jeder Sprachdatei. */
final class LangPluralKeysTest extends TestCase
{
    /** @return array<string, true> */
    private static function langKeys(string $lang): array
    {
        $keys = [];
        foreach (file(__DIR__ . '/../lang/' . $lang . '.lang', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_contains($line, ' = ')) {
                $keys[trim(explode(' = ', $line, 2)[0])] = true;
            }
        }

        return $keys;
    }

    /** @return list<string> */
    private static function sources(): array
    {
        $files = [];
        foreach (['lib', 'pages', 'fragments'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $files;
    }

    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        return ['de_de' => ['de_de'], 'en_gb' => ['en_gb']];
    }

    #[DataProvider('languages')]
    public function testPluralCallsHaveBothKeys(string $lang): void
    {
        $keys = self::langKeys($lang);
        $found = 0;
        foreach (self::sources() as $source) {
            preg_match_all("/Display::plural\([^,]+,\s*'([a-z0-9_]+)'\)/", $source, $m);
            foreach ($m[1] as $base) {
                ++$found;
                self::assertArrayHasKey($base, $keys, $base);
                self::assertArrayHasKey($base . '_one', $keys, $base . '_one');
            }
        }
        self::assertGreaterThan(0, $found);
    }

    #[DataProvider('languages')]
    public function testLiteralOneKeysExist(string $lang): void
    {
        // Einzahlschlüssel, die direkt (z. B. für data-text-*-one) genannt werden.
        $keys = self::langKeys($lang);
        foreach (self::sources() as $source) {
            preg_match_all("/'(seo_audit_[a-z0-9_]+_one)'/", $source, $m);
            foreach ($m[1] as $key) {
                self::assertArrayHasKey($key, $keys, $key);
            }
        }
    }
}
