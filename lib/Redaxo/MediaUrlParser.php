<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Erkennt Medienpool-Adressen und liefert den Dateinamen.
 *
 * - /media/<datei>  (auch hinter einem yrewrite-Unterordner: /sub/media/<datei>)
 * - /media/<typ>/<datei>   (Media Manager über yrewrite)
 * - index.php?rex_media_type=…&rex_media_file=<datei>
 * - dasselbe absolut oder protokollrelativ auf einem der eigenen Hosts
 *
 * Query-String und Cache-Buster werden ignoriert. Ohne REDAXO-Abhängigkeit,
 * damit die Klasse testbar bleibt.
 */
final class MediaUrlParser
{
    /** @var list<string> */
    private readonly array $ownHosts;

    /** @param list<string> $ownHosts Hosts ohne Port */
    public function __construct(array $ownHosts = [])
    {
        $this->ownHosts = array_values(array_map('strtolower', $ownHosts));
    }

    public function fileName(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || str_starts_with($src, '#')) {
            return null;
        }
        $p = parse_url(str_starts_with($src, '//') ? 'https:' . $src : $src);
        if (!is_array($p)) {
            return null;
        }
        if (isset($p['scheme']) || isset($p['host'])) {
            $scheme = strtolower($p['scheme'] ?? '');
            if (!in_array($scheme, ['http', 'https'], true) || !isset($p['host'])
                || !in_array(strtolower($p['host']), $this->ownHosts, true)) {
                return null;
            }
        }
        $path = $p['path'] ?? '';

        if (isset($p['query']) && (basename($path) === 'index.php' || $path === '' || $path === '/')) {
            parse_str($p['query'], $q);
            if (isset($q['rex_media_file']) && is_string($q['rex_media_file'])) {
                return self::clean($q['rex_media_file']);
            }
        }

        if (preg_match('~^(?:/(?!(?:theme|assets|redaxo)/)[^/]+)?/media/(?:[^/]+/)?([^/]+)$~', $path, $m) === 1) {
            return self::clean(rawurldecode($m[1]));
        }

        return null;
    }

    private static function clean(string $file): ?string
    {
        $file = trim($file);
        if ($file === '' || str_contains($file, '/') || str_contains($file, '\\') || $file === '.' || $file === '..') {
            return null;
        }

        return $file;
    }
}
