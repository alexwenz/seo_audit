<?php

declare(strict_types=1);

namespace SeoAudit\Redaxo\Setup;

/** Zustand einer Zeile der Einrichtungs-Checkliste. */
enum State: string
{
    case Ok = 'ok';
    case Open = 'open';
    case Problem = 'problem';
    case Question = 'question';
    case Hint = 'hint';
}
