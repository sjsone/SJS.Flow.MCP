<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Client\Request\Resources\Templates;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Transport\JsonRPC\Request;

#[Flow\Proxy(false)]
class ListRequest
{
    public const Method = "resources/templates/list";

    public function __construct(
        public readonly int|string $id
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
