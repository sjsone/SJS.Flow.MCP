<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server\Method\Skills;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\Client\Request\Skills\ListRequest;
use SJS\Flow\MCP\Domain\MCP\Skill;
use SJS\Flow\MCP\Domain\Server\Method\Skills\ListMethod\Result;
use SJS\Flow\MCP\Transport\JsonRPC\Response;

#[Flow\Proxy(false)]
class ListMethod
{
    private const PAGE_SIZE = 50;

    /** @param list<Skill> $skills */
    public static function handle(ListRequest $request, array $skills): string
    {
        usort($skills, fn(Skill $a, Skill $b): int => strcmp($a->uri, $b->uri));
        $offset = 0;
        if ($request->cursor !== null) {
            $lastUri = base64_decode($request->cursor, true);
            $uris = array_map(fn(Skill $skill): string => $skill->uri, $skills);
            $index = $lastUri === false ? false : array_search($lastUri, $uris, true);
            if ($index === false) {
                throw new \InvalidArgumentException('Invalid skills cursor; restart skills/list');
            }
            $offset = $index + 1;
        }
        $page = array_slice($skills, $offset, self::PAGE_SIZE);
        $nextCursor = $offset + count($page) < count($skills) ? base64_encode($page[count($page) - 1]->uri) : null;

        return (new Response($request->id))->result(new Result($page, $nextCursor));
    }
}
