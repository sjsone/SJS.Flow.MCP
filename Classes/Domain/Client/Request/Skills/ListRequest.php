<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Client\Request\Skills;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Transport\JsonRPC\Request;

#[Flow\Proxy(false)]
class ListRequest
{
    public const Method = 'skills/list';

    public function __construct(
        public readonly int|string $id,
        public readonly ?string $cursor = null,
    ) {
    }

    public static function fromJsonRPCRequest(Request $request): self
    {
        if ($request->id === null) {
            throw new \InvalidArgumentException('id in request is null');
        }
        $params = $request->params;
        if (!\is_array($params) || $request->meta === null || $request->meta->clientInfo === null || $request->meta->clientCapabilities === null) {
            throw new \InvalidArgumentException('Skills requests require protocolVersion, clientInfo and clientCapabilities in params._meta');
        }
        $cursor = $params['cursor'] ?? null;
        if ($cursor !== null && !\is_string($cursor)) {
            throw new \InvalidArgumentException('cursor must be a string');
        }
        return new self($request->id, $cursor);
    }
}
