<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Extension;

interface ExtensionInterface
{
    public function getExtensionType(): SupportedExtension;

    /** @return array<string, mixed> */
    public function getExtensionSettings(): array;
}
