<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex_article;
use rex_extension;
use rex_extension_point;
use rex_logger;
use SeoAudit\Core\Auditor;
use SeoAudit\Core\Check\CheckInterface;
use SeoAudit\Core\CheckList;
use SeoAudit\Core\DefaultChecks;
use SeoAudit\Core\PageRef;
use Throwable;

/** Prüft eine Seite (Rendern, Kontext, Auditor) und speichert das Ergebnis. */
final class AuditService
{
    /** Subject: list<CheckInterface>; Parameter: ref (PageRef). */
    public const EP_CHECKS = 'SEO_AUDIT_CHECKS';

    private readonly PageRepository $repository;
    private readonly Renderer $renderer;
    private readonly ContextFactory $contexts;

    public function __construct(?PageRepository $repository = null, ?Renderer $renderer = null, ?ContextFactory $contexts = null)
    {
        $this->repository = $repository ?? new PageRepository();
        $this->renderer = $renderer ?? new Renderer();
        $this->contexts = $contexts ?? new ContextFactory();
    }

    /**
     * Prüft die Seite und liefert die gespeicherte Zeile. Gibt es den
     * Artikel nicht mehr, wird seine Zeile entfernt und [] geliefert. Bei einer url-Seite ohne url-Zeile
     * gilt das nur, wenn kein Keyword daran hängt oder das Profil fehlt; sonst steht sie als nicht erreichbar.
     *
     * Fehler beim Rendern, im Kontext oder im Auditor landen als
     * state = unreachable mit dem Grund seo_audit_unreachable_error im
     * Speicher; die Einzelheiten stehen nur im Systemlog.
     *
     * @throws AuditFailed wenn das Ergebnis nicht gelesen oder gespeichert werden kann (bereits protokolliert)
     *
     * @return array<string, scalar|null> die gespeicherte Zeile, leer nach dem Entfernen
     */
    public function check(PageRef $ref): array
    {
        try {
            $row = $this->repository->find($ref);
            if ($ref->type === PageSource::TYPE_ARTICLE && rex_article::get($ref->id, $ref->clang) === null) {
                $this->repository->delete($ref);

                return [];
            }
            // Eine url-Zeile kann auch nur vorübergehend fehlen (Profil-Filter, Neuerzeugung): mit Keyword
            // bleibt die Zeile als nicht erreichbar stehen, ohne wird sie entfernt.
            if ($ref->type === PageRef::TYPE_URL && UrlPageSource::locate($ref) === null
                && UrlPages::shouldDelete(UrlPageSource::profileExists($ref->profile), false, PageRepository::hasEditorData($row))) {
                $this->repository->delete($ref);

                return [];
            }
        } catch (Throwable $e) {
            throw self::failed($ref, $e);
        }

        $keyword = trim((string) ($row['focus_keyword'] ?? ''));
        $audit = null;
        $keywordsVersion = '';
        try {
            // Vor dem Rendern gelesen: Ändert sich die Liste währenddessen, gilt die Seite als veraltet statt als aktuell.
            $keywordsVersion = (new KeywordRepository())->version($ref->clang);
            $render = $this->renderer->render($ref);
            if ($render->state === RenderResult::OK && $render->snapshot !== null) {
                $context = $this->contexts->forPage($ref, $keyword !== '' ? $keyword : null, PageRepository::synonyms($row));
                $audit = (new Auditor(self::checks($ref)))->audit($render->snapshot, $context);
            }
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $render = RenderResult::unreachable('seo_audit_unreachable_error');
            $audit = null;
        }

        try {
            $fingerprint = match ($ref->type) {
                PageSource::TYPE_ARTICLE => Fingerprint::forArticle($ref->id, $ref->clang),
                PageRef::TYPE_URL => Fingerprint::forUrl($ref->profile, $ref->id, $ref->clang),
                default => '',
            };
        } catch (Throwable $e) {
            rex_logger::logException($e);
            $fingerprint = '';
        }

        try {
            $this->repository->save($ref, $render, $audit, $fingerprint, ($audit->coverageComplete ?? true) ? $keywordsVersion : '');

            return $this->repository->find($ref) ?? [];
        } catch (Throwable $e) {
            throw self::failed($ref, $e);
        }
    }

    /**
     * Arbeitet bis zu $limit vorgemerkte Seiten ab. Scheitert eine Seite mit
     * AuditFailed, wird sie aus der Warteschlange genommen (soweit die
     * Datenbank das zulässt) und die nächste geprüft. Nach jeder Seite folgt die eingestellte
     * Pause, damit der Lauf Besuchern nicht dauerhaft Rechenzeit wegnimmt.
     *
     * @return array{processed: int, remaining: int}
     */
    public function processQueue(int $limit = 10): array
    {
        $processed = 0;
        $pause = Settings::requestPause();
        foreach ($this->repository->nextQueued($limit) as $ref) {
            try {
                $this->check($ref);
            } catch (AuditFailed) {
                // Sonst bliebe die Seite vorgemerkt und blockierte die Warteschlange.
                try {
                    $this->repository->dequeue($ref);
                } catch (Throwable $e) {
                    rex_logger::logException($e);
                }
            }
            ++$processed;
            if ($pause > 0) {
                usleep($pause * 1000);
            }
        }

        return ['processed' => $processed, 'remaining' => $this->repository->countQueued()];
    }

    /**
     * Prüfliste: die Standardprüfungen, über den Erweiterungspunkt SEO_AUDIT_CHECKS
     * von Projekten erweiterbar. Ein Fehler im Callback lässt die Standardliste gelten.
     *
     * @return list<CheckInterface>
     */
    private static function checks(PageRef $ref): array
    {
        $default = DefaultChecks::all();
        try {
            $result = rex_extension::registerPoint(new rex_extension_point(self::EP_CHECKS, $default, ['ref' => $ref]));
        } catch (Throwable $e) {
            rex_logger::logException($e);

            return $default;
        }

        return CheckList::sanitize(
            $result,
            $default,
            static function (string $message): void {
                try {
                    rex_logger::factory()->warning('seo_audit {ep}: {message}', ['ep' => self::EP_CHECKS, 'message' => $message]);
                } catch (Throwable) {
                    // Protokollfehler dürfen die Prüfung nicht kippen.
                }
            },
        );
    }

    private static function failed(PageRef $ref, Throwable $e): AuditFailed
    {
        rex_logger::logException($e);

        return new AuditFailed(
            'seo_audit: result for ' . $ref->key() . ' could not be read or stored.',
            0,
            $e,
        );
    }
}
