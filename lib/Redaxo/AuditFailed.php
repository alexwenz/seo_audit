<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo;

use RuntimeException;

/**
 * AuditService::check() konnte das Ergebnis nicht lesen oder speichern
 * (Datenbankfehler). Die Ursache hängt als previous an und ist bereits per
 * rex_logger protokolliert; Aufrufer zeigen nur einen allgemeinen Hinweis.
 */
final class AuditFailed extends RuntimeException
{
}
