<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use rex;
use rex_article;
use rex_sql;
use SeoAudit\Core\AuditResult;
use SeoAudit\Core\Finding;
use SeoAudit\Core\PageRef;
use SeoAudit\Core\CheckImpact;
use SeoAudit\Core\ScoreReport;
use SeoAudit\Core\Scorer;
use SeoAudit\Core\Value;

/**
 * Speicher für Prüfergebnisse und Warteschlange (Spalte queued) in
 * rex_seo_audit_page. Eine Zeile je (type, profile_id, ref_id, clang_id);
 * profile_id ist 0 für Artikel und das url-Profil für Datensatz-Seiten.
 */
final class PageRepository
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    private const GREY = 'grey';

    /**
     * Ist die Zeile nach der aktuellen Bewertung entstanden (score_version)? Nur dann gelten
     * Bereichszahlen, Gewinn und Hebel.
     *
     * @param array<string, scalar|null> $row
     */
    public static function isCurrent(array $row): bool
    {
        return (int) ($row['score_version'] ?? 0) === Scorer::VERSION;
    }

    /**
     * Wurde die Seite geprüft, aber nach einer älteren Bewertung? Nie geprüfte Zeilen (nur vorgemerkt oder
     * nur mit Keyword angelegt, checked_at leer) sind nicht veraltet, sondern offen.
     *
     * @param array<string, scalar|null> $row
     */
    public static function isLegacy(array $row): bool
    {
        return !self::isCurrent($row) && (string) ($row['checked_at'] ?? '') !== '';
    }

    /** @return array<string, scalar|null>|null die gespeicherte Zeile */
    public function find(PageRef $ref): ?array
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT * FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? AND profile_id = ? AND ref_id = ? AND clang_id = ? LIMIT 1',
            [$ref->type, $ref->profile, $ref->id, $ref->clang],
        );

        return $rows[0] ?? null;
    }

    /**
     * Speichert ein Prüfergebnis und nimmt die Seite aus der Warteschlange.
     * Ohne AuditResult (state ≠ ok): Score null, alle Ampeln grau, keine
     * Findings. Die zuletzt bekannten Medien bleiben stehen, damit eine
     * Medienänderung die Seite weiter vormerkt. $keywordsVersion ist der Stand
     * der Keyword-Liste, gegen den geprüft wurde (KeywordRepository::version()).
     */
    public function save(PageRef $ref, RenderResult $render, ?AuditResult $audit, string $fingerprint, string $keywordsVersion = ''): void
    {
        $sql = $this->keyed($ref);
        $sql->setValue('checked_at', date('Y-m-d H:i:s'));
        $sql->setValue('fingerprint', $fingerprint);
        $sql->setValue('queued', 0);
        $sql->setValue('state', $render->state);
        $sql->setValue('state_reason', (string) $render->reason);
        $sql->setValue('html_hash', $render->snapshot !== null ? sha1($render->snapshot->html) : '');

        if ($audit !== null && $render->state === RenderResult::OK) {
            $sql->setValue('score', $audit->score);
            $sql->setValue('light_seo', $audit->lights['seo'] ?? self::GREY);
            $sql->setValue('light_readability', $audit->lights['readability'] ?? self::GREY);
            $sql->setValue('light_geo', $audit->lights['geo'] ?? self::GREY);
            $sql->setValue('title', $audit->title);
            $sql->setValue('description', $audit->description);
            $sql->setValue('findings', json_encode(array_map(static fn (Finding $f): array => $f->toArray(), $audit->findings), self::JSON));
            $sql->setValue('media', json_encode($audit->mediaFiles, self::JSON));
            $sql->setValue('mentions', json_encode($audit->mentions, self::JSON));
            $sql->setValue('linked_articles', json_encode($audit->linkedArticles, self::JSON));
            $sql->setValue('keywords_version', $keywordsVersion);
            $this->setReport($sql, $audit->report);
        } else {
            $sql->setValue('score', null);
            $sql->setValue('light_seo', self::GREY);
            $sql->setValue('light_readability', self::GREY);
            $sql->setValue('light_geo', self::GREY);
            $sql->setValue('title', null);
            $sql->setValue('description', null);
            $sql->setValue('findings', '[]');
            // Ohne Prüfung gibt es keine Erwähnungen; die leere Version gilt nicht als aktuell.
            $sql->setValue('mentions', '[]');
            $sql->setValue('linked_articles', '[]');
            $sql->setValue('keywords_version', '');
            $this->setReport($sql, null);
        }
        $sql->insertOrUpdate();
    }

    /** Ohne Report: NULL bzw. leer; die Rechnung gilt trotzdem als aktuell (nicht erreichbar ist kein veralteter Stand). */
    private function setReport(rex_sql $sql, ?ScoreReport $report): void
    {
        $top = $report?->top;
        $sql->setValue('score_seo', $report->areas['seo'] ?? null);
        $sql->setValue('score_readability', $report->areas['readability'] ?? null);
        $sql->setValue('score_geo', $report->areas['geo'] ?? null);
        $sql->setValue('gain', $report?->gain);
        $sql->setValue('top_check', $top->checkId ?? '');
        $sql->setValue('top_message_key', $top->messageKey ?? '');
        $sql->setValue('top_count', $top->count ?? 0);
        $sql->setValue('top_impact', $top?->impact);
        $sql->setValue('open_count', $report->openCount ?? 0);
        $sql->setValue('outcomes', $report !== null
            ? json_encode((object) array_map(static fn (CheckImpact $i): array => $i->toArray(), $report->impacts), self::JSON)
            : null);
        $sql->setValue('score_version', Scorer::VERSION);
    }

    /** @param list<string> $synonyms */
    public function setKeyword(PageRef $ref, ?string $keyword, array $synonyms): void
    {
        $clean = [];
        foreach ($synonyms as $s) {
            $s = trim((string) $s);
            if ($s !== '' && !in_array($s, $clean, true)) {
                $clean[] = mb_substr($s, 0, 191);
            }
        }
        $sql = $this->keyed($ref);
        $sql->setValue('focus_keyword', mb_substr(trim((string) $keyword), 0, 191));
        $sql->setValue('synonyms', json_encode($clean, self::JSON));
        $sql->insertOrUpdate();
    }

    /**
     * Hängt Redakteurswissen (Keyword oder Synonyme) an der Zeile?
     *
     * @param array<string, scalar|null>|null $row
     */
    public static function hasEditorData(?array $row): bool
    {
        return trim((string) ($row['focus_keyword'] ?? '')) !== '' || self::synonyms($row) !== [];
    }

    /**
     * @param array<string, scalar|null>|null $row
     * @return list<string>
     */
    public static function synonyms(?array $row): array
    {
        $decoded = json_decode((string) ($row['synonyms'] ?? ''), true);

        return is_array($decoded) ? array_values(array_filter(array_map(Value::string(...), $decoded), static fn (string $s): bool => trim($s) !== '')) : [];
    }

    public function enqueue(PageRef $ref): void
    {
        $sql = $this->keyed($ref);
        $sql->setValue('queued', 1);
        $sql->insertOrUpdate();
    }

    /** Nimmt eine Seite ohne Ergebnis aus der Warteschlange (z. B. nach einem Speicherfehler). */
    public function dequeue(PageRef $ref): void
    {
        rex_sql::factory()->setQuery(
            'UPDATE ' . rex::getTable('seo_audit_page') . ' SET queued = 0 WHERE type = ? AND profile_id = ? AND ref_id = ? AND clang_id = ?',
            [$ref->type, $ref->profile, $ref->id, $ref->clang],
        );
    }

    /**
     * Merkt alle Seiten der Seitenquelle vor. Zeilen von Seiten, die es nicht mehr gibt
     * (gelöschter Datensatz, entferntes Profil), werden vorher entfernt.
     *
     * @param bool           $prune Verwaiste Zeilen vorher entfernen (nur ohne $known; wer $known übergibt, hat selbst geprüft)
     * @param list<PageRef>|null $known Schon ermittelte Seiten; spart ein zweites Auflisten
     */
    public function enqueueAll(bool $prune = true, ?array $known = null): int
    {
        $all = $known;
        if ($all === null) {
            $urls = UrlPageSource::all();
            $all = [...(new PageSource())->articles(), ...($urls ?? [])];
            if ($prune) {
                $this->prune($all, $urls !== null);
            }
        }
        $this->enqueueMany($all);

        return count($all);
    }

    /**
     * Merkt nur vor, was eine Prüfung braucht: neue und geänderte Seiten (Run::isDue()), dazu reihum
     * einen Teil der nicht erreichbaren (Run::retries()) und der übrigen (Run::rotation()).
     *
     * @param list<PageRef> $known alle Seiten der Seitenquelle
     */
    public function enqueueDue(array $known): int
    {
        $rows = [];
        foreach (rex_sql::factory()->getArray(
            'SELECT type, profile_id, ref_id, clang_id, state, checked_at, fingerprint, score_version, keywords_version FROM ' . rex::getTable('seo_audit_page'),
        ) as $row) {
            $rows[$row['type'] . ':' . (int) $row['profile_id'] . ':' . (int) $row['ref_id'] . ':' . (int) $row['clang_id']] = $row;
        }
        $articles = [];
        $urls = [];
        foreach ($known as $ref) {
            if ($ref->type === PageRef::TYPE_URL) {
                $urls[] = $ref;
            } else {
                $articles[$ref->clang][] = $ref->id;
            }
        }
        $fingerprints = [];
        foreach ($articles as $clang => $ids) {
            $fingerprints[$clang] = Fingerprint::forArticles($ids, $clang);
        }
        $urlFingerprints = Fingerprint::forUrls($urls);
        $keywords = new KeywordRepository();
        $versions = [];

        $due = [];
        $failed = [];
        $rest = [];
        foreach ($known as $ref) {
            $key = $ref->key();
            $fingerprint = $ref->type === PageRef::TYPE_URL ? $urlFingerprints[$key] : $fingerprints[$ref->clang][$ref->id];
            $versions[$ref->clang] ??= $keywords->version($ref->clang);
            if (Run::isDue($rows[$key] ?? null, $fingerprint, $versions[$ref->clang])) {
                $due[$key] = $ref;
            } elseif ($rows[$key]['state'] === RenderResult::UNREACHABLE) {
                $failed[$key] = (string) $rows[$key]['checked_at'];
            } else {
                $rest[$key] = (string) $rows[$key]['checked_at'];
            }
        }
        $total = count($known);
        $turn = array_flip([...Run::retries($failed, $total), ...Run::rotation($rest, $total)]);
        foreach ($known as $ref) {
            if (isset($turn[$ref->key()])) {
                $due[$ref->key()] = $ref;
            }
        }
        $this->enqueueMany(array_values($due));

        return count($due);
    }

    /**
     * Wie enqueue() für viele Seiten, mit einer Abfrage je 500 Seiten.
     *
     * @param list<PageRef> $refs
     */
    private function enqueueMany(array $refs): void
    {
        foreach (array_chunk($refs, 500) as $chunk) {
            $params = [];
            foreach ($chunk as $ref) {
                array_push($params, $ref->type, $ref->profile, $ref->id, $ref->clang);
            }
            rex_sql::factory()->setQuery(
                'INSERT INTO ' . rex::getTable('seo_audit_page') . ' (type, profile_id, ref_id, clang_id, queued) VALUES '
                . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, 1)')) . ' ON DUPLICATE KEY UPDATE queued = 1',
                $params,
            );
        }
    }

    /** @return list<PageRef> zuerst nie geprüfte, dann die am längsten nicht geprüften */
    public function nextQueued(int $limit): array
    {
        $limit = max(1, $limit);
        $rows = rex_sql::factory()->getArray(
            'SELECT type, profile_id, ref_id, clang_id, title FROM ' . rex::getTable('seo_audit_page')
            . ' WHERE queued = 1 ORDER BY checked_at IS NOT NULL, checked_at, id LIMIT ' . $limit,
        );
        $out = [];
        foreach ($rows as $row) {
            $type = (string) $row['type'];
            $article = $type === PageSource::TYPE_ARTICLE ? rex_article::get((int) $row['ref_id'], (int) $row['clang_id']) : null;
            $label = $article !== null ? (string) $article->getName() : ($type === PageRef::TYPE_URL ? (string) $row['title'] : '');
            $out[] = new PageRef($type, (int) $row['ref_id'], (int) $row['clang_id'], $label, (int) $row['profile_id']);
        }

        return $out;
    }

    public function countQueued(): int
    {
        $rows = rex_sql::factory()->getArray('SELECT COUNT(*) AS n FROM ' . rex::getTable('seo_audit_page') . ' WHERE queued = 1');

        return (int) ($rows[0]['n'] ?? 0);
    }

    /** Entfernt alle Zeilen eines Artikels (alle Sprachen). */
    public function deleteArticle(int $id): void
    {
        rex_sql::factory()->setQuery(
            'DELETE FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? AND ref_id = ?',
            [PageSource::TYPE_ARTICLE, $id],
        );
    }

    /**
     * Entfernt einen Artikel samt allen Artikeln darunter (Löschen einer Kategorie).
     * Muss vor dem Löschen laufen (ART_PRE_DELETED), solange die Pfade noch in rex_article stehen.
     */
    public function deleteArticleTree(int $id): void
    {
        $ids = [$id];
        $rows = rex_sql::factory()->getArray(
            'SELECT DISTINCT id FROM ' . rex::getTable('article') . ' WHERE path LIKE ?',
            ['%|' . $id . '|%'],
        );
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }
        foreach (array_unique($ids) as $articleId) {
            $this->deleteArticle($articleId);
        }
    }

    /** Entfernt alle Zeilen einer gelöschten Sprache. */
    public function deleteClang(int $clangId): void
    {
        rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('seo_audit_page') . ' WHERE clang_id = ?', [$clangId]);
    }

    /** Entfernt die Zeilen eines Datensatzes aller Profile der Tabelle (schlichter Tabellenname). */
    public function deleteUrlDataset(string $tableName, int $dataId): void
    {
        $ids = array_map(static fn (array $p): int => $p['id'], UrlPageSource::profilesOfTable($tableName));
        if ($ids === [] || $dataId <= 0) {
            return;
        }
        rex_sql::factory()->setQuery(
            'DELETE FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? AND ref_id = ? AND profile_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            [PageRef::TYPE_URL, $dataId, ...$ids],
        );
    }

    /**
     * Entfernt Zeilen, deren Schlüssel nicht in $known steht. url-Zeilen nur, wenn die url-Quelle
     * lesbar war ($urlSourceOk), und dann nur nach UrlPages::shouldDelete(): unbekannte Seiten mit
     * Keyword oder Synonymen bleiben stehen, denn eine url-Zeile kann vorübergehend fehlen.
     *
     * @param list<PageRef> $known
     *
     * @return int Anzahl entfernter Zeilen
     */
    public function prune(array $known, bool $urlSourceOk = true): int
    {
        $keep = [];
        foreach ($known as $ref) {
            $keep[$ref->key()] = true;
        }
        $stale = [];
        foreach (rex_sql::factory()->getArray('SELECT id, type, profile_id, ref_id, clang_id, focus_keyword, synonyms FROM ' . rex::getTable('seo_audit_page')) as $row) {
            $key = $row['type'] . ':' . (int) $row['profile_id'] . ':' . (int) $row['ref_id'] . ':' . (int) $row['clang_id'];
            if (isset($keep[$key])) {
                continue;
            }
            if ($row['type'] === PageRef::TYPE_URL
                && (!$urlSourceOk || !UrlPages::shouldDelete(UrlPageSource::profileExists((int) $row['profile_id']), false, self::hasEditorData($row)))) {
                continue;
            }
            $stale[] = (int) $row['id'];
        }
        foreach (array_chunk($stale, 500) as $chunk) {
            rex_sql::factory()->setQuery('DELETE FROM ' . rex::getTable('seo_audit_page') . ' WHERE id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk);
        }

        return count($stale);
    }

    public function delete(PageRef $ref): void
    {
        rex_sql::factory()->setQuery(
            'DELETE FROM ' . rex::getTable('seo_audit_page') . ' WHERE type = ? AND profile_id = ? AND ref_id = ? AND clang_id = ?',
            [$ref->type, $ref->profile, $ref->id, $ref->clang],
        );
    }

    /** Merkt alle Seiten vor, deren letzte Prüfung die Datei als Bild gefunden hat. */
    public function enqueueByMedia(string $file): int
    {
        $file = trim($file);
        if ($file === '') {
            return 0;
        }
        $sql = rex_sql::factory();
        $pattern = '%' . $sql->escapeLikeWildcards((string) json_encode($file, self::JSON)) . '%';
        $sql->setQuery('UPDATE ' . rex::getTable('seo_audit_page') . ' SET queued = 1 WHERE media LIKE ?', [$pattern]);

        return $sql->getRows();
    }

    private function keyed(PageRef $ref): rex_sql
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('seo_audit_page'));
        $sql->setValue('type', $ref->type);
        $sql->setValue('profile_id', $ref->profile);
        $sql->setValue('ref_id', $ref->id);
        $sql->setValue('clang_id', $ref->clang);

        return $sql;
    }
}
