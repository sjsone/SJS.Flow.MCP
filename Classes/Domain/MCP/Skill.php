<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\MCP;

use Neos\Flow\Annotations as Flow;

#[Flow\Proxy(false)]
class Skill implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $frontmatter All author-supplied YAML fields, without filtering
     * @param list<array{uri: string, digest: string, size: int}>|'dynamic' $resources
     */
    public function __construct(
        public readonly string $uri,
        public readonly array $frontmatter,
        public readonly array|string $resources,
    ) {
        if (!str_ends_with($uri, '/SKILL.md')) {
            throw new \InvalidArgumentException('A skill URI must end in /SKILL.md');
        }
        $name = $frontmatter['name'] ?? null;
        $description = $frontmatter['description'] ?? null;
        if (!\is_string($name) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $name) !== 1 || \strlen($name) > 64) {
            throw new \InvalidArgumentException('Invalid skill name');
        }
        if (rawurldecode(basename(substr($uri, 0, -\strlen('/SKILL.md')))) !== $name) {
            throw new \InvalidArgumentException('The skill URI must end in the frontmatter name followed by /SKILL.md');
        }
        if (!\is_string($description) || trim($description) === '' || mb_strlen($description) > 1024) {
            throw new \InvalidArgumentException('A skill description must contain 1–1024 characters');
        }
        if ($resources === 'dynamic') {
            return;
        }
        if (!\is_array($resources) || !array_is_list($resources)) {
            throw new \InvalidArgumentException('Skill resources must be a list or "dynamic"');
        }
        $seen = [];
        $root = substr($uri, 0, -\strlen('SKILL.md'));
        foreach ($resources as $resource) {
            $resourceUri = $resource['uri'];
            $relativePath = substr($resourceUri, \strlen($root));
            if (
                !str_starts_with($resourceUri, $root) || $relativePath === '' ||
                preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)|[\\\\]~', rawurldecode($relativePath)) === 1 ||
                strpbrk($relativePath, '?#') !== false ||
                isset($seen[$resourceUri]) || $resource['size'] < 0 ||
                preg_match('/^sha256:[a-f0-9]{64}$/D', $resource['digest']) !== 1
            ) {
                throw new \InvalidArgumentException('Invalid or duplicate skill resource');
            }
            $seen[$resourceUri] = true;
        }
        if (!isset($seen[$uri])) {
            throw new \InvalidArgumentException('The skill manifest must include SKILL.md');
        }
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'uri' => $this->uri,
            'frontmatter' => (object) $this->frontmatter,
            'resources' => $this->resources,
        ];
    }
}
