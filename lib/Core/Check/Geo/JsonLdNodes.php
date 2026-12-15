<?php

declare(strict_types=1);

namespace SeoAudit\Core\Check\Geo;

use JsonException;

/** Liest JSON-LD-Blöcke aus und liefert die Knoten flach; `@graph` und Arrays oberster Ebene werden aufgelöst. */
final class JsonLdNodes
{
    /**
     * @param list<string> $blocks Rohinhalt der Script-Blöcke
     * @return array{valid: list<array<string, mixed>>, invalid: list<int>, empty: list<int>}
     */
    public static function parse(array $blocks): array
    {
        $valid = [];
        $invalid = [];
        $empty = [];
        foreach (array_values($blocks) as $i => $raw) {
            $clean = self::clean($raw);
            if ($clean === '') {
                $empty[] = $i;
                continue;
            }
            try {
                $data = json_decode($clean, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $invalid[] = $i;
                continue;
            }
            if (!is_array($data)) {
                $invalid[] = $i;
                continue;
            }
            foreach (self::flatten($data) as $node) {
                $valid[] = $node;
            }
        }

        return ['valid' => $valid, 'invalid' => $invalid, 'empty' => $empty];
    }

    /** Block ohne UTF-8-BOM und Leerraum. */
    public static function clean(string $raw): string
    {
        $raw = trim($raw);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        return trim($raw);
    }

    /**
     * Typen eines Knotens ohne Präfix `schema:` bzw. `http(s)://schema.org/`.
     *
     * @param array<string, mixed> $node
     * @return list<string>
     */
    public static function types(array $node): array
    {
        $raw = $node['@type'] ?? [];
        $raw = is_array($raw) ? $raw : [$raw];
        $out = [];
        foreach ($raw as $type) {
            if (!is_string($type) || trim($type) === '') {
                continue;
            }
            $out[] = (string) preg_replace('~^(?:schema:|https?://(?:www\.)?schema\.org/)~i', '', rtrim(trim($type), '/'));
        }

        return $out;
    }

    /**
     * @param array<mixed> $data
     * @return list<array<string, mixed>>
     */
    private static function flatten(array $data): array
    {
        if (array_is_list($data)) {
            $out = [];
            foreach ($data as $item) {
                if (is_array($item)) {
                    foreach (self::flatten($item) as $node) {
                        $out[] = $node;
                    }
                }
            }

            return $out;
        }
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            $out = self::flatten($data['@graph']);
            $rest = $data;
            unset($rest['@graph'], $rest['@context'], $rest['@id']);
            if (isset($rest['@type']) || array_filter(array_keys($rest), static fn ($k): bool => !str_starts_with((string) $k, '@')) !== []) {
                unset($data['@graph']);
                array_unshift($out, $data);
            }

            return $out;
        }

        return [$data];
    }
}
