<?php

declare(strict_types=1);

namespace App\Domains\Audit\Models;

enum AuditType: string
{
    case Insert = 'insert';
    case Update = 'update';
    case Delete = 'delete';
}
