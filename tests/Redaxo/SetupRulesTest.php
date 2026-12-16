<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\Setup\Row;
use SeoAudit\Redaxo\Setup\Rules;
use SeoAudit\Redaxo\Setup\State;

final class SetupRulesTest extends TestCase
{
    public function testCronState(): void
    {
        $now = strtotime('2026-12-16 12:00:00');
        $job = static fn (int $status, ?string $next): array => ['status' => $status, 'nexttime' => $next];
        self::assertSame('missing', Rules::cronState(null, null, $now));
        self::assertSame('inactive', Rules::cronState($job(0, null), false, $now));
        self::assertSame('failed', Rules::cronState($job(1, '2026-12-17 03:00:00'), false, $now));
        self::assertSame('overdue', Rules::cronState($job(1, '2026-12-14 03:00:00'), true, $now));
        self::assertSame('overdue', Rules::cronState($job(1, null), null, $now));
        self::assertSame('ok', Rules::cronState($job(1, '2026-12-15 03:00:00'), true, $now));
        self::assertSame('ok', Rules::cronState($job(1, '2026-12-17 03:00:00'), null, $now));
    }

    public function testLog(): void
    {
        $now = strtotime('2026-12-16 12:00:00');
        $entry = static fn (string $id, bool $success, string $env, int $days): array
            => ['time' => $now - $days * 86400, 'id' => $id, 'success' => $success, 'environment' => $env];
        self::assertTrue(Rules::serverCronSeen([$entry('3', false, 'console', 29)], $now));
        self::assertFalse(Rules::serverCronSeen([$entry('3', true, 'console', 31)], $now));
        self::assertFalse(Rules::serverCronSeen([$entry('3', true, 'backend', 1), $entry('3', true, 'backend_manual', 1)], $now));
        self::assertFalse(Rules::serverCronSeen([], $now));
        // neuester Eintrag dieses Jobs zählt, fremde IDs nicht
        self::assertTrue(Rules::lastSuccess([$entry('7', false, 'console', 0), $entry('3', true, 'console', 1), $entry('3', false, 'console', 2)], 3));
        self::assertNull(Rules::lastSuccess([$entry('7', false, 'console', 0), $entry('--', false, 'console', 0)], 3));
    }

    public function testRedirect(): void
    {
        $origins = ['https://beispiel.de', 'https://www.beispiel.de'];
        self::assertTrue(Rules::redirectIsLocal('https://beispiel.de/', '/de/', $origins));
        self::assertTrue(Rules::redirectIsLocal('https://beispiel.de/', 'https://www.beispiel.de/de/', $origins));
        self::assertFalse(Rules::redirectIsLocal('https://beispiel.de/', 'https://www.beispiel.de/', $origins), 'nur Host geändert');
        self::assertFalse(Rules::redirectIsLocal('http://beispiel.de/', 'https://beispiel.de', $origins), 'nur Schema geändert');
        self::assertFalse(Rules::redirectIsLocal('https://beispiel.de/', 'https://login.fremd.de/de/', $origins));
        self::assertFalse(Rules::redirectIsLocal('https://beispiel.de/', '//fremd.de/de/', $origins));
        self::assertFalse(Rules::redirectIsLocal('https://beispiel.de/', '', $origins));
        self::assertTrue(Rules::redirectIsLocal('https://beispiel.de/', '/?lang=de', $origins), 'Sprachweiche über Parameter');
        self::assertFalse(Rules::redirectIsLocal('https://beispiel.de/', '/', $origins), 'Schleife');
    }

    public function testStablePath(): void
    {
        $yes = static fn (string $path): bool => true;
        $no = static fn (string $path): bool => false;
        self::assertSame('/var/www/current/bin/console', Rules::stablePath('/var/www/releases/42/bin/console', $yes));
        self::assertSame('/var/www/releases/42/bin/console', Rules::stablePath('/var/www/releases/42/bin/console', $no));
        self::assertSame('/var/www/html/bin/console', Rules::stablePath('/var/www/html/bin/console', $yes));
        self::assertSame('D:\\web\\current\\bin\\console', Rules::stablePath('D:\\web\\releases\\7\\bin\\console', $yes));
    }

    public function testGrantPerm(): void
    {
        $new = Rules::grantPerm('{"general":"|media[]|","options":null,"structure":"all"}', 'seo_audit[]');
        self::assertSame(['general' => '|media[]|seo_audit[]|', 'options' => null, 'structure' => 'all'], json_decode((string) $new, true));
        self::assertSame('|seo_audit[]|', json_decode((string) Rules::grantPerm('{"general":null,"structure":"|4|"}', 'seo_audit[]'), true)['general']);
        self::assertNull(Rules::grantPerm('{"general":"|seo_audit[]|","structure":"all"}', 'seo_audit[]'));
        self::assertNull(Rules::grantPerm('{"general":"|media[]|","structure":null}', 'seo_audit[]'));
        foreach ([null, '', 'kaputt', '[]', '"x"'] as $raw) {
            self::assertNull(Rules::grantPerm($raw, 'seo_audit[]'));
        }
    }

    public function testProtectedAreas(): void
    {
        self::assertSame(['categories' => [5], 'singles' => 1], Rules::protectedAreas([
            ['id' => 5, 'path' => '|', 'isCategory' => true],
            ['id' => 9, 'path' => '|5|', 'isCategory' => true],    // liegt schon in 5
            ['id' => 11, 'path' => '|5|9|', 'isCategory' => false], // liegt schon in 5
            ['id' => 20, 'path' => '|2|', 'isCategory' => false],
        ]));
        self::assertSame(['categories' => [], 'singles' => 0], Rules::protectedAreas([]));
    }

    public function testExitCode(): void
    {
        $cron = new Row('cron', State::Open, '');
        self::assertSame(0, Rules::exitCode([new Row('server', State::Ok, ''), new Row('roles', State::Hint, ''), new Row('import', State::Open, ''), new Row('protected', State::Question, '')], false));
        self::assertSame(1, Rules::exitCode([$cron], false));
        self::assertSame(0, Rules::exitCode([$cron], true));
        self::assertSame(1, Rules::exitCode([new Row('site', State::Problem, '')], true));
        self::assertSame(0, Rules::exitCode([new Row('cron', State::Hint, '', true)], false));
    }
}
