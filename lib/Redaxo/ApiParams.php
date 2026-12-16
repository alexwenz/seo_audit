<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

/**
 * Prüft die Parameter eines API-Abrufs (kein rex_*). Unbekannte Parameter bleiben unbeachtet,
 * ungültige Werte werden abgelehnt statt stillschweigend ersetzt.
 */
final class ApiParams
{
    /**
     * Regeln je Parameter: ['int', Standard, Minimum, Maximum], ['bool', Standard], ['enum', Standard, Werte]
     * oder ['string', Standard].
     *
     * @param array<array-key, mixed> $get
     * @param array<string, array<int, mixed>> $rules
     * @return array<string, int|bool|string>
     * @throws ApiInputException Die Meldung ist für die Antwort gedacht und enthält keine Eingaben.
     */
    public static function read(array $get, array $rules): array
    {
        $out = [];
        foreach ($rules as $name => $rule) {
            $value = $get[$name] ?? '';
            if (!is_string($value) && !is_int($value)) {
                throw new ApiInputException($name . ' must be a single value');
            }
            $value = trim((string) $value);
            if ($value === '') {
                $out[$name] = $rule[1];
                continue;
            }
            $out[$name] = match ($rule[0]) {
                'int' => self::int($name, $value, $rule[2], $rule[3]),
                'bool' => match ($value) {
                    '1', 'true' => true,
                    '0', 'false' => false,
                    default => throw new ApiInputException($name . ' must be 0 or 1'),
                },
                'enum' => in_array($value, $rule[2], true) ? $value : throw new ApiInputException($name . ' must be one of: ' . implode(', ', $rule[2])),
                default => $value,
            };
        }

        return $out;
    }

    private static function int(string $name, string $value, int $min, int $max): int
    {
        // Höchstens neun Stellen: passt sicher in int und in die Spalten der Datenbank.
        if (preg_match('/^\d{1,9}$/D', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
            throw new ApiInputException($name . ' must be a number from ' . $min . ' to ' . $max);
        }

        return (int) $value;
    }
}
