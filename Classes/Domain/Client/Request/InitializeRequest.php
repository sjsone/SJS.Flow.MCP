<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Client\Request;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Transport\JsonRPC\Request;

/**
 * @deprecated since MCP 2026-07-28: the initialize/initialized handshake is retired.
 *             Use _meta on each request for protocol version + client identity,
 *             and server/discover for optional capability discovery.
 * @see DiscoverRequest
 */
#[Flow\Proxy(false)]
class InitializeRequest
{
    public const Method = "initialize";

    public function __construct(
        public readonly int|string $id,
    ) {
    }

    public static function fromJsonRPCRequest(Request $request): self
    {
        $id = $request->id;
        if ($id === null) {
            throw new \InvalidArgumentException("id in request is null");
        }

        return new self(
            $id
        );
    }
}
