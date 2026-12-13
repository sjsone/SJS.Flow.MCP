<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\ObjectManagement\ObjectManager;
use Neos\Flow\Security\Account;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SJS\Flow\MCP\Domain\Connection\Connection;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\Server\Server;
use SJS\Flow\MCP\Domain\Server\Server\Configuration;

final class ProtocolCompatibilityTest extends TestCase
{
    public function testModernDiscoveryPreservesStringRequestIds(): void
    {
        $response = $this->rpc('server/discover', 'inspector-probe');
        self::assertSame('inspector-probe', $response['id']);
        self::assertSame(['2026-07-28'], $response['result']['supportedVersions']);
    }

    public function testToolListingPreservesStringRequestIds(): void
    {
        $response = $this->rpc('tools/list', 'tools-1');
        self::assertSame('tools-1', $response['id']);
        self::assertSame('complete', $response['result']['resultType']);
        self::assertSame(0, $response['result']['ttlMs']);
        self::assertSame('private', $response['result']['cacheScope']);
        self::assertSame([], $response['result']['tools']);
    }

    public function testLegacyInitializationNegotiatesTheRequestedVersion(): void
    {
        foreach (['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'] as $version) {
            $response = $this->rpc('initialize', 'init', ['protocolVersion' => $version]);
            self::assertSame('init', $response['id']);
            self::assertSame($version, $response['result']['protocolVersion']);
        }
    }

    public function testLegacyInitializationFallsBackToASupportedHandshakeVersion(): void
    {
        $response = $this->rpc('initialize', 1, ['protocolVersion' => '2099-01-01']);
        self::assertSame('2025-11-25', $response['result']['protocolVersion']);
    }

    public function testParameterErrorsPreserveStringRequestIds(): void
    {
        $response = $this->rpc('initialize', 'bad-init', ['protocolVersion' => 42]);
        self::assertSame('bad-init', $response['id']);
        self::assertSame(-32602, $response['error']['code']);
    }

    private function rpc(string $method, int|string $id, array $params = []): array
    {
        $request = $this->createMock(ActionRequest::class);
        $request->method('getArguments')->willReturn([
            'jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params,
        ]);
        $context = new ServerContext(new Connection('test', new Account(), ''), $request);
        $server = new Server('test', new Configuration([], []), $context, $this->createMock(ObjectManager::class), new NullLogger());

        return \json_decode($server->handleRequest(), true, 512, JSON_THROW_ON_ERROR);
    }
}
