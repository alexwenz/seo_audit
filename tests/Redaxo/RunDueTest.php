<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoAudit\Core\Scorer;
use SeoAudit\Redaxo\Run;

/** Auswahl des Laufs „Neue und geänderte Seiten“. */
final class RunDueTest extends TestCase
{
    /** @param array<string, mixed> $change */
    private static function row(array $change = []): array
    {
        return $change + [
            'state' => 'ok', 'checked_at' => '2026-12-01 03:00:00', 'fingerprint' => 'a',
            'score_version' => (string) Scorer::VERSION, 'keywords_version' => 'k',
        ];
    }

    public function testUnchangedPageIsNotDue(): void
    {
        self::assertFalse(Run::isDue(self::row(), 'a', 'k'));
        self::assertFalse(Run::isDue(self::row(['state' => 'redirect', 'keywords_version' => '']), 'a', 'k'));
        // Nicht erreichbar: kommt über Run::retries() dran, nicht bei jedem Lauf.
        self::assertFalse(Run::isDue(self::row(['state' => 'unreachable', 'keywords_version' => '']), 'a', 'k'));
    }

    /** @return array<string, array{array<string, mixed>|null}> */
    public static function dueRows(): array
    {
        return [
            'neu' => [null],
            'nur vorgemerkt' => [self::row(['checked_at' => null])],
            'geändert' => [self::row(['fingerprint' => 'b'])],
            'nicht erreichbar und geändert' => [self::row(['state' => 'unreachable', 'fingerprint' => 'b'])],
            'alte Bewertung' => [self::row(['score_version' => '0'])],
            'andere Keyword-Liste' => [self::row(['keywords_version' => 'alt'])],
        ];
    }

    /** @param array<string, mixed>|null $row */
    #[DataProvider('dueRows')]
    public function testDue(?array $row): void
    {
        self::assertTrue(Run::isDue($row, 'a', 'k'));
    }

    public function testRotationTakesOldestFirst(): void
    {
        $checked = ['x' => '2026-12-03 03:00:00', 'y' => '2026-12-01 03:00:00', 'z' => '2026-12-02 03:00:00'];
        self::assertSame(['y'], Run::rotation($checked, 30));
        self::assertSame(['y', 'z'], Run::rotation($checked, 31));
        self::assertSame(['y', 'z', 'x'], Run::rotation($checked, 5000));
        self::assertSame([], Run::rotation([], 5000));
    }

    public function testRetriesAreLimitedAndTakeOldestFirst(): void
    {
        $failed = [];
        for ($i = 0; $i < 1700; ++$i) {
            $failed['p' . $i] = sprintf('2026-12-01 %02d:%02d:00', intdiv(1699 - $i, 60) % 24, (1699 - $i) % 60);
        }
        self::assertCount(170, Run::retries($failed, 5100));
        self::assertCount(Run::RETRY_MIN, Run::retries($failed, 100));
        self::assertSame(['b', 'a'], Run::retries(['a' => '2026-12-02 03:00:00', 'b' => '2026-12-01 03:00:00'], 20));
        self::assertSame([], Run::retries([], 5000));
    }

    public function testEveryPageIsCheckedWithinAllRounds(): void
    {
        $checked = [];
        for ($i = 0; $i < 100; ++$i) {
            $checked['p' . $i] = '2026-01-01 00:00:00';
        }
        for ($run = 1; $run <= Run::ROUNDS; ++$run) {
            foreach (Run::rotation($checked, 100) as $key) {
                $checked[$key] = sprintf('2026-02-%02d 00:00:00', $run);
            }
        }
        self::assertNotContains('2026-01-01 00:00:00', $checked);
    }
}
