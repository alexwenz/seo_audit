<?php

declare(strict_types=1);

namespace SeoAudit\Core\Site;

/**
 * Wertet eine robots.txt nach RFC 9309 aus. Gesperrt heißt: ein tiefer Pfad der Website ist verboten.
 *
 * Aufeinanderfolgende User-agent-Zeilen bilden eine Gruppe. Gibt es für einen
 * Agent eine eigene Gruppe, gilt nur sie (mehrere Gruppen desselben Agents
 * werden vereinigt); sonst gilt "*". Bei Allow und Disallow gewinnt die längere
 * Übereinstimmung, bei Gleichstand Allow. Namen vergleicht die Klasse ohne
 * Beachtung der Groß-/Kleinschreibung.
 */
final class RobotsTxt
{
    public const AI_AGENTS = ['GPTBot', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'OAI-SearchBot', 'Google-Extended', 'ChatGPT-User', 'anthropic-ai', 'CCBot'];

    /** Crawler, die Inhalte für Suche und Antworten abrufen. */
    public const SEARCH_AGENTS = ['OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Claude-SearchBot', 'Claude-User'];

    /** Tokens, die nur das Training von Modellen steuern. */
    public const TRAINING_AGENTS = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'CCBot', 'anthropic-ai'];

    /** Tiefer Pfad: Eine Sperre der Startseite allein gilt nicht als gesperrt. */
    private const PROBE_PATH = '/seo-audit-probe/page';

    /**
     * @param list<string> $agents
     *
     * @return list<string> die gesperrten Agents, in der Reihenfolge von $agents
     */
    public static function blockedAgents(string $robots, array $agents): array
    {
        $groups = self::groups($robots);
        $blocked = [];
        foreach ($agents as $agent) {
            if (self::isBlocked(self::rulesFor($groups, $agent))) {
                $blocked[] = $agent;
            }
        }

        return $blocked;
    }

    /** @return list<array{agents: list<string>, rules: list<array{bool, string}>}> Regel: [erlaubt, Muster] */
    private static function groups(string $robots): array
    {
        $robots = (string) preg_replace('/^\xEF\xBB\xBF/', '', $robots);
        $groups = [];
        $group = null;
        $collecting = false; // true, solange nur User-agent-Zeilen aufeinanderfolgen
        foreach (preg_split('/\R/', $robots) ?: [] as $line) {
            $hash = strpos($line, '#');
            if ($hash !== false) {
                $line = substr($line, 0, $hash);
            }
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $field = strtolower(trim(substr($line, 0, $colon)));
            $value = trim(substr($line, $colon + 1));
            if ($field === 'user-agent') {
                if (!$collecting || $group === null) {
                    if ($group !== null) {
                        $groups[] = $group;
                    }
                    $group = ['agents' => [], 'rules' => []];
                    $collecting = true;
                }
                $token = $value === '*' ? '*' : (preg_match('/^[A-Za-z_-]+/', $value, $m) === 1 ? strtolower($m[0]) : null);
                if ($token !== null) {
                    $group['agents'][] = $token;
                }
            } elseif ($field === 'allow' || $field === 'disallow') {
                $collecting = false;
                if ($group !== null && $value !== '') {
                    $group['rules'][] = [$field === 'allow', $value];
                }
            } else {
                // Andere Felder (Sitemap, Crawl-delay) beenden eine Gruppe nicht.
                continue;
            }
        }
        if ($group !== null) {
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * @param list<array{agents: list<string>, rules: list<array{bool, string}>}> $groups
     *
     * @return list<array{bool, string}>
     */
    private static function rulesFor(array $groups, string $agent): array
    {
        $name = strtolower($agent);
        foreach ([$name, '*'] as $wanted) {
            $found = false;
            $rules = [];
            foreach ($groups as $group) {
                if (in_array($wanted, $group['agents'], true)) {
                    $found = true;
                    array_push($rules, ...$group['rules']);
                }
            }
            if ($found) {
                return $rules;
            }
        }

        return [];
    }

    /** @param list<array{bool, string}> $rules */
    private static function isBlocked(array $rules): bool
    {
        $best = -1;
        $allowed = true;
        foreach ($rules as [$allow, $pattern]) {
            if (!self::matches($pattern, self::PROBE_PATH)) {
                continue;
            }
            $length = strlen($pattern);
            if ($length > $best || ($length === $best && $allow)) {
                $best = $length;
                $allowed = $allow;
            }
        }

        return !$allowed;
    }

    /** Trifft das Muster den Pfad? "*" steht für beliebig viel, "$" für das Pfadende. */
    private static function matches(string $pattern, string $path): bool
    {
        $regex = '';
        foreach (str_split($pattern) as $i => $char) {
            if ($char === '*') {
                $regex .= '.*';
            } elseif ($char === '$' && $i === strlen($pattern) - 1) {
                $regex .= '$';
            } else {
                $regex .= preg_quote($char, '#');
            }
        }

        return preg_match('#^' . $regex . '#', $path) === 1;
    }
}
