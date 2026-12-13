<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use GuzzleHttp\Psr7\ServerRequest;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\ActionResponse;
use Neos\Flow\Security\Context;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SJS\Flow\MCP\Controller\MCPController;
use SJS\Flow\MCP\Domain\Server\Server;

final class HttpTransportTest extends TestCase
{
    public function testSseAcceptHeaderReachesAuthentication(): void
    {
        $response = $this->controller('GET', null)->mcpAction();
        self::assertSame(401, $response->getStatusCode());
    }

    public function testAuthenticatedGetDoesNotDispatchAnEmptyRpcRequest(): void
    {
        $server = $this->createMock(Server::class);
        $server->expects(self::never())->method('handleRequest');
        $response = $this->controller('GET', $server)->mcpAction();
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeaderLine('Allow'));
    }

    public function testNotificationsReturnAcceptedWithoutABody(): void
    {
        $server = $this->createMock(Server::class);
        $server->method('handleRequest')->willReturn('');
        $response = $this->controller('POST', $server)->mcpAction();
        self::assertSame(202, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    private function controller(string $method, ?Server $server): MCPController
    {
        if ($server !== null) {
            (new \ReflectionProperty(Server::class, 'name'))->setValue($server, 'test');
        }
        $controller = new class extends MCPController {
            private ?Server $testServer;

            public function prepare(ActionRequest $request, ?Server $server, Context $securityContext): void
            {
                $this->testServer = $server;
                $this->securityContext = $securityContext;
                $this->mcpLogger = new NullLogger();
                $this->initializeController($request, new ActionResponse());
            }

            protected function buildServerFromRequest(): ?Server
            {
                return $this->testServer;
            }

            protected function isLegacy(): bool
            {
                return false;
            }
        };
        $request = $this->createMock(ActionRequest::class);
        $request->method('getHttpRequest')->willReturn(new ServerRequest($method, 'https://example.test/mcp', ['Accept' => 'text/event-stream']));
        $request->method('getFormat')->willReturn('json');
        $controller->prepare($request, $server, $this->createMock(Context::class));

        return $controller;
    }
}
