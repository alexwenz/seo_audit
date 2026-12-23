<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Prüft die Parameter eines API-Abrufs (kein rex_*). Unbekannte Parameter bleiben unbeachtet,
 * ungültige Werte werden abgelehnt statt stillschweigend ersetzt. Fehlt ein Parameter oder ist er leer,
 * gilt der Standard.
 *
 * Jede Methode wirft bei einem ungültigen Wert eine ApiInputException. Ihre Meldung ist für die Antwort
 * gedacht und enthält keine Eingaben.
 */
final readonly class ApiParams
{
    /** @param array<array-key, mixed> $get */
    public function __construct(private array $get)
    {
    }

    public function string(string $name): string
    {
        $value = $this->get[$name] ?? '';
        if (!is_string($value) && !is_int($value)) {
            throw new ApiInputException($name . ' must be a single value');
        }

        return trim((string) $value);
    }

    public function int(string $name, int $default, int $min, int $max): int
    {
        $value = $this->string($name);
        if ($value === '') {
            return $default;
        }
        // Höchstens neun Stellen: passt sicher in int und in die Spalten der Datenbank.
        if (preg_match('/^\d{1,9}$/D', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
            throw new ApiInputException($name . ' must be a number from ' . $min . ' to ' . $max);
        }

        return (int) $value;
    }

    /** Ohne Angabe false. */
    public function bool(string $name): bool
    {
        return match ($this->string($name)) {
            '1', 'true' => true,
            '', '0', 'false' => false,
            default => throw new ApiInputException($name . ' must be 0 or 1'),
        };
    }

    /** @param list<string> $values */
    public function enum(string $name, string $default, array $values): string
    {
        $value = $this->string($name);
        if ($value === '') {
            return $default;
        }

        return in_array($value, $values, true) ? $value : throw new ApiInputException($name . ' must be one of: ' . implode(', ', $values));
    }
}
