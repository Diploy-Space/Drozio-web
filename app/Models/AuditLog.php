<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_audit_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'context' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Audit logs are append-only.'));
        static::deleting(static fn () => throw new LogicException('Audit logs are append-only.'));
    }
}
