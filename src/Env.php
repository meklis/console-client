<?php

namespace Meklis\Network\Console;

class Env
{
    public static function float($name, $default)
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            return $default;
        }
        if (!is_numeric($value) || $value < 0) {
            throw new \InvalidArgumentException("{$name} must be a non-negative number, got '{$value}'");
        }
        return (float)$value;
    }

    public static function bool($name, $default)
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            return $default;
        }
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new \InvalidArgumentException("{$name} must be a boolean (1/0, true/false, on/off), got '{$value}'");
        }
        return $bool;
    }
}
