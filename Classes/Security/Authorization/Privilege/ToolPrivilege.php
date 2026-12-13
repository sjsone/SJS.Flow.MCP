<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Security\Authorization\Privilege;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Authorization\Privilege\AbstractPrivilege;
use Neos\Flow\Security\Authorization\Privilege\PrivilegeSubjectInterface;
use Neos\Flow\Security\Exception\InvalidPolicyException;
use Neos\Flow\Security\Exception\InvalidPrivilegeTypeException;

/**
 * Matches a delimiter-free regular expression against the exposed tool name.
 */
#[Flow\Proxy(false)]
class ToolPrivilege extends AbstractPrivilege
{
    public function matchesSubject(PrivilegeSubjectInterface $subject): bool
    {
        if (!$subject instanceof ToolPrivilegeSubject) {
            throw new InvalidPrivilegeTypeException('ToolPrivilege requires a ToolPrivilegeSubject.', 1797116401);
        }

        $matcher = $this->getParsedMatcher();
        $result = str_contains($matcher, "\x01") ? false : @preg_match("\x01" . $matcher . "\x01", $subject->toolName);
        if ($result === false) {
            throw new InvalidPolicyException(
                sprintf('Invalid tool matcher in privilege target "%s".', $this->getPrivilegeTargetIdentifier()),
                1797116402,
            );
        }

        return $result === 1;
    }
}
