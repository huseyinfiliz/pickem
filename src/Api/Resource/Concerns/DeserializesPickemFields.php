<?php

namespace HuseyinFiliz\Pickem\Api\Resource\Concerns;

use Carbon\Carbon;
use Flarum\Api\Context;

trait DeserializesPickemFields
{
    /**
     * Parse both ISO-8601/RFC3339 timestamps and YYYY-MM-DD date strings.
     */
    protected static function deserializeDate(mixed $value): mixed
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value;
        }

        if (is_string($value)) {
            try {
                return Carbon::parse($value)->toDateTime();
            } catch (\Throwable) {
                return $value;
            }
        }

        return $value;
    }

    /**
     * Convert empty strings and numeric strings into nullable integers.
     */
    protected static function deserializeNullableInt(mixed $value): mixed
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
            return (int) trim($value);
        }

        return $value;
    }

    /**
     * Normalize blank strings to null before validation and storage.
     */
    protected static function deserializeNullableString(mixed $value): mixed
    {
        if (null === $value || (is_string($value) && '' === trim($value))) {
            return null;
        }

        return $value;
    }

    protected static function assertCanViewOrManage(Context $context): void
    {
        $actor = $context->getActor();
        $actor->assertPermission($actor->can('pickem.view') || $actor->can('pickem.manage'));
    }
}
