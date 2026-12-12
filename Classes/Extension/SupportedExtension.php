<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Extension;

use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
enum SupportedExtension: string
{
    case SKILLS = 'io.modelcontextprotocol/skills';
}
