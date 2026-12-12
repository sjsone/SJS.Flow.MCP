<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\FeatureSet;

use SJS\Flow\MCP\Domain\MCP\Skill;
use SJS\Flow\MCP\Extension\ExtensionInterface;

interface SkillsFeatureSetInterface extends FeatureSetInterface, ExtensionInterface
{
    /** @return list<Skill> */
    public function skillsList(): array;

    public function skillsGet(string $uri): ?Skill;
}
