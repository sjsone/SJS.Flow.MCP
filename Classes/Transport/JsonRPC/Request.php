<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Transport\JsonRPC;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Transport\JsonRPC\Request\Meta;

#[Flow\Proxy(false)]
class Request
{
    public function __construct(
        public readonly int|string|null $id,
        public readonly string $method,
        public readonly mixed $params = null,
        public readonly ?Meta $meta = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        self::assertRequestData($data);

        $id = $data['id'] ?? null;
        if ($id !== null && !\is_int($id) && !\is_string($id)) {
            throw new \InvalidArgumentException("id must be an integer or string");
        }

        $method = $data['method'];
        if (!\is_string($method)) {
            throw new \InvalidArgumentException("method must be a string");
        }

        $params = $data['params'] ?? null;

        $meta = null;
        $metaData = \is_array($params) ? ($params['_meta'] ?? $data['_meta'] ?? null) : ($data['_meta'] ?? null);
        // _meta also carries progress tokens and extension data in earlier MCP revisions.
        // Parse protocol metadata only when the client explicitly declares a version.
        if (\is_array($metaData) && (
            \array_key_exists('io.modelcontextprotocol/protocolVersion', $metaData)
            || \array_key_exists('protocolVersion', $metaData)
        )) {
            /** @var array<string, mixed> $metaData */
            $meta = Meta::fromArray($metaData);
        }

        return new self(
            $id,
            $method,
            $params,
            $meta,
        );
    }

    /**
     * @param array<string,mixed> $data
     */
    protected static function assertRequestData(array $data, bool $withId = false): void
    {
        $jsonRpc = $data['jsonrpc'] ?? null;
        if ($jsonRpc === null) {
            throw new \Exception("jsonrpc is missing");
        }
        if ($jsonRpc !== "2.0") {
            throw new \Exception("jsonrpc is not 2.0");
        }

        $method = $data['method'] ?? null;
        if ($method === null) {
            throw new \Exception("method required");
        }

        if ($withId) {
            $id = $data['id'] ?? null;
            if ($id === null) {
                throw new \Exception("id required");
            }
        }
    }

}
