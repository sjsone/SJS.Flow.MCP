<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SJS\Flow\MCP\Domain\MCP\Tool\Input;

final class ToolInputTest extends TestCase
{
    /** @dataProvider invalidValues */
    public function testMalformedValuesAreRejectedWithoutCoercion(string $method, mixed $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('argument');
        Input::$method($value, 'argument');
    }

    public static function invalidValues(): array
    {
        return [
            'missing string' => ['string', null],
            'array string' => ['string', ['value']],
            'integer string' => ['string', 42],
            'numeric integer' => ['integer', '42'],
            'float integer' => ['integer', 4.2],
            'boolean integer' => ['integer', true],
            'scalar object' => ['object', 'value'],
            'list object' => ['object', ['value']],
            'scalar list' => ['stringList', 'value'],
            'map list' => ['stringList', ['key' => 'value']],
            'mixed list' => ['stringList', ['valid', 42]],
            'nested map' => ['stringMap', ['key' => ['nested']]],
            'optional malformed value' => ['optionalString', false],
        ];
    }

    public function testTypedValuesAndExplicitEmptySelectionsArePreserved(): void
    {
        self::assertSame('', Input::string('', 'argument'));
        self::assertSame(0, Input::integer(0, 'argument'));
        self::assertSame(['key' => ['nested']], Input::object(['key' => ['nested']], 'argument'));
        self::assertSame(['a', 'b'], Input::stringList(['a', 'b'], 'argument'));
        self::assertSame(['key' => 'value'], Input::stringMap(['key' => 'value'], 'argument'));
        self::assertSame([], Input::optionalStringList([], 'argument'));
        self::assertSame([], Input::optionalObject([], 'argument'));
        self::assertNull(Input::optionalString(null, 'argument'));
        self::assertNull(Input::optionalStringMap(null, 'argument'));
    }
}
