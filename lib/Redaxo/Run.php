<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use SeoAudit\Core\PageRef;
use Throwable;

/**
 * Gemeinsamer Lauf für Cronjob und Konsolenbefehl: Seiten vormerken, die Warteschlange
 * in Stapeln abarbeiten (mit Zeitbudget), danach die Website-Prüfung.
 *
 * shouldContinue() ist rein und steht in den Tests; der Rest braucht REDAXO.
 */
final class Run
{
    private const BATCH = 10;

    /** Zeit, die die Website-Prüfung je Domain braucht (zwei Abrufe, je höchstens 10 s). Gilt erst ab einem Budget von RESERVE_FROM. */
    private const SITE_RESERVE = 20;
    private const RESERVE_FROM = 60;

    /** So viele Stapel in Folge ohne weniger vorgemerkte Seiten gelten als Stillstand (Speichern und Abmelden schlagen für dieselbe Seite fehl). */
    private const STALL_LIMIT = 3;

    /**
     * Zählt Stapel ohne Fortschritt: 0, sobald die Warteschlange kürzer wurde, sonst eins mehr.
     */
    public static function nextStall(int $stalled, int $remainingBefore, int $remainingAfter): int
    {
        return $remainingAfter < $remainingBefore ? 0 : $stalled + 1;
    }

    public static function isStalled(int $stalled): bool
    {
        return $stalled >= self::STALL_LIMIT;
    }

    /**
     * @param int $started    Startzeit (Unix)
     * @param int $now        jetzt (Unix)
     * @param int $maxSeconds Zeitbudget; 0 oder weniger = unbegrenzt (nur für die Konsole gedacht)
     * @param int $remaining  noch vorgemerkte Seiten
     */
    public static function shouldContinue(int $started, int $now, int $maxSeconds, int $remaining): bool
    {
        if ($remaining <= 0) {
            return false;
        }
        if ($maxSeconds <= 0) {
            return true;
        }

        return ($now - $started) < $maxSeconds;
    }

    /**
     * Zeitbudget des Cronjobs: eine positive ganze Zahl, sonst 300, nie unbegrenzt. Mit
     * PHP-Laufzeitgrenze höchstens 80 % davon, damit der Lauf selbst endet und die Meldung noch ankommt.
     */
    public static function cronBudget(mixed $param, int $phpLimit): int
    {
        $raw = trim(is_scalar($param) ? (string) $param : '');
        $seconds = ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : 300;
        if ($phpLimit > 0) {
            $seconds = min($seconds, max(1, (int) floor($phpLimit * 0.8)));
        }

        return $seconds;
    }

    /** Zeit für die Website-Prüfung, höchstens das halbe Budget. */
    public static function siteReserve(int $maxSeconds, int $domains): int
    {
        return min(self::SITE_RESERVE * max(1, $domains), intdiv($maxSeconds, 2));
    }

    /**
     * Sprachschlüssel der Meldung, wenn kein brauchbarer Origin für den Abruf bekannt ist:
     * kein Origin oder kein https:// und keine base_urls. Sonst null.
     */
    public static function originProblem(): ?string
    {
        $origin = Renderer::currentOrigin();
        if (($origin === null || !str_starts_with($origin, 'https://')) && Settings::baseUrls() === []) {
            return 'seo_audit_run_origin_problem';
        }

        return null;
    }

    /**
     * Alle Seiten: Verwaistes entfernen, alles vormerken, abarbeiten, Website-Prüfung.
     *
     * @param (callable(int, int): void)|null $onProgress (verarbeitet, übrig) nach jedem Stapel
     *
     * Mit Budget wird seitenweise gearbeitet, damit die Frist je Seite gilt; die Website-Prüfung
     * bekommt einen Teil des Budgets reserviert und entfällt (siteSkipped), wenn die Frist trotzdem abgelaufen ist.
     *
     * @return array{processed: int, remaining: int, pruned: int, site: bool, siteSkipped: bool}
     */
    public static function all(int $maxSeconds, ?callable $onProgress = null): array
    {
        $started = time();
        $repo = new PageRepository();

        $urls = UrlPageSource::all();
        $known = [...(new PageSource())->articles(), ...($urls ?? [])];
        $pruned = $repo->prune($known, $urls !== null);
        $repo->enqueueAll(false, $known);

        $service = new AuditService($repo);
        $processed = 0;
        $remaining = $repo->countQueued();
        $budget = $maxSeconds > 0 && $maxSeconds >= self::RESERVE_FROM ? $maxSeconds - self::siteReserve($maxSeconds, count(PageDomain::all())) : $maxSeconds;
        $step = $maxSeconds > 0 ? 1 : self::BATCH;
        $stalled = 0;
        while (self::shouldContinue($started, time(), $budget, $remaining)) {
            $batch = $service->processQueue($step);
            $processed += $batch['processed'];
            $stalled = self::nextStall($stalled, $remaining, $batch['remaining']);
            $remaining = $batch['remaining'];
            if ($onProgress !== null) {
                $onProgress($processed, $remaining);
            }
            if ($batch['processed'] === 0 || self::isStalled($stalled)) {
                break;
            }
        }

        $site = true;
        $siteSkipped = $maxSeconds > 0 && (time() - $started) >= $maxSeconds;
        if ($siteSkipped) {
            $site = false;
        } else {
            try {
                SiteChecks::run();
            } catch (Throwable $e) {
                \rex_logger::logException($e);
                $site = false;
            }
        }

        return ['processed' => $processed, 'remaining' => $remaining, 'pruned' => $pruned, 'site' => $site, 'siteSkipped' => $siteSkipped];
    }

    /**
     * Einzelne Seiten sofort prüfen. Als fehlgeschlagen zählt, wer nicht gespeichert werden
     * konnte oder nicht erreichbar war.
     *
     * @param list<PageRef>                          $refs
     * @param (callable(PageRef, bool): void)|null   $onProgress nach jeder Seite
     *
     * @return array{processed: int, failed: int}
     */
    public static function pages(array $refs, ?callable $onProgress = null): array
    {
        $service = new AuditService();
        $processed = 0;
        $failed = 0;
        foreach ($refs as $ref) {
            try {
                $row = $service->check($ref);
                $ok = $row === [] || ($row['state'] ?? RenderResult::OK) === RenderResult::OK;
            } catch (AuditFailed) {
                $ok = false;
            }
            ++$processed;
            if (!$ok) {
                ++$failed;
            }
            if ($onProgress !== null) {
                $onProgress($ref, $ok);
            }
        }

        return ['processed' => $processed, 'failed' => $failed];
    }
}
