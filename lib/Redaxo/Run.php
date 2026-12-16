<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use SeoAudit\Core\PageRef;
use SeoAudit\Core\Scorer;
use Throwable;

/**
 * Gemeinsamer Lauf für Cronjob und Konsolenbefehl: Seiten vormerken, die Warteschlange
 * in Stapeln abarbeiten (mit Zeitbudget), danach die Website-Prüfung.
 *
 * shouldContinue(), isDue(), rotation() und retries() sind rein und stehen in den Tests; der Rest braucht REDAXO.
 */
final class Run
{
    private const BATCH = 10;

    /** Zeit, die die Website-Prüfung je Domain braucht (zwei Abrufe, je höchstens 10 s). Gilt erst ab einem Budget von RESERVE_FROM. */
    private const SITE_RESERVE = 20;
    private const RESERVE_FROM = 60;

    /** So viele Stapel in Folge ohne weniger vorgemerkte Seiten gelten als Stillstand (Speichern und Abmelden schlagen für dieselbe Seite fehl). */
    private const STALL_LIMIT = 3;

    /** Nach so vielen Läufen war auch jede unveränderte Seite einmal dran. */
    public const ROUNDS = 30;

    /** So viele nicht erreichbare Seiten fragt ein Lauf mindestens erneut ab, auch auf kleinen Websites. */
    public const RETRY_MIN = 50;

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
     * Braucht die Seite eine Prüfung? Ja, wenn sie neu oder geändert ist, nach alter Bewertung geprüft
     * wurde oder eine andere Keyword-Liste kennt. Eine leere keywords_version zählt nicht: Sie steht auch
     * dort, wo die Erwähnungen nicht vollständig zu ermitteln waren. Für unveränderte Seiten, die zuletzt
     * nicht erreichbar waren, gilt retries().
     *
     * @param array<string, mixed>|null $row gespeicherte Zeile
     * @param string $fingerprint     heutiger Stand der Seite
     * @param string $keywordsVersion heutiger Stand der Keyword-Liste dieser Sprache
     */
    public static function isDue(?array $row, string $fingerprint, string $keywordsVersion): bool
    {
        if ($row === null || trim((string) ($row['checked_at'] ?? '')) === '') {
            return true;
        }
        $version = (string) ($row['keywords_version'] ?? '');

        return (int) ($row['score_version'] ?? 0) !== Scorer::VERSION
            || (string) ($row['fingerprint'] ?? '') !== $fingerprint
            || ($version !== '' && $version !== $keywordsVersion);
    }

    /**
     * Unveränderte Seiten, die trotzdem drankommen: die am längsten nicht geprüften, je Lauf der
     * ROUNDS-te Teil aller Seiten. So fallen auch Änderungen auf, die kein Artikel-Stand zeigt (Templates).
     *
     * @param array<string, string> $checkedAt Schlüssel der Seite => Zeitpunkt der letzten Prüfung
     * @param int $total Zahl aller Seiten
     * @return list<string> Schlüssel
     */
    public static function rotation(array $checkedAt, int $total): array
    {
        return self::oldest($checkedAt, self::share($total));
    }

    /**
     * Nicht erreichbare Seiten, die der Lauf erneut abfragt: die am längsten nicht geprüften, höchstens
     * RETRY_MIN oder der ROUNDS-te Teil aller Seiten, je nachdem, was mehr ist. Fällt ein ganzer
     * Seitentyp aus, fragt so nicht jeder Lauf alle defekten Seiten ab.
     *
     * @param array<string, string> $checkedAt Schlüssel der Seite => Zeitpunkt der letzten Prüfung
     * @param int $total Zahl aller Seiten
     * @return list<string> Schlüssel
     */
    public static function retries(array $checkedAt, int $total): array
    {
        return self::oldest($checkedAt, max(self::RETRY_MIN, self::share($total)));
    }

    private static function share(int $total): int
    {
        return (int) ceil($total / self::ROUNDS);
    }

    /**
     * @param array<string, string> $checkedAt
     * @return list<string>
     */
    private static function oldest(array $checkedAt, int $limit): array
    {
        asort($checkedAt);

        return array_map('strval', array_slice(array_keys($checkedAt), 0, $limit));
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
     * Alle Seiten: Verwaistes entfernen, vormerken, abarbeiten, Website-Prüfung.
     *
     * @param bool $changedOnly nur vormerken, was eine Prüfung braucht (PageRepository::enqueueDue()), sonst alles
     * @param (callable(int, int): void)|null $onProgress (verarbeitet, übrig) nach jedem Stapel
     *
     * Mit Budget wird seitenweise gearbeitet, damit die Frist je Seite gilt; die Website-Prüfung
     * bekommt einen Teil des Budgets reserviert und entfällt (siteSkipped), wenn die Frist trotzdem abgelaufen ist.
     *
     * @return array{processed: int, remaining: int, pruned: int, site: bool, siteSkipped: bool}
     */
    public static function all(int $maxSeconds, ?callable $onProgress = null, bool $changedOnly = false): array
    {
        $started = time();
        $repo = new PageRepository();

        $urls = UrlPageSource::all();
        $known = [...(new PageSource())->articles(), ...($urls ?? [])];
        $pruned = $repo->prune($known, $urls !== null);
        if ($changedOnly) {
            $repo->enqueueDue($known);
        } else {
            $repo->enqueueAll(false, $known);
        }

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
