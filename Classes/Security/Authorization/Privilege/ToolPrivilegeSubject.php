<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Security\Authorization\Privilege;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Authorization\Privilege\PrivilegeSubjectInterface;

#[Flow\Proxy(false)]
final class ToolPrivilegeSubject implements PrivilegeSubjectInterface
{
    public function __construct(
        public readonly string $toolName,
        public readonly string $serverName,
        public readonly string $featureSetName,
    ) {
    }
}
