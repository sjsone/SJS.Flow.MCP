<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server\Method\Skills;

use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\Client\Request\Skills\GetRequest;
use SJS\Flow\MCP\Domain\MCP\Skill;
use SJS\Flow\MCP\Domain\Server\Method\Skills\GetMethod\Result;
use SJS\Flow\MCP\Transport\JsonRPC\ErrorCode;
use SJS\Flow\MCP\Transport\JsonRPC\Response;

#[Flow\Proxy(false)]
class GetMethod
{
    public static function handle(GetRequest $request, ?Skill $skill): string
    {
        $response = new Response($request->id);
        return $skill === null
            ? $response->error('Unknown skill: ' . $request->uri, ErrorCode::INVALID_PARAMS)
            : $response->result(new Result($skill));
    }
}
