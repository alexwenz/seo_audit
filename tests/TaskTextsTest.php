<?php

declare(strict_types=1);

namespace SeoAudit\Tests;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\DefaultChecks;

/** Jede eigene Prüfung des Addons hat auf der Seite „Aufgaben“ einen Titel und einen Satz, was zu tun ist. */
final class TaskTextsTest extends TestCase
{
    public function testEveryCheckHasTitleAndHowTo(): void
    {
        $lang = (string) file_get_contents(__DIR__ . '/../lang/de_de.lang');
        $checks = DefaultChecks::all();
        self::assertNotEmpty($checks);
        $missing = [];
        foreach ($checks as $check) {
            $key = 'seo_audit_task_' . str_replace('.', '_', $check->id());
            foreach ([$key, $key . '_howto'] as $name) {
                if (preg_match('/^' . preg_quote($name, '/') . ' = \S/m', $lang) !== 1) {
                    $missing[] = $name;
                }
            }
        }
        self::assertSame([], $missing);
    }
}
