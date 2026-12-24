<?php

namespace App\Support;

use OwenIt\Auditing\Contracts\AttributeRedactor;

/**
 * Replaces a value in the audit log with a fixed marker, so the log records that the field changed
 * (and who changed it, and when) without keeping any part of the value. Used for password hashes
 * (User::$attributeModifiers). The audit:redact-passwords command puts the same marker in older
 * entries, and the development rollback (App\DevSeed\Rollback) never writes it back.
 */
final class AuditRedacted implements AttributeRedactor
{
    public const MARKER = '[redacted]';

    public static function redact($value): string
    {
        return self::MARKER;
    }
}
