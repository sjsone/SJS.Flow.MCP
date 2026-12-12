<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server\Method\Skills\GetMethod;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\MCP\Skill;

#[Flow\Proxy(false)]
class Result implements \JsonSerializable
{
    public function __construct(public readonly Skill $skill)
    {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['resultType' => 'complete', 'skill' => $this->skill, 'ttlMs' => 0, 'cacheScope' => 'private'];
    }
}
