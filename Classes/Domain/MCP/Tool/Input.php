<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\MCP\Tool;

use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
final class Input
{
    public static function string(mixed $value, string $name): string
    {
        if (!\is_string($value)) {
            throw new \InvalidArgumentException("$name must be a string.");
        }
        return $value;
    }

    public static function integer(mixed $value, string $name): int
    {
        if (!\is_int($value)) {
            throw new \InvalidArgumentException("$name must be an integer.");
        }
        return $value;
    }

    public static function optionalString(mixed $value, string $name): ?string
    {
        return $value === null ? null : self::string($value, $name);
    }

    /** @return array<string,mixed>|null */
    public static function optionalObject(mixed $value, string $name): ?array
    {
        return $value === null ? null : self::object($value, $name);
    }

    /** @return list<string>|null */
    public static function optionalStringList(mixed $value, string $name): ?array
    {
        return $value === null ? null : self::stringList($value, $name);
    }

    /** @return array<string,string>|null */
    public static function optionalStringMap(mixed $value, string $name): ?array
    {
        return $value === null ? null : self::stringMap($value, $name);
    }

    /** @return array<string,mixed> */
    public static function object(mixed $value, string $name): array
    {
        if (!\is_array($value)) {
            throw new \InvalidArgumentException("$name must be an object.");
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (!\is_string($key)) {
                throw new \InvalidArgumentException("$name must have string keys.");
            }
            $result[$key] = $item;
        }
        return $result;
    }

    /** @return list<string> */
    public static function stringList(mixed $value, string $name): array
    {
        if (!\is_array($value) || !\array_is_list($value)) {
            throw new \InvalidArgumentException("$name must be a list of strings.");
        }
        $result = [];
        foreach ($value as $item) {
            $result[] = self::string($item, $name);
        }
        return $result;
    }

    /** @return array<string,string> */
    public static function stringMap(mixed $value, string $name): array
    {
        $result = [];
        foreach (self::object($value, $name) as $key => $item) {
            $result[$key] = self::string($item, $name);
        }
        return $result;
    }
}
