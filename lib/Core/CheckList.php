<?php

declare(strict_types=1);

namespace SeoAudit\Core;

use SeoAudit\Core\Check\CheckInterface;

/** Bereinigt eine Prüfliste, die ein Projekt über den Erweiterungspunkt verändert hat. */
final class CheckList
{
    /**
     * Übernimmt nur Elemente, die CheckInterface implementieren; ein Element mit bereits
     * vergebener ID wird verworfen (das erste gewinnt). Ist $candidate keine Liste oder
     * wurde jedes Element verworfen, gilt $fallback (eine leere Liste bleibt leer). Jedes verworfene Element wird über $onDiscard gemeldet.
     *
     * @param list<CheckInterface> $fallback
     * @param null|callable(string): void $onDiscard
     *
     * @return list<CheckInterface>
     */
    public static function sanitize(mixed $candidate, array $fallback, ?callable $onDiscard = null): array
    {
        $report = static function (string $message) use ($onDiscard): void {
            if ($onDiscard !== null) {
                $onDiscard($message);
            }
        };
        $messages = [];
        if (!is_array($candidate)) {
            $report('subject is not a list, default checks are used');

            return $fallback;
        }
        $out = [];
        $ids = [];
        foreach ($candidate as $item) {
            if (!$item instanceof CheckInterface) {
                $messages[] = 'discarded ' . get_debug_type($item) . ': not a CheckInterface';
                continue;
            }
            $id = $item->id();
            if (isset($ids[$id])) {
                $messages[] = 'discarded ' . $item::class . ': check id "' . $id . '" is already taken';
                continue;
            }
            $ids[$id] = true;
            $out[] = $item;
        }

        if ($out === [] && $candidate !== []) {
            // Eine einzige Meldung, die die verworfenen Elemente mitnennt.
            $report('all items were discarded (' . implode('; ', $messages) . '), default checks are used');

            return $fallback;
        }
        foreach ($messages as $message) {
            $report($message);
        }

        return $out;
    }
}
