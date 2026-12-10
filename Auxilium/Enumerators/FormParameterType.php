<?php

namespace Auxilium\Enumerators;

use Auxilium\Utilities\UUIDUtilities;

enum FormParameterType: string
{
    case UUID = "UUID";
    case TEXT = "TEXT";

    public function Accepts(mixed $value): bool
    {
        return match($this)
        {
            self::UUID => is_string($value) && UUIDUtilities::IsValid($value),
            self::TEXT => is_string($value),
        };
    }
}
