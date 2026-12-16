<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use InvalidArgumentException;

/**
 * Ungültige Angabe in einem API-Abruf. Nur der Text dieser Ausnahme geht in die Antwort (Status 400), alles
 * andere bleibt im Log.
 */
final class ApiInputException extends InvalidArgumentException
{
}
