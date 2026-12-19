<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\ObjectManagement\ObjectManager;
use Neos\Flow\Security\Account;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SJS\Flow\MCP\Domain\Connection\Connection;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\FeatureSet\AbstractFeatureSet;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

final class ToolArgumentChoicesTest extends TestCase
{
    public function testChoicesAreRebuiltForEachAccountAndEnforcedBeforeExecution(): void
    {
        $featureSet = new class extends AbstractFeatureSet {
            protected bool $useToolCallPrefix = false;
            public function initialize(): void
            {
                $this->addTool(ContextChoiceTool::class);
            }
        };
        $manager = $this->createMock(ObjectManager::class);
        $manager->method('get')->willReturnCallback(static fn($class, $owner): Tool => new ContextChoiceTool($owner));
        foreach (['objectManager' => $manager, 'logger' => new NullLogger()] as $property => $value) {
            (new \ReflectionProperty(AbstractFeatureSet::class, $property))->setValue($featureSet, $value);
        }
        foreach (['alice', 'none', 'bob'] as $name) {
            $account = new Account();
            $account->setAccountIdentifier($name);
            $context = new ServerContext(new Connection('test', $account, ''), $this->createMock(ActionRequest::class));
            $featureSet->setServerContext($context);
            $featureSet->initialize();
            $tools = $featureSet->toolsList();
            if ($name === 'none') {
                self::assertSame([], $tools);
                self::assertFalse($featureSet->hasTool('choice'));
                continue;
            }
            $tool = $tools['choice'];
            $schema = \json_decode(\json_encode($tool, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)['inputSchema'];
            self::assertSame(['workspace-' . $name], $schema['properties']['workspace']['enum']);
            self::assertSame(['workspace'], $schema['required']);
            $featureSet->toolsCall('choice', ['workspace' => 'someone-else']);
            self::assertFalse($tool->ran);
            $featureSet->toolsCall('choice', ['workspace' => 'workspace-' . $name]);
            self::assertTrue($tool->ran);
        }
    }

    public function testNoChoicesProduceAValidImpossibleSchemaAndDisableTheRequiredTool(): void
    {
        $property = (new StringSchema(default: 'old'))->required();
        $property->setEnum([]);
        $tool = new class($property) extends Tool {
            public function __construct(StringSchema $property)
            {
                parent::__construct('empty', 'test', new ObjectSchema(properties: ['workspace' => $property]));
            }
            public function run(ServerContext $context, array $input): Content
            {
                throw new \LogicException('Unreachable');
            }
        };
        $schema = \json_decode(\json_encode($tool->inputSchema, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($tool->isAvailable());
        self::assertArrayHasKey('not', $schema['properties']['workspace']);
        self::assertArrayNotHasKey('enum', $schema['properties']['workspace']);
        self::assertArrayNotHasKey('default', $schema['properties']['workspace']);
    }

    public function testChoiceUpdatesRemoveAnInvalidDefaultAndKeepOrderingStable(): void
    {
        $schema = new StringSchema(default: 'old');
        $schema->setEnum(['z', 'a', 'z']);
        self::assertSame(['a', 'z'], $schema->jsonSerialize()['enum']);
        self::assertArrayNotHasKey('default', $schema->jsonSerialize());
    }
}

class ContextChoiceTool extends Tool implements ToolConstructor
{
    public bool $ran = false;

    public function __construct(FeatureSetInterface $featureSet)
    {
        parent::__construct('choice', 'test', new ObjectSchema(properties: ['workspace' => (new StringSchema())->required()]), featureSet: $featureSet);
    }

    public function initialize(ServerContext $context): void
    {
        $name = $context->connection->account->getAccountIdentifier();
        $this->setArgumentEnum('workspace', $name === 'none' ? [] : ['workspace-' . $name]);
    }

    public function run(ServerContext $context, array $input): Content
    {
        $this->ran = true;
        return Content::text('executed');
    }
}
