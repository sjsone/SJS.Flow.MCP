<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Domain\Server;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Log\Utility\LogEnvironment;
use Neos\Flow\ObjectManagement\ObjectManager;
use Psr\Log\LoggerInterface;
use SJS\Flow\MCP\Domain\Client\Request;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Completion;
use SJS\Flow\MCP\Domain\Server\Method;
use SJS\Flow\MCP\Domain\Server\Server\Configuration;
use SJS\Flow\MCP\Extension\ExtensionInterface;
use SJS\Flow\MCP\Extension\SupportedExtension;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\FeatureSet\SkillsFeatureSetInterface;
use SJS\Flow\MCP\Security\Authorization\Privilege\ToolPrivilegeSubject;
use SJS\Flow\MCP\Security\Authorization\ToolAuthorizationService;
use SJS\Flow\MCP\Transport\JsonRPC;
use SJS\Flow\MCP\Transport\JsonRPC\ErrorCode;
use SJS\Flow\MCP\Transport\JsonRPC\Response;

#[Flow\Proxy(false)]
class Server
{
    /**
     * @var array<FeatureSetInterface>
     */
    protected array $featureSets = [];

    /** @var array<string, \stdClass> */
    protected array $extensions = [];

    public function __construct(
        public readonly string $name,
        public readonly Configuration $configuration,
        public readonly ServerContext $serverContext,
        protected ObjectManager $objectManager,
        protected LoggerInterface $logger,
        protected ToolAuthorizationService $toolAuthorizationService,
    ) {
        $this->initializeFeatureSets();
        $this->initializeExtensions();
    }

    protected function initializeExtensions(): void
    {
        $enabledExtensions = $this->configuration->capabilities['extensions'] ?? [];
        if (!\is_array($enabledExtensions)) {
            throw new \InvalidArgumentException('capabilities.extensions must be a map of extension identifiers');
        }
        foreach ($enabledExtensions as $type => $settings) {
            if (!\is_string($type) || (!\is_array($settings) && !$settings instanceof \stdClass)) {
                throw new \InvalidArgumentException('Extension opt-ins must map extension identifiers to settings objects');
            }
        }
        foreach ($this->featureSets as $featureSet) {
            if (!$featureSet instanceof ExtensionInterface) {
                continue;
            }
            $type = $featureSet->getExtensionType()->value;
            if (!\array_key_exists($type, $enabledExtensions)) {
                continue;
            }
            $settings = (object) $featureSet->getExtensionSettings();
            if (isset($this->extensions[$type]) && (array) $this->extensions[$type] !== (array) $settings) {
                throw new \LogicException("Conflicting settings for extension: $type");
            }
            $this->extensions[$type] = $settings;
        }
    }

    protected function initializeFeatureSets(): void
    {
        $featureSetsConfiguration = $this->configuration->featureSets;

        foreach ($featureSetsConfiguration as $featureSetConfiguration) {
            $featureSet = $this->objectManager->get($featureSetConfiguration->implementation);
            if (!($featureSet instanceof FeatureSetInterface)) {
                continue;
            }
            $featureSet->setServerContext($this->serverContext);
            $featureSet->setOptions($featureSetConfiguration->options);
            $featureSet->initialize();
            $this->featureSets[$featureSetConfiguration->name] = $featureSet;
        }
    }

    public function handleRequest(): string
    {
        try {
            $rpcRequest = $this->getRpcRequest();
        } catch (\InvalidArgumentException $exception) {
            $id = $this->serverContext->request->getArguments()['id'] ?? null;
            if (!\is_int($id)) {
                throw $exception;
            }
            return (new Response($id))->error($exception->getMessage(), ErrorCode::INVALID_PARAMS);
        }
        try {
            return $this->matchAndHandleRpcRequest($rpcRequest);
        } catch (\Throwable $th) {
            return $this->handleCaughtThrowable($th, $rpcRequest);
        }
    }

    protected function getRpcRequest(): JsonRPC\Request
    {
        /** @var array<string,mixed> */
        $rpcRequestData = $this->serverContext->request->getArguments();

        $rpcRequestJson = \json_encode($rpcRequestData, JSON_PRETTY_PRINT);
        $this->logger->debug("Request: {$rpcRequestJson}", LogEnvironment::fromMethodName(__METHOD__));

        return JsonRPC\Request::fromArray($rpcRequestData);
    }

    protected function matchAndHandleRpcRequest(JsonRPC\Request $rpcRequest): string
    {
        $response = "";
        $response = match ($rpcRequest->method) {
            Request\DiscoverRequest::Method => $this->handleDiscover(Request\DiscoverRequest::fromJsonRPCRequest($rpcRequest)),
                // @deprecated since MCP 2026-07-28: initialize handshake retired — use _meta + server/discover
            Request\InitializeRequest::Method => $this->handleInitialize(Request\InitializeRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Resources\ListRequest::Method => $this->handleResourcesList(Request\Resources\ListRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Resources\Templates\ListRequest::Method => $this->handleResourcesTemplatesList(Request\Resources\Templates\ListRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Resources\ReadRequest::Method => $this->handleResourcesRead(Request\Resources\ReadRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Skills\ListRequest::Method => $this->handleSkillsList(Request\Skills\ListRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Skills\GetRequest::Method => $this->handleSkillsGet(Request\Skills\GetRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Tools\ListRequest::Method => $this->handleToolsList(Request\Tools\ListRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Tools\CallRequest::Method => $this->handleToolsCall(Request\Tools\CallRequest::fromJsonRPCRequest($rpcRequest)),
            Request\Completion\CompleteRequest::Method => $this->handleCompletionComplete(Request\Completion\CompleteRequest::fromJsonRPCRequest($rpcRequest)),
                // @deprecated since MCP 2026-07-28: notifications/initialized retired — no replacement needed (stateless protocol)
            Request\Notifications\Initialized::Method => $this->handleNotification(),
            Request\Notifications\CancelledRequest::Method => $this->handleNotification(),
            default => throw new \Exception("Unknown request method: {$rpcRequest->method}")
        };

        $this->logger->debug("Response: {$response}", LogEnvironment::fromMethodName(__METHOD__));

        return $response;
    }

    protected function handleCaughtThrowable(\Throwable $throwable, JsonRPC\Request $rpcRequest): string
    {
        $this->logger->critical("Caught error: " . $throwable->getMessage());

        $id = $rpcRequest->id;
        if ($id === null) {
            throw new \InvalidArgumentException("id in request is null");
        }

        $code = $throwable instanceof \InvalidArgumentException ? ErrorCode::INVALID_PARAMS : ErrorCode::INTERNAL_ERROR;
        $response = (new Response($id))->error($throwable->getMessage(), $code);
        return $response;
    }

    /**
     * Handle the server/discover RPC (MCP 2026-07-28).
     *
     * Stateless capability discovery — the replacement for the deprecated
     * initialize handshake. Clients call this to learn server capabilities
     * without needing a prior session setup.
     */
    protected function handleDiscover(Request\DiscoverRequest $discoverRequest): string
    {
        return Method\DiscoverMethod::handle($discoverRequest, $this->getCapabilities());
    }

    /** @return array<string, mixed> */
    protected function getCapabilities(): array
    {
        $capabilities = array_replace([
            'resources' => ['listChanged' => false, 'subscribe' => false],
            'completions' => (object) [],
            'tools' => (object) [],
        ], $this->configuration->capabilities);
        unset($capabilities['extensions']);
        if ($this->extensions !== []) {
            $capabilities['extensions'] = $this->extensions;
        }
        return $capabilities;
    }

    protected function isExtensionEnabled(SupportedExtension $type): bool
    {
        return isset($this->extensions[$type->value]);
    }

    protected function handleSkillsList(Request\Skills\ListRequest $request): string
    {
        if (!$this->isExtensionEnabled(SupportedExtension::SKILLS)) {
            return (new Response($request->id))->error('Skills extension is not enabled', ErrorCode::METHOD_NOT_FOUND);
        }
        $skills = [];
        foreach ($this->featureSets as $featureSet) {
            if (!$featureSet instanceof SkillsFeatureSetInterface) {
                continue;
            }
            foreach ($featureSet->skillsList() as $skill) {
                if (isset($skills[$skill->uri])) {
                    throw new \LogicException('Multiple feature sets serve skill URI: ' . $skill->uri);
                }
                $skills[$skill->uri] = $skill;
            }
        }
        return Method\Skills\ListMethod::handle($request, array_values($skills));
    }

    protected function handleSkillsGet(Request\Skills\GetRequest $request): string
    {
        if (!$this->isExtensionEnabled(SupportedExtension::SKILLS)) {
            return (new Response($request->id))->error('Skills extension is not enabled', ErrorCode::METHOD_NOT_FOUND);
        }
        $skill = null;
        foreach ($this->featureSets as $featureSet) {
            if (!$featureSet instanceof SkillsFeatureSetInterface) {
                continue;
            }
            $candidate = $featureSet->skillsGet($request->uri);
            if ($candidate !== null) {
                if ($skill !== null) {
                    throw new \LogicException('Multiple feature sets serve skill URI: ' . $request->uri);
                }
                $skill = $candidate;
            }
        }
        return Method\Skills\GetMethod::handle($request, $skill);
    }

    /**
     * Handle the initialize RPC.
     *
     * @deprecated since MCP 2026-07-28: the initialize/initialized handshake
     *             is retired. Use _meta on each request + optional
     *             server/discover instead.
     * @see handleDiscover()
     */
    protected function handleInitialize(Request\InitializeRequest $initializeRequest): string
    {
        return Method\InitializeMethod::handle($initializeRequest);
    }

    protected function handleResourcesList(Request\Resources\ListRequest $resourcesListRequest): string
    {
        $resources = [];

        foreach ($this->featureSets as $featureSet) {
            $resources = [...$resources, ...$featureSet->resourcesList($resourcesListRequest->cursor)];
        }

        return Method\Resources\ListMethod::handle($resourcesListRequest, $resources, null);
    }

    protected function handleResourcesTemplatesList(Request\Resources\Templates\ListRequest $resourcesTemplatesListRequest): string
    {
        $templates = [];

        foreach ($this->featureSets as $featureSet) {
            $templates = [...$templates, ...$featureSet->resourcesTemplatesList()];
        }

        return Method\Resources\Templates\ListMethod::handle($resourcesTemplatesListRequest, $templates);
    }

    protected function handleCompletionComplete(Request\Completion\CompleteRequest $completionCompleteRequest): string
    {
        $completion = new Completion(
            [],
            0,
            false
        );

        foreach ($this->featureSets as $featureSet) {
            $featureSetCompletion = $featureSet->completionComplete($completionCompleteRequest->argument, $completionCompleteRequest->ref);
            if ($featureSetCompletion) {
                $completion = $featureSetCompletion;
                break;
            }
        }

        return Method\Completion\CompleteMethod::handle($completionCompleteRequest, $completion);
    }

    protected function handleResourcesRead(Request\Resources\ReadRequest $resourcesReadRequest): string
    {
        $resources = [];
        foreach ($this->featureSets as $featureSet) {
            $resources = [...$resources, ...$featureSet->resourcesRead($resourcesReadRequest->uri)];
        }

        if ($resources === []) {
            return (new Response($resourcesReadRequest->id))->error('Unknown resource: ' . $resourcesReadRequest->uri, ErrorCode::INVALID_PARAMS);
        }
        return Method\Resources\ReadMethod::handle($resourcesReadRequest, $resources, 0, 'private');
    }

    protected function handleToolsList(Request\Tools\ListRequest $toolsListRequest): string
    {
        $tools = [];
        foreach ($this->featureSets as $featureSetName => $featureSet) {
            foreach ($featureSet->toolsList() as $tool) {
                if ($this->isToolGranted($tool->nameWithPrefix(), (string) $featureSetName)) {
                    $tools[] = $tool;
                }
            }
        }

        return Method\Tools\ListMethod::handle($toolsListRequest, $tools, null, 0, 'private');
    }

    protected function handleToolsCall(Request\Tools\CallRequest $toolsCallRequest): string
    {
        foreach ($this->featureSets as $featureSetName => $featureSet) {
            if (!$featureSet->hasTool($toolsCallRequest->name)) {
                continue;
            }

            if (!$this->isToolGranted($toolsCallRequest->name, (string) $featureSetName)) {
                return (new Response($toolsCallRequest->id))->error('Tool access denied', ErrorCode::ACCESS_DENIED);
            }

            $requestArguments = $toolsCallRequest->arguments;

            $content = $featureSet->toolsCall($toolsCallRequest->name, $requestArguments);
            return Method\Tools\CallMethod::handle($toolsCallRequest, $content);
        }

        $response = new Response($toolsCallRequest->id);
        return $response->error("Unknown tool: {$toolsCallRequest->name}", ErrorCode::INVALID_PARAMS);
    }

    protected function handleNotification(): string
    {
        return "";
    }

    protected function isToolGranted(string $toolName, string $featureSetName): bool
    {
        return $this->toolAuthorizationService->isGranted(
            new ToolPrivilegeSubject($toolName, $this->name, $featureSetName),
            $this->serverContext->connection->account,
        );
    }
}
