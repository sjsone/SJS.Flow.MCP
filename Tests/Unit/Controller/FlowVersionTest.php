<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;
use SJS\Flow\MCP\Controller\MCPController;

final class FlowVersionTest extends TestCase
{
    /**
     * @dataProvider versions
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFlowVersionRequiresAStringAndDetectsLegacyVersions(mixed $version, ?bool $legacy): void
    {
        \define('FLOW_VERSION_BRANCH', $version);
        $controller = new class extends MCPController {
            public function usesLegacyFlow(): bool
            {
                return $this->isLegacy();
            }
        };
        if ($legacy === null) {
            $this->expectException(\UnexpectedValueException::class);
            $this->expectExceptionMessage('FLOW_VERSION_BRANCH must be a string.');
        }
        $actual = $controller->usesLegacyFlow();
        self::assertSame($legacy, $actual);
    }

    public static function versions(): array
    {
        return [
            'Flow 8' => ['8.3', true],
            'Flow 9' => ['9.1', false],
            'integer' => [9, null],
            'boolean' => [false, null],
            'null' => [null, null],
        ];
    }
}
