<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\CheckOutcome;
use SeoAudit\Core\Finding;
use SeoAudit\Core\Group;
use SeoAudit\Core\Scorer;
use SeoAudit\Core\Severity;

final class ScorerTest extends TestCase
{
    private function o(string $id, int $w, Severity $s, Group $g = Group::Content): CheckOutcome
    {
        return new CheckOutcome($id, $g, $w, $s);
    }

    public function testWeighted(): void
    {
        $score = Scorer::score([
            $this->o('a', 5, Severity::Ok),
            $this->o('b', 3, Severity::Warning),
            $this->o('c', 2, Severity::Error),
        ]);
        $this->assertSame(65, $score);
    }

    public function testBlockerCap(): void
    {
        $score = Scorer::score([$this->o('a', 10, Severity::Ok), $this->o('b', 1, Severity::Blocker)]);
        $this->assertSame(49, $score);
    }

    public function testOnlyNa(): void
    {
        $outcomes = [$this->o('a', 5, Severity::Na), $this->o('b', 3, Severity::Info, Group::Geo)];
        $this->assertNull(Scorer::score($outcomes));
        $this->assertSame(['seo' => 'grey', 'readability' => 'grey', 'geo' => 'grey'], Scorer::lights($outcomes));
        $this->assertNull(Scorer::score([]));
    }

    public function testLights(): void
    {
        $lights = Scorer::lights([
            $this->o('a', 1, Severity::Warning, Group::Meta),
            $this->o('b', 1, Severity::Ok, Group::Content),
        ]);
        $this->assertSame('yellow', $lights['seo']);
        $this->assertSame('grey', $lights['geo']);
        $this->assertSame('grey', $lights['readability']);
    }

    public function testRedAndGreen(): void
    {
        $lights = Scorer::lights([
            $this->o('a', 1, Severity::Ok, Group::Meta),
            $this->o('b', 1, Severity::Error, Group::Index),
            $this->o('c', 1, Severity::Ok, Group::Readability),
            $this->o('d', 1, Severity::Info, Group::Readability),
        ]);
        $this->assertSame('red', $lights['seo']);
        $this->assertSame('green', $lights['readability']);
    }

    public function testAreaScores(): void
    {
        $r = Scorer::report([
            $this->o('a', 5, Severity::Ok, Group::Meta),
            $this->o('a2', 5, Severity::Ok, Group::Meta),
            $this->o('b', 3, Severity::Warning, Group::Content),
            $this->o('c', 2, Severity::Error, Group::Readability),
            $this->o('c2', 2, Severity::Error, Group::Readability),
            $this->o('c3', 2, Severity::Error, Group::Readability),
        ], []);
        $this->assertSame(['seo' => 88, 'readability' => 0, 'geo' => null], $r->areas);
    }

    public function testAreaNeedsThreeCountedChecks(): void
    {
        $two = Scorer::report([
            $this->o('a', 2, Severity::Ok, Group::Geo),
            $this->o('b', 2, Severity::Ok, Group::Geo),
            $this->o('c', 2, Severity::Na, Group::Geo),
            $this->o('d', 2, Severity::Na, Group::Geo),
        ], []);
        $this->assertNull($two->areas['geo']);

        $three = Scorer::report([
            $this->o('a', 2, Severity::Ok, Group::Geo),
            $this->o('b', 2, Severity::Ok, Group::Geo),
            $this->o('c', 2, Severity::Warning, Group::Geo),
        ], []);
        $this->assertSame(83, $three->areas['geo']);
    }

    public function testAreaCounts(): void
    {
        $counts = Scorer::areaCounts([
            $this->o('a', 2, Severity::Ok, Group::Geo),
            $this->o('b', 2, Severity::Warning, Group::Geo),
            $this->o('c', 2, Severity::Na, Group::Geo),
            $this->o('d', 0, Severity::Info, Group::Geo),
        ]);
        $this->assertSame(['counted' => 2, 'total' => 3], $counts['geo']);
        $this->assertSame(['counted' => 0, 'total' => 0], $counts['seo']);
        $this->assertSame(['counted' => 0, 'total' => 0], $counts['readability']);
    }

    public function testTotalScoreIgnoresAreaMinimum(): void
    {
        $r = Scorer::report([
            $this->o('a', 2, Severity::Ok, Group::Meta),
            $this->o('b', 2, Severity::Warning, Group::Meta),
        ], []);
        $this->assertSame(75, $r->score);
        $this->assertNull($r->areas['seo']);
    }

    /** @return list<CheckOutcome> */
    private function plain(): array
    {
        return [
            $this->o('a', 5, Severity::Ok),
            $this->o('b', 3, Severity::Warning),
            $this->o('c', 2, Severity::Error),
        ];
    }

    public function testImpactPlain(): void
    {
        $r = Scorer::report($this->plain(), []);
        $this->assertSame(65, $r->score);
        $this->assertSame(15, $r->impacts['b']->impact);
        $this->assertSame(20, $r->impacts['c']->impact);
        $this->assertSame(0, $r->impacts['a']->impact);
        $this->assertSame(20, $r->gain);
        $this->assertSame(2, $r->openCount);
        $this->assertSame('c', $r->top?->checkId);
        $this->assertSame(20, $r->top?->impact);
    }

    public function testInvariantWithoutBlocker(): void
    {
        // Ohne Fehler und Blocker gilt: Punktzahl + Hebel = Punktzahl nach der Behebung.
        $outcomes = [
            $this->o('a', 5, Severity::Ok),
            $this->o('b', 3, Severity::Warning),
            $this->o('c', 2, Severity::Warning),
        ];
        $r = Scorer::report($outcomes, []);
        foreach ($outcomes as $i => $x) {
            if ($x->worst === Severity::Ok) {
                continue;
            }
            $fixed = $outcomes;
            $fixed[$i] = $this->o($x->checkId, $x->weight, Severity::Ok);
            $this->assertSame($r->score + $r->impacts[$x->checkId]->impact, Scorer::score($fixed));
        }
    }

    public function testImpactWithSingleBlocker(): void
    {
        $r = Scorer::report([
            $this->o('a', 10, Severity::Ok),
            $this->o('b', 2, Severity::Warning),
            $this->o('c', 3, Severity::Blocker),
        ], []);
        $this->assertSame(49, $r->score);
        $this->assertSame(44, $r->impacts['c']->impact);
        $this->assertSame(7, $r->impacts['b']->impact);
        $this->assertSame(['c'], $r->blockers);
    }

    public function testTwoBlockers(): void
    {
        $r = Scorer::report([
            $this->o('a', 10, Severity::Ok),
            $this->o('c', 3, Severity::Blocker),
            $this->o('d', 2, Severity::Blocker),
        ], []);
        $this->assertSame(51, $r->impacts['c']->impact);
        $this->assertSame(51, $r->impacts['d']->impact);
        $this->assertSame(['c', 'd'], $r->blockers);
    }

    public function testOnlyBlockerOpen(): void
    {
        $r = Scorer::report([
            $this->o('a', 10, Severity::Ok),
            $this->o('c', 3, Severity::Blocker),
        ], []);
        $this->assertSame(51, $r->impacts['c']->impact);
        foreach ($r->impacts as $impact) {
            $this->assertGreaterThanOrEqual(0, $impact->impact);
        }
    }

    public function testTopLeverTieBreak(): void
    {
        // Gleicher Hebel: Warning mit Gewicht 4 (2 von 10 Punkten) und Error mit Gewicht 2.
        $r = Scorer::report([
            $this->o('w', 4, Severity::Warning),
            $this->o('e', 2, Severity::Error),
            $this->o('ok', 4, Severity::Ok),
        ], []);
        $this->assertSame($r->impacts['w']->impact, $r->impacts['e']->impact);
        $this->assertSame('e', $r->top?->checkId);

        // Gleicher Hebel, gleiche Schwere, gleiches Gewicht: checkId aufsteigend.
        $r = Scorer::report([
            $this->o('y', 2, Severity::Error),
            $this->o('x', 2, Severity::Error),
            $this->o('ok', 6, Severity::Ok),
        ], []);
        $this->assertSame('x', $r->top?->checkId);
    }

    public function testTopLeverWeightTieBreak(): void
    {
        // Gleiche Schwere, gleicher gerundeter Hebel (1), unterschiedliches Gewicht: das höhere gewinnt, nicht die checkId.
        $r = Scorer::report([
            $this->o('x', 3, Severity::Error),
            $this->o('y', 4, Severity::Error),
            $this->o('ok', 400, Severity::Ok),
        ], []);
        $this->assertSame($r->impacts['x']->impact, $r->impacts['y']->impact);
        $this->assertGreaterThan(0, $r->impacts['y']->impact);
        $this->assertSame('y', $r->top?->checkId);
    }

    public function testCompareImpacts(): void
    {
        $mk = static fn (string $id, Severity $s, int $w, int $i): CheckImpact => new CheckImpact($id, Group::Meta, $w, $s, $i, 0.0);
        $this->assertLessThan(0, Scorer::compareImpacts($mk('b', Severity::Error, 1, 5), $mk('a', Severity::Error, 9, 3)));
        $this->assertLessThan(0, Scorer::compareImpacts($mk('b', Severity::Error, 1, 5), $mk('a', Severity::Warning, 9, 5)));
        $this->assertLessThan(0, Scorer::compareImpacts($mk('b', Severity::Error, 4, 5), $mk('a', Severity::Error, 2, 5)));
        $this->assertLessThan(0, Scorer::compareImpacts($mk('a', Severity::Error, 2, 5), $mk('b', Severity::Error, 2, 5)));
        $this->assertSame(0, Scorer::compareImpacts($mk('a', Severity::Error, 2, 5), $mk('a', Severity::Error, 2, 5)));
    }

    public function testInvariantWithBlockers(): void
    {
        $outcomes = [
            $this->o('a', 10, Severity::Ok),
            $this->o('b', 2, Severity::Warning),
            $this->o('e', 4, Severity::Error),
            $this->o('c', 3, Severity::Blocker),
        ];
        $r = Scorer::report($outcomes, []);
        $blockersOk = array_map(
            fn (CheckOutcome $o): CheckOutcome => $o->worst === Severity::Blocker ? $this->o($o->checkId, $o->weight, Severity::Ok) : $o,
            $outcomes,
        );
        $base = Scorer::score($blockersOk);
        foreach (['b', 'e'] as $id) {
            $fixed = array_map(
                fn (CheckOutcome $o): CheckOutcome => $o->checkId === $id ? $this->o($o->checkId, $o->weight, Severity::Ok) : $o,
                $blockersOk,
            );
            $this->assertSame($base + $r->impacts[$id]->impact, Scorer::score($fixed));
            $this->assertGreaterThan(0, $r->impacts[$id]->impact);
        }
    }

    public function testErrorCap(): void
    {
        // Ohne Deckel 91; ein offener Fehler hält die Zahl unter Grün.
        $this->assertSame(Scorer::ERROR_CAP, Scorer::score([$this->o('a', 10, Severity::Ok), $this->o('e', 1, Severity::Error)]));
        $this->assertSame(79, Scorer::ERROR_CAP);
        // Liegt die Zahl ohnehin darunter, bleibt sie.
        $this->assertSame(65, Scorer::score($this->plain()));
        // Ein Blocker deckelt tiefer.
        $this->assertSame(49, Scorer::score([$this->o('a', 10, Severity::Ok), $this->o('e', 1, Severity::Error), $this->o('b', 1, Severity::Blocker)]));
    }

    public function testErrorCapsArea(): void
    {
        $r = Scorer::report([
            $this->o('m', 1, Severity::Error, Group::Meta),
            $this->o('s', 10, Severity::Ok, Group::Content),
            $this->o('s2', 10, Severity::Ok, Group::Content),
            $this->o('r', 5, Severity::Ok, Group::Readability),
            $this->o('r2', 5, Severity::Ok, Group::Readability),
            $this->o('r3', 5, Severity::Ok, Group::Readability),
        ], []);
        $this->assertSame(79, $r->areas['seo']);
        $this->assertSame(100, $r->areas['readability']);
        $this->assertSame(79, $r->score);
    }

    public function testTwoErrorsEachShowTheirLever(): void
    {
        // Ohne Deckel 91; jeder Fehler allein brächte wegen des anderen nichts. Hebel wie bei Blockern:
        // so gerechnet, als wäre der andere schon behoben (95 gedeckelt auf 79 -> 100).
        $r = Scorer::report([
            $this->o('a', 20, Severity::Ok),
            $this->o('e1', 1, Severity::Error),
            $this->o('e2', 1, Severity::Error),
        ], []);
        $this->assertSame(79, $r->score);
        $this->assertSame(21, $r->impacts['e1']->impact);
        $this->assertSame(21, $r->impacts['e2']->impact);
        $this->assertSame(21, $r->gain);
    }

    public function testWarningLeverWithOpenError(): void
    {
        // Ohne Deckel 85 -> 79. Fehler behoben: 92; zusätzlich die Warnung: 100.
        $r = Scorer::report([
            $this->o('a', 10, Severity::Ok),
            $this->o('w', 2, Severity::Warning),
            $this->o('e', 1, Severity::Error),
        ], []);
        $this->assertSame(79, $r->score);
        $this->assertSame(13, $r->impacts['e']->impact);
        $this->assertSame(8, $r->impacts['w']->impact);
        $this->assertSame('e', $r->top?->checkId);
    }

    public function testBlockerErrorAndWarningTogether(): void
    {
        // Ohne Deckel 85; Blocker deckelt auf 49. Blocker behoben: 90, aber Fehler offen -> 79.
        // Blocker und Fehler behoben: 95; dazu die Warnung: 100.
        $r = Scorer::report([
            $this->o('a', 16, Severity::Ok),
            $this->o('b', 1, Severity::Blocker),
            $this->o('e', 1, Severity::Error),
            $this->o('w', 2, Severity::Warning),
        ], []);
        $this->assertSame(49, $r->score);
        $this->assertSame(30, $r->impacts['b']->impact);
        $this->assertSame(16, $r->impacts['e']->impact);
        $this->assertSame(5, $r->impacts['w']->impact);
        $this->assertSame(46, $r->gain);
    }

    public function testZeroWeightErrorDoesNotCap(): void
    {
        $r = Scorer::report([$this->o('a', 10, Severity::Ok), $this->o('e', 0, Severity::Error)], []);
        $this->assertSame(100, $r->score);
        $this->assertSame(0, $r->impacts['e']->impact);
    }

    public function testTwoErrorsAndWarning(): void
    {
        // Ohne Deckel 88 -> 79. Beide Fehler behoben: 96; die Warnung danach: 100.
        $r = Scorer::report([
            $this->o('a', 20, Severity::Ok),
            $this->o('e1', 1, Severity::Error),
            $this->o('e2', 1, Severity::Error),
            $this->o('w', 2, Severity::Warning),
        ], []);
        $this->assertSame(79, $r->score);
        $this->assertSame(17, $r->impacts['e1']->impact);
        $this->assertSame(17, $r->impacts['e2']->impact);
        $this->assertSame(4, $r->impacts['w']->impact);
        $this->assertSame(17, $r->gain);
    }

    public function testBlockerCapsOnlyOwnArea(): void
    {
        $r = Scorer::report([
            $this->o('m', 5, Severity::Blocker, Group::Meta),
            $this->o('s', 5, Severity::Ok, Group::Content),
            $this->o('s2', 5, Severity::Ok, Group::Content),
            $this->o('r', 5, Severity::Ok, Group::Readability),
            $this->o('r2', 5, Severity::Ok, Group::Readability),
            $this->o('r3', 5, Severity::Ok, Group::Readability),
        ], []);
        $this->assertSame(49, $r->areas['seo']);
        $this->assertSame(100, $r->areas['readability']);
    }

    public function testGainWithBlocker(): void
    {
        // Ohne Blocker: (10 + 3 + 2 + 2,5) / 20 = 88; Ist-Stand durch den Blocker auf 49 gedeckelt.
        $r = Scorer::report([
            $this->o('a', 10, Severity::Ok),
            $this->o('c', 3, Severity::Blocker),
            $this->o('e', 2, Severity::Error),
            $this->o('w', 5, Severity::Warning),
        ], []);
        $this->assertSame(49, $r->score);
        $this->assertSame(39, $r->gain);
    }

    public function testDominantMessageUsesBucketOfWorst(): void
    {
        $findings = [
            new Finding('x', Severity::Error, 'k_a'),
            new Finding('x', Severity::Warning, 'k_b'),
            new Finding('x', Severity::Warning, 'k_b'),
            new Finding('x', Severity::Warning, 'k_b'),
        ];
        $this->assertSame(['messageKey' => 'k_a', 'count' => 1], Scorer::dominantMessage($findings, Severity::Error));
        $this->assertSame(['messageKey' => 'k_b', 'count' => 3], Scorer::dominantMessage($findings, Severity::Warning));
        $mixed = [
            new Finding('x', Severity::Blocker, 'k_b'),
            new Finding('x', Severity::Error, 'k_e'),
            new Finding('x', Severity::Error, 'k_e'),
        ];
        $this->assertSame(['messageKey' => 'k_e', 'count' => 2], Scorer::dominantMessage($mixed, Severity::Blocker));
    }

    public function testReportAllNa(): void
    {
        $r = Scorer::report([
            $this->o('a', 5, Severity::Na),
            $this->o('b', 3, Severity::Info, Group::Geo),
        ], []);
        $this->assertNull($r->score);
        $this->assertSame(['seo' => null, 'readability' => null, 'geo' => null], $r->areas);
        $this->assertSame(0, $r->impacts['a']->impact);
        $this->assertSame(0, $r->impacts['b']->impact);
        $this->assertNull($r->top);
        $this->assertSame(0, $r->gain);
        $this->assertSame(0, $r->openCount);
    }

    /** @return list<Finding> */
    private function findings(): array
    {
        return [
            new Finding('x', Severity::Error, 'k_missing'),
            new Finding('x', Severity::Error, 'k_missing'),
            new Finding('x', Severity::Error, 'k_not_output'),
            new Finding('x', Severity::Info, 'k_empty'),
        ];
    }

    public function testDominantMessage(): void
    {
        $this->assertSame(['messageKey' => 'k_missing', 'count' => 2], Scorer::dominantMessage($this->findings(), Severity::Error));
        $tie = [
            new Finding('x', Severity::Warning, 'k_a'),
            new Finding('x', Severity::Error, 'k_z'),
        ];
        $this->assertSame(['messageKey' => 'k_z', 'count' => 1], Scorer::dominantMessage($tie, Severity::Error));
        $tie = [new Finding('x', Severity::Error, 'k_z'), new Finding('x', Severity::Error, 'k_a')];
        $this->assertSame(['messageKey' => 'k_a', 'count' => 1], Scorer::dominantMessage($tie, Severity::Error));
    }

    public function testTopLeverUsesDominantMessage(): void
    {
        $r = Scorer::report([
            $this->o('x', 2, Severity::Error),
            $this->o('ok', 8, Severity::Ok),
        ], $this->findings());
        $this->assertSame('k_missing', $r->top?->messageKey);
        $this->assertSame(2, $r->top?->count);
    }

    public function testCheckImpactRoundTrip(): void
    {
        $i = new CheckImpact('c', Group::Meta, 3, Severity::Warning, 7, 12.5);
        $this->assertEquals($i, CheckImpact::fromArray($i->toArray()));
        $empty = CheckImpact::fromArray([]);
        $this->assertSame(0, $empty->weight);
        $this->assertSame(0, $empty->impact);
        $this->assertSame(Severity::Na, $empty->worst);
    }

    public function testVersion(): void
    {
        $this->assertSame(3, Scorer::VERSION);
        $this->assertSame(3, Scorer::MIN_AREA_CHECKS);
    }
}
