<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Transport\JsonRPC\Request;

use Neos\Flow\Annotations as Flow;

/**
 * MCP protocol metadata carried in each request via the _meta field.
 *
 * MCP spec 2026-07-28
 */
#[Flow\Proxy(false)]
class Meta
{
    /**
     * @param string $clientProtocolVersion 
     * @param array<string,mixed>|null $clientInfo Optional client identity (name, version)
     * @param array<string,mixed>|null $clientCapabilities Optional client capabilities
     */
    public function __construct(
        public readonly string $clientProtocolVersion,
        public readonly array|null $clientInfo = null,
        public readonly array|null $clientCapabilities = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $protocolVersion = $data['io.modelcontextprotocol/protocolVersion'] ?? $data['protocolVersion'] ?? null;
        if (!\is_string($protocolVersion) || $protocolVersion === '') {
            throw new \InvalidArgumentException('_meta.protocolVersion must be a non-empty string');
        }

        $clientInfo = null;
        $clientInfoData = $data['io.modelcontextprotocol/clientInfo'] ?? $data['clientInfo'] ?? null;
        if (\is_array($clientInfoData)) {
            /** @var array<string, mixed> $clientInfoData */
            $clientInfo = $clientInfoData;
        }

        $capabilities = null;
        $capabilitiesData = $data['io.modelcontextprotocol/clientCapabilities'] ?? $data['capabilities'] ?? null;
        if (\is_array($capabilitiesData)) {
            /** @var array<string, mixed> $capabilitiesData */
            $capabilities = $capabilitiesData;
        }

        return new self(
            $protocolVersion,
            $clientInfo,
            $capabilities,
        );
    }
}
