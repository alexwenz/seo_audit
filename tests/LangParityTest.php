<?php

declare(strict_types=1);

namespace SeoAudit\Tests;

use PHPUnit\Framework\TestCase;

/** de_de und en_gb haben dieselben Schlüssel in derselben Reihenfolge und dieselben Platzhalter. */
final class LangParityTest extends TestCase
{
    /** @return array<string, string> Schlüssel => Wert in Dateireihenfolge */
    private static function read(string $lang): array
    {
        $out = [];
        foreach (file(__DIR__ . '/../lang/' . $lang . '.lang', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (preg_match('/^(\S+)\s*=\s*(.*)$/u', $line, $m) === 1) {
                self::assertArrayNotHasKey($m[1], $out, $lang . ': ' . $m[1] . ' doppelt');
                $out[$m[1]] = $m[2];
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function placeholders(string $value): array
    {
        preg_match_all('/\{\d+\}/', $value, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    }

    public function testSameKeys(): void
    {
        $de = self::read('de_de');
        $en = self::read('en_gb');
        self::assertNotEmpty($de);
        self::assertSame([], array_values(array_diff(array_keys($de), array_keys($en))), 'fehlt in en_gb');
        self::assertSame([], array_values(array_diff(array_keys($en), array_keys($de))), 'fehlt in de_de');
        self::assertSame(array_keys($de), array_keys($en), 'Reihenfolge');
    }

    public function testSamePlaceholders(): void
    {
        $en = self::read('en_gb');
        foreach (self::read('de_de') as $key => $value) {
            self::assertSame(self::placeholders($value), self::placeholders($en[$key] ?? ''), $key);
        }
    }

    public function testNoGermanInEnglish(): void
    {
        foreach (self::read('en_gb') as $key => $value) {
            self::assertDoesNotMatchRegularExpression('/[äöüÄÖÜß„“]/u', $value, $key);
            self::assertNotSame('', trim($value), $key);
        }
    }
}
