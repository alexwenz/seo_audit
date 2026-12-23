<?php

declare(strict_types=1);

namespace SeoAudit\Tests\Redaxo;

use PHPUnit\Framework\TestCase;
use SeoAudit\Redaxo\SiteChecks;
use SeoAudit\Redaxo\UnreachableReasons;

final class UnreachableReasonsTest extends TestCase
{
    public function testParse(): void
    {
        self::assertSame(['reason' => 'http', 'detail' => '404'], UnreachableReasons::parse('seo_audit_unreachable_http 404'));
        self::assertSame(['reason' => 'connect', 'detail' => ''], UnreachableReasons::parse('seo_audit_unreachable_connect'));
        foreach ([null, '', 'seo_audit_redirect /ziel/', 'seo_audit_unreachable_neu 1'] as $other) {
            self::assertSame(['reason' => 'unknown', 'detail' => ''], UnreachableReasons::parse($other));
        }
    }

    public function testGroupCountsByReasonMostFrequentFirst(): void
    {
        $row = static fn (string $state, string $reason = ''): array => ['state' => $state, 'reason' => $reason];
        self::assertSame(
            [['reason' => 'connect', 'detail' => '', 'count' => 2], ['reason' => 'http', 'detail' => '404', 'count' => 1], ['reason' => 'http', 'detail' => '500', 'count' => 1]],
            UnreachableReasons::group([
                $row('ok'),
                $row('redirect', 'seo_audit_redirect /ziel/'),
                $row('unreachable', 'seo_audit_unreachable_http 404'),
                $row('unreachable', 'seo_audit_unreachable_connect'),
                $row('unreachable', 'seo_audit_unreachable_http 500'),
                $row('unreachable', 'seo_audit_unreachable_connect'),
            ])
        );
        self::assertSame([], UnreachableReasons::group([$row('ok'), $row('redirect', 'seo_audit_redirect /ziel/')]));
    }

    /** Jeder Grund, den der Abruf liefern kann, braucht einen kurzen Text, sonst steht der Schlüssel in der Übersicht. */
    public function testEveryReasonHasAText(): void
    {
        $root = dirname(__DIR__, 2);
        $lang = (string) file_get_contents($root . '/lang/de_de.lang');
        $code = '';
        foreach (glob($root . '/lib/Redaxo/*.php') ?: [] as $file) {
            // Die Hinweiskästen nennen eigene Texte, keine Gründe.
            if (in_array(basename($file), ['UnreachableNotice.php', 'Notices.php'], true)) {
                continue;
            }
            $code .= file_get_contents($file);
        }
        preg_match_all("/'seo_audit_unreachable_([a-z_]+)'/", $code, $m);
        $reasons = array_unique(array_diff($m[1], ['']));
        self::assertNotEmpty($reasons);
        foreach ([...$reasons, 'unknown'] as $reason) {
            self::assertStringContainsString("\nseo_audit_reason_" . $reason . ' = ', $lang);
            if ($reason !== 'unknown') {
                self::assertSame($reason, UnreachableReasons::parse('seo_audit_unreachable_' . $reason)['reason']);
            }
        }
    }

    public function testLlmsTxtIsOnlyMissingIfTheServerSaysSo(): void
    {
        self::assertSame('found', SiteChecks::llmsState(200, "# Website\n"));
        foreach ([[404, ''], [410, ''], [200, ''], [200, "\n "]] as [$status, $body]) {
            self::assertSame('missing', SiteChecks::llmsState($status, $body));
        }
        foreach ([null, 301, 401, 403, 500, 503] as $status) {
            self::assertSame('unreachable', SiteChecks::llmsState($status, ''));
        }
    }
}
