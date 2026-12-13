<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Client\Request\Skills;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Transport\JsonRPC\Request;

#[Flow\Proxy(false)]
class GetRequest
{
    public const Method = 'skills/get';

    public function __construct(
        public readonly int|string $id,
        public readonly string $uri,
    ) {
    }

    public static function fromJsonRPCRequest(Request $request): self
    {
        $listRequest = ListRequest::fromJsonRPCRequest($request);
        $params = $request->params;
        $uri = \is_array($params) ? ($params['uri'] ?? null) : null;
        if (!\is_string($uri) || !str_ends_with($uri, '/SKILL.md')) {
            throw new \InvalidArgumentException('uri must identify a skill SKILL.md');
        }
        return new self($listRequest->id, $uri);
    }
}
