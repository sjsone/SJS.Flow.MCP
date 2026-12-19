<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\FeatureSet;

use Deprecated;
use Neos\Flow\ObjectManagement\ObjectManager;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Client\Request\Completion\CompleteRequest\Argument;
use SJS\Flow\MCP\Domain\Client\Request\Completion\CompleteRequest\Ref;
use Neos\Flow\Annotations as Flow;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Completion;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\MCP\Tool\Content;
use SJS\Flow\MCP\Domain\MCP\ToolConstructor;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\JsonSchema\AbstractSchema;
use SJS\Flow\MCP\JsonSchema\StringSchema;

#[Flow\Scope("prototype")]
abstract class AbstractFeatureSet implements FeatureSetInterface
{
    #[Flow\Inject(lazy: false)]
    protected ObjectManager $objectManager;

    #[Flow\Inject(name: "SJS.Flow.MCP:MCPLogger", lazy: false)]
    protected LoggerInterface $logger;

    protected ServerContext $serverContext;

    protected ?string $toolCallPrefix = null;

    protected bool $useToolCallPrefix = true;

    /**
     * @var array<string, mixed>
     */
    protected array $options = [];

    /**
     * @var array<Tool>
     */
    protected array $tools = [];

    /**
     * @template T of Tool
     * @param class-string<T> $tool
     * @return T instance of `$tool`
     */
    public function addToolAndReturnNewInstance(string $tool): Tool
    {
        if (!is_subclass_of($tool, ToolConstructor::class)) {
            throw new \Exception("Provided Tool Class '{$tool}' is not an instance of ToolConstructor");
        }

        $toolInstance = $this->objectManager->get($tool, $this);
        if (!($toolInstance instanceof Tool)) {
            throw new \Exception("Provided Tool Class '{$tool}' is not an instance of Tool");
        }

        $this->logger->debug("Added Tool: {$toolInstance->name}");

        $toolInstance->prefix = $this->generateToolCallPrefix();
        $toolInstance->initialize($this->serverContext);

        $this->tools[$toolInstance->nameWithPrefix()] = $toolInstance;

        return $toolInstance;
    }

    /**
     * @deprecated use `addToolAndReturnNewInstance` instead
     * @template T of Tool
     * @param class-string<T> $tool
     * @return T instance of `$tool`
     */
    public function addTool(string $tool): Tool
    {
        return $this->addToolAndReturnNewInstance($tool);
    }

    public function setServerContext(ServerContext $serverContext): void
    {
        $this->serverContext = $serverContext;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): void
    {
        $this->options = $options;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    abstract public function initialize(): void;

    /**
     * @return array<\SJS\Flow\MCP\Domain\MCP\Resource>
     */
    public function resourcesList(?string $cursor = null): array
    {
        return [];
    }

    /**
     * @return array<mixed>
     */
    public function resourcesTemplatesList(): array
    {
        return [];
    }

    public function completionComplete(Argument $argument, Ref $ref): ?Completion
    {
        return null;
    }

    /**
     * @return array<\SJS\Flow\MCP\Domain\MCP\Resource>
     */
    public function resourcesRead(string $uri): array
    {
        return [];
    }

    public function toolsList(): array
    {
        return \array_filter($this->tools, static fn(Tool $tool): bool => $tool->isAvailable());
    }

    public function hasTool(string $toolName): bool
    {
        return isset($this->tools[$toolName]) && $this->tools[$toolName]->isAvailable();
    }

    /**
     * @param array<string,mixed> $arguments
     */
    public function toolsCall(string $toolName, array $arguments): Content
    {
        if (!\array_key_exists($toolName, $this->tools)) {
            throw new \Error("Unknown Tool: $toolName");
        }

        $tool = $this->tools[$toolName];

        try {
            $this->validatedArgumentsForTool(
                tool: $tool,
                arguments: $arguments,
            );
            return $tool->run($this->serverContext, $arguments);
        } catch (\InvalidArgumentException $e) {
            return Content::text($e->getMessage());
        }
    }

    /**
     * @param array<string,mixed> $arguments
     */
    protected function validatedArgumentsForTool(Tool $tool, array $arguments): void
    {
        $this->validateArgumentChoices($tool->inputSchema, $arguments);
        if ($tool->inputSchema instanceof ObjectSchema) {
            $requiredKeys = \array_keys($tool->inputSchema->getRequiredProperties());
            foreach ($requiredKeys as $requiredKey) {
                if (!\array_key_exists($requiredKey, $arguments)) {
                    throw new \InvalidArgumentException("Missing required argument: '$requiredKey'");
                }

                if ($arguments[$requiredKey] === null) {
                    throw new \InvalidArgumentException("Required argument is null: '$requiredKey'");
                }
            }
        }
    }

    private function validateArgumentChoices(AbstractSchema $schema, mixed $value, string $path = ''): void
    {
        if ($schema instanceof StringSchema && $schema->getEnum() !== null && !\in_array($value, $schema->getEnum(), true)) {
            throw new \InvalidArgumentException("Invalid value for '$path'. Choose one of the values advertised by tools/list.");
        }
        if ($schema instanceof ObjectSchema && \is_array($value)) {
            foreach ($schema->getProperties() as $name => $property) {
                if (\array_key_exists($name, $value)) {
                    $this->validateArgumentChoices($property, $value[$name], $path === '' ? $name : "$path.$name");
                }
            }
        }
    }

    /**
     * Execute a closure and catch exceptions, returning their
     * message as a text Content. Use in FeatureSets that wrap CR operations.
     */
    protected function catchCRExceptions(\Closure $fn): Content
    {
        try {
            /** @var Content $result */
            $result = $fn();
            return $result;

        } catch (\Exception $e) {
            $this->logger->error('CR operation failed', ['exception' => $e]);
            return Content::text($e->getMessage());
        }
    }

    protected function generateToolCallPrefix(): ?string
    {
        if ($this->useToolCallPrefix === false) {
            return null;
        }

        if ($this->toolCallPrefix === null) {
            $fqcnParts = \explode("\\", \get_class($this));

            $featureSetName = \str_replace("FeatureSet", "", end($fqcnParts));

            $featureSetNameParts = preg_split('/(?=[A-Z])/', $featureSetName);
            if ($featureSetNameParts === false) {
                throw new \Exception("Could not generate tool call prefix.\nUnable to split featureSetName.");
            }
            $featureSetNameParts = \array_filter($featureSetNameParts, fn($p) => !empty($p));
            $featureSetNameParts = \array_map("strtolower", $featureSetNameParts);

            $this->toolCallPrefix = \implode("_", $featureSetNameParts);
        }

        return $this->toolCallPrefix;
    }
}
