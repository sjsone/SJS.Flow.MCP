<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server\Method\InitializeMethod;

use Neos\Flow\Annotations as Flow;

/**
 * @deprecated since MCP 2026-07-28: the initialize result is replaced by
 *             DiscoverMethod\Result returned from the server/discover RPC.
 * @see \SJS\Flow\MCP\Domain\Server\Method\DiscoverMethod\Result
 */
#[Flow\Proxy(false)]
class Result implements \JsonSerializable
{
    public const SUPPORTED_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(public readonly string $protocolVersion = self::SUPPORTED_VERSIONS[0])
    {
    }

    /**
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {

        return [
            "protocolVersion" => $this->protocolVersion,
            "capabilities" => [
                "resources" => [
                    "listChanged" => false,
                    "subscribe" => false,
                ],
                "completions" => (object) [],
                "tools" => (object) [],
            ],
            "instructions" => "do stuff",
            "serverInfo" => [
                "name" => "Neos MCP",
                "version" => "0.0.1",
            ]
        ];
    }
}
