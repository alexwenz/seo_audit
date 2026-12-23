<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use RuntimeException;
use rex;
use rex_sql;
use rex_sql_exception;
use SeoAudit\Core\ProjectKeyword;

/**
 * Keyword-Liste je Projekt und Sprache (Tabelle rex_seo_audit_keyword).
 * Enthält nur redaktionelle Begriffe, keine Personendaten.
 */
final class KeywordRepository
{
    public const DUPLICATE = 'seo_audit_keywords_duplicate';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** @return list<array{id: int, keyword: string, synonyms: list<string>, note: string}> */
    public function all(int $clang): array
    {
        $rows = rex_sql::factory()->getArray(
            'SELECT * FROM ' . rex::getTable('seo_audit_keyword') . ' WHERE clang_id = ? ORDER BY keyword',
            [$clang],
        );

        $out = [];
        foreach ($rows as $row) {
            $out[] = self::map($row);
        }

        return $out;
    }

    /** @return list<ProjectKeyword> die Liste für den Auditor */
    public function projectKeywords(int $clang): array
    {
        return array_map(
            static fn (array $row): ProjectKeyword => new ProjectKeyword($row['id'], $row['keyword'], $row['synonyms']),
            $this->all($clang),
        );
    }

    /**
     * Stand der Liste einer Sprache: sha1 über die nach ID sortierten
     * (id, keyword, synonyms). Ändert sich ein Eintrag, kommt ein anderer Wert
     * heraus; Seiten, die mit einem anderen Wert geprüft wurden, kennen die
     * Erwähnungen nicht mehr richtig. Die leere Liste hat einen festen Wert.
     */
    public function version(int $clang): string
    {
        $entries = array_map(
            static fn (array $row): array => [$row['id'], $row['keyword'], $row['synonyms']],
            $this->all($clang),
        );
        usort($entries, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return sha1((string) json_encode($entries, self::JSON));
    }

    /** @return array{id: int, keyword: string, synonyms: list<string>, note: string, clang: int}|null */
    public function find(int $id): ?array
    {
        $rows = rex_sql::factory()->getArray('SELECT * FROM ' . rex::getTable('seo_audit_keyword') . ' WHERE id = ? LIMIT 1', [$id]);

        return $rows === [] ? null : self::map($rows[0]) + ['clang' => (int) $rows[0]['clang_id']];
    }

    /**
     * Legt ein Keyword an (id null) oder ändert es. Wirft bei einer Dublette
     * eine RuntimeException mit der Meldung self::DUPLICATE.
     *
     * @param list<string> $synonyms
     */
    public function save(?int $id, int $clang, string $keyword, array $synonyms, string $note): int
    {
        $keyword = mb_substr(trim($keyword), 0, 191);
        $clean = [];
        foreach ($synonyms as $s) {
            $s = trim($s);
            if ($s !== '' && !in_array($s, $clean, true)) {
                $clean[] = mb_substr($s, 0, 191);
            }
        }

        $duplicate = rex_sql::factory()->getArray(
            'SELECT id FROM ' . rex::getTable('seo_audit_keyword') . ' WHERE clang_id = ? AND keyword = ? AND id <> ? LIMIT 1',
            [$clang, $keyword, $id ?? 0],
        );
        if ($duplicate !== []) {
            throw new RuntimeException(self::DUPLICATE);
        }

        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('seo_audit_keyword'));
        $sql->setValue('clang_id', $clang);
        $sql->setValue('keyword', $keyword);
        $sql->setValue('synonyms', json_encode($clean, self::JSON));
        $sql->setValue('note', trim($note));
        try {
            if ($id === null) {
                $sql->setValue('createdate', date('Y-m-d H:i:s'));
                $sql->insert();

                return (int) $sql->getLastId();
            }
            $sql->setWhere('id = :id', ['id' => $id]);
            $sql->update();

            return $id;
        } catch (rex_sql_exception $e) {
            // Gleichzeitiger Zweitversuch: der Unique-Index fängt, was die Vorabprüfung nicht sah.
            if ($e->getErrorCode() === 1062) {
                throw new RuntimeException(self::DUPLICATE, 0, $e);
            }
            throw $e;
        }
    }

    /** Räumt die Liste einer gelöschten Sprache auf. */
    public function deleteClang(int $clang): void
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('seo_audit_keyword'));
        $sql->setWhere('clang_id = :clang', ['clang' => $clang]);
        $sql->delete();
    }

    public function delete(int $id): void
    {
        $sql = rex_sql::factory();
        $sql->setTable(rex::getTable('seo_audit_keyword'));
        $sql->setWhere('id = :id', ['id' => $id]);
        $sql->delete();
    }

    /**
     * @param array<string, scalar|null> $row
     * @return array{id: int, keyword: string, synonyms: list<string>, note: string}
     */
    private static function map(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'keyword' => (string) $row['keyword'],
            'synonyms' => PageRepository::synonyms($row),
            'note' => (string) ($row['note'] ?? ''),
        ];
    }
}
