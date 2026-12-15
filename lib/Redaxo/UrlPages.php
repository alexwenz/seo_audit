<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Reine Filterlogik für die Zeilen von rex_url_generator_url. Die Zeilen-IDs
 * sind nicht stabil (das url-Addon löscht und legt bei jeder Erzeugung neu an);
 * der Schlüssel einer Seite ist (Profil, Datensatz, Sprache).
 */
final class UrlPages
{
    /**
     * Nur Wurzelzeilen (weder Struktur noch User-Path), je (Profil, Datensatz,
     * Sprache) die erste. Titel aus seo.title, sonst der Pfad.
     *
     * @param list<array{profile_id: int, data_id: int, clang_id: int, url: string, is_structure: int, is_user_path: int, seo: string}> $rows
     *
     * @return list<array{profile: int, id: int, clang: int, path: string, host: string, title: string}>
     */
    public static function fromRows(array $rows): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if ((int) $row['is_structure'] !== 0 || (int) $row['is_user_path'] !== 0) {
                continue;
            }
            $key = (int) $row['profile_id'] . ':' . (int) $row['data_id'] . ':' . (int) $row['clang_id'];
            if (isset($seen[$key])) {
                continue;
            }
            $parts = self::split((string) $row['url']);
            if ($parts === null) {
                continue;
            }
            $seen[$key] = true;
            $title = self::title((string) $row['seo']);
            $out[] = [
                'profile' => (int) $row['profile_id'],
                'id' => (int) $row['data_id'],
                'clang' => (int) $row['clang_id'],
                'path' => $parts['path'],
                'host' => $parts['host'],
                'title' => $title !== '' ? $title : $parts['path'],
            ];
        }

        return $out;
    }

    /**
     * Zerlegt "//host/pfad" (Schema fehlt in der Tabelle). Auch "scheme://host/pfad" wird angenommen.
     *
     * @return array{host: string, path: string}|null
     */
    public static function split(string $url): ?array
    {
        $url = trim($url);
        if (preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//([^/?#]+)([^#]*)$~i', $url, $m) !== 1 || $m[1] === '') {
            return null;
        }
        $path = $m[2] !== '' ? $m[2] : '/';
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        return ['host' => strtolower($m[1]), 'path' => $path];
    }

    /**
     * Von welcher Basis aus eine url-Seite abgerufen wird. Die Adresse in der url-Zeile ist nie das Ziel
     * (nach einem Dump-Import zeigt sie auf die Herkunftsumgebung): maßgeblich ist wie bei Artikeln die
     * Basis der yrewrite-Domain mit diesem Host.
     *
     * @param array<string, ?string> $domainBases Host (mit Port) der yrewrite-Domains => aufgelöste Basis, null wenn von hier nicht erreichbar
     *
     * @return ?string Basis-Origin; null, wenn der Host zu keiner Domain gehört und nicht der aktuelle ist, oder die Domain nicht erreichbar ist
     */
    public static function baseFor(string $rowHost, array $domainBases, string $currentOrigin): ?string
    {
        $rowHost = strtolower(trim($rowHost));
        if (array_key_exists($rowHost, $domainBases)) {
            return $domainBases[$rowHost];
        }
        $p = parse_url($currentOrigin);
        $current = is_array($p) && isset($p['host']) ? strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '') : '';

        return $current !== '' && $current === $rowHost ? $currentOrigin : null;
    }

    /**
     * Darf die Zeile einer url-Seite gelöscht werden? Nur wenn ihr Profil nicht mehr existiert oder die
     * Seite unbekannt ist und kein Redakteurswissen (Keyword, Synonyme) daran hängt. Eine nur
     * vorübergehend fehlende url-Zeile darf das Keyword nicht kosten.
     */
    public static function shouldDelete(bool $profileExists, bool $known, bool $hasEditorData): bool
    {
        return !$profileExists || (!$known && !$hasEditorData);
    }

    private static function title(string $seo): string
    {
        $decoded = json_decode($seo, true);
        $title = is_array($decoded) ? ($decoded['title'] ?? false) : false;

        return is_string($title) ? trim($title) : '';
    }
}
