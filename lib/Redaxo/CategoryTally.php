<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Stand einer Kategorie für die Strukturverwaltung, gezählt über ihre Seiten (kein rex_*).
 * Eine Seite mit roter und gelber Ampel zählt nur als rot.
 */
final class CategoryTally
{
    private int $total = 0;
    private int $checked = 0;
    private int $red = 0;
    private int $yellow = 0;

    /** @param array<string> $lights Ampeln der Bereiche; zählen nur bei state „ok“ */
    public function add(string $state, array $lights): void
    {
        ++$this->total;
        $lights = $state === 'ok' ? array_diff($lights, ['', 'grey']) : [];
        if ($lights === []) {
            return;
        }
        ++$this->checked;
        if (in_array('red', $lights, true)) {
            ++$this->red;
        } elseif (in_array('yellow', $lights, true)) {
            ++$this->yellow;
        }
    }

    public function total(): int
    {
        return $this->total;
    }

    public function unchecked(): int
    {
        return $this->total - $this->checked;
    }

    /** Das Schlechteste gibt die Farbe vor; grau, wenn nichts geprüft ist. */
    public function color(): string
    {
        return match (true) {
            $this->red > 0 => 'red',
            $this->yellow > 0 => 'yellow',
            $this->checked > 0 => 'green',
            default => 'grey',
        };
    }

    /** @return array{red: int, yellow: int, green: int, unchecked: int} */
    public function counts(): array
    {
        return [
            'red' => $this->red,
            'yellow' => $this->yellow,
            'green' => $this->checked - $this->red - $this->yellow,
            'unchecked' => $this->unchecked(),
        ];
    }

    /** Zahl der Seiten, die zur Farbe geführt haben. */
    public function count(): int
    {
        return match ($this->color()) {
            'red' => $this->red,
            'yellow' => $this->yellow,
            default => $this->checked,
        };
    }
}
