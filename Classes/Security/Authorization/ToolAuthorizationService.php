<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Security\Authorization;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Authorization\PrivilegeManagerInterface;
use Neos\Flow\Security\Policy\PolicyService;
use SJS\Flow\MCP\Security\Authorization\Privilege\ToolPrivilege;
use SJS\Flow\MCP\Security\Authorization\Privilege\ToolPrivilegeSubject;

#[Flow\Scope('singleton')]
class ToolAuthorizationService
{
    public function __construct(
        protected PrivilegeManagerInterface $privilegeManager,
        protected PolicyService $policyService,
    ) {
    }

    public function isGranted(ToolPrivilegeSubject $subject, Account $account): bool
    {
        $roles = [
            'Neos.Flow:Everybody' => $this->policyService->getRole('Neos.Flow:Everybody'),
            'Neos.Flow:AuthenticatedUser' => $this->policyService->getRole('Neos.Flow:AuthenticatedUser'),
        ];

        foreach ($account->getRoles() as $role) {
            $roles[$role->getIdentifier()] = $role;
        }

        foreach ($roles as $role) {
            $roles = [...$roles, ...$role->getAllParentRoles()];
        }

        return $this->privilegeManager->isGrantedForRoles($roles, ToolPrivilege::class, $subject);
    }
}
