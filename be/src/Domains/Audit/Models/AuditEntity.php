<?php

declare(strict_types=1);

namespace App\Domains\Audit\Models;

enum AuditEntity: string
{
    case Users = 'users';
    case Vacations = 'vacations';
}
