<?php

declare(strict_types=1);

namespace SeoAudit\Core;

enum LinkKind
{
    case External;
    case InternalOnline;
    case InternalOffline;
    case InternalMissing;
    case Anchor;
    case Mail;
    case Tel;
    case File;
}
