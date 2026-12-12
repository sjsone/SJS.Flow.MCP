<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server\Method\Skills\ListMethod;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\MCP\Skill;

#[Flow\Proxy(false)]
class Result implements \JsonSerializable
{
    /** @param list<Skill> $skills */
    public function __construct(
        public readonly array $skills,
        public readonly ?string $nextCursor = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $data = ['resultType' => 'complete', 'skills' => $this->skills, 'ttlMs' => 0, 'cacheScope' => 'private'];
        if ($this->nextCursor !== null) {
            $data['nextCursor'] = $this->nextCursor;
        }
        return $data;
    }
}
