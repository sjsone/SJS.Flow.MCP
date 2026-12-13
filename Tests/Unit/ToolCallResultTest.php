<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SJS\Flow\MCP\Domain\Client\Request\Tools\CallRequest;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\Server\Method\Tools\CallMethod;

final class ToolCallResultTest extends TestCase
{
    public function testStructuredToolResultsIncludeTheCompletionDiscriminatorAndTextFallback(): void
    {
        $documents = ['document-1' => ['title' => 'Home', 'uri' => 'https://example.test/']];
        $response = $this->call(Content::structuredWithFallback($documents));

        self::assertSame('call-1', $response['id']);
        self::assertSame('complete', $response['result']['resultType']);
        self::assertSame($documents, $response['result']['structuredContent']);
        self::assertSame($documents, \json_decode($response['result']['content'][0]['text'], true, 512, JSON_THROW_ON_ERROR));
    }

    public function testStructuredOnlyToolResultsIncludeAnEmptyContentArray(): void
    {
        $result = $this->call(Content::structured(['count' => 0]))['result'];
        self::assertSame('complete', $result['resultType']);
        self::assertSame([], $result['content']);
        self::assertSame(['count' => 0], $result['structuredContent']);
    }

    public function testEmptyStructuredContentRemainsAJsonObject(): void
    {
        $response = CallMethod::handle(new CallRequest(1, 'test', []), Content::structured([]));
        self::assertInstanceOf(\stdClass::class, \json_decode($response)->result->structuredContent);
    }

    public function testTextAndEmptyResultsHaveTheRequiredEnvelope(): void
    {
        foreach ([Content::text('Done'), new Content()] as $content) {
            $result = $this->call($content)['result'];
            self::assertSame('complete', $result['resultType']);
            self::assertIsArray($result['content']);
        }
    }

    private function call(Content $content): array
    {
        return \json_decode(CallMethod::handle(new CallRequest('call-1', 'test', []), $content), true, 512, JSON_THROW_ON_ERROR);
    }
}
