<?php

declare(strict_types=1);

namespace SeoAudit\Core;

enum Severity: string
{
    case Blocker = 'blocker';
    case Error = 'error';
    case Warning = 'warning';
    case Ok = 'ok';
    case Info = 'info';
    case Na = 'na';

    /** Higher rank means more severe. */
    public function rank(): int
    {
        return match ($this) {
            self::Blocker => 6,
            self::Error => 5,
            self::Warning => 4,
            self::Ok => 3,
            self::Info => 2,
            self::Na => 1,
        };
    }

    /** Returns the most severe value; Na when called without arguments. */
    public static function worst(self ...$severities): self
    {
        $worst = self::Na;
        foreach ($severities as $severity) {
            if ($severity->rank() > $worst->rank()) {
                $worst = $severity;
            }
        }
        return $worst;
    }
}
