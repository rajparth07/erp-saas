<?php

namespace App\Domain\Audit\Exceptions;

use LogicException;

final class AuditLogIsAppendOnly extends LogicException
{
    public static function make(string $table = 'audit_logs'): self
    {
        return new self("{$table} is append-only: rows are never updated or deleted. Record a new entry instead.");
    }
}
