<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** @internal */
final class Values
{
    public static function int(mixed $v): ?int
    {
        return \is_int($v) ? $v : null;
    }

    public static function str(mixed $v): ?string
    {
        return \is_string($v) ? $v : null;
    }
}
