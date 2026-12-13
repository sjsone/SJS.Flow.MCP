<?php

declare(strict_types=1);

namespace SJS\Flow\MCP\Tests\Unit;

use Neos\Flow\Configuration\ConfigurationManager;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\ObjectManagement\ObjectManager;
use Neos\Flow\Security\Account;
use Neos\Flow\Security\Authorization\Privilege\Method\MethodPrivilegeSubject;
use Neos\Flow\Security\Authorization\Privilege\PrivilegeInterface;
use Neos\Flow\Security\Authorization\Privilege\PrivilegeTarget;
use Neos\Flow\Security\Authorization\PrivilegeManager;
use Neos\Flow\Security\Context;
use Neos\Flow\Security\Exception\InvalidPolicyException;
use Neos\Flow\Security\Exception\InvalidPrivilegeTypeException;
use Neos\Flow\Security\Policy\PolicyService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SJS\Flow\MCP\Domain\Connection\Connection;
use SJS\Flow\MCP\Domain\Connection\ServerContext;
use SJS\Flow\MCP\Domain\MCP\Tool;
use SJS\Flow\MCP\Domain\Server\Server;
use SJS\Flow\MCP\Domain\Server\Server\Configuration;
use SJS\Flow\MCP\Domain\Server\Server\Configuration\FeatureSet;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\FeatureSet\OptionDefinedFeatureSet;
use SJS\Flow\MCP\JsonSchema\ObjectSchema;
use SJS\Flow\MCP\Security\Authorization\Privilege\ToolPrivilege;
use SJS\Flow\MCP\Security\Authorization\Privilege\ToolPrivilegeSubject;
use SJS\Flow\MCP\Security\Authorization\ToolAuthorizationService;
use Symfony\Component\Yaml\Yaml;

final class ToolAuthorizationTest extends TestCase
{
    private PolicyService $policyService;
    private ToolAuthorizationService $authorization;

    protected function setUp(): void
    {
        $policy = Yaml::parseFile(__DIR__ . '/../../Configuration/Policy.yaml');
        // The MCP controller method privilege needs Flow's compiled AOP cache;
        // tool privileges can be evaluated directly with the real policy service.
        unset($policy['privilegeTargets']['Neos\Flow\Security\Authorization\Privilege\Method\MethodPrivilege']);
        $policy['roles']['Neos.Flow:Everybody']['privileges'] = array_values(array_filter(
            $policy['roles']['Neos.Flow:Everybody']['privileges'],
            fn(array $privilege): bool => $privilege['privilegeTarget'] !== 'SJS.Flow.MCP:MCPEntryPoint',
        ));
        $policy['roles']['Neos.Flow:AuthenticatedUser'] = [];
        $policy['privilegeTargets'][ToolPrivilege::class]['Test:Read'] = ['matcher' => '^content_find_nodes$'];
        $policy['privilegeTargets'][ToolPrivilege::class]['Test:DenyDelete'] = ['matcher' => '^content_delete_.*$'];
        $policy['roles']['Test:Reader'] = ['privileges' => [
            ['privilegeTarget' => 'Test:Read', 'permission' => 'GRANT'],
        ]];
        $policy['roles']['Test:InheritedReader'] = ['parentRoles' => ['Test:Reader']];
        $policy['roles']['Test:Restricted'] = ['parentRoles' => ['SJS.Flow.MCP:ToolUser'], 'privileges' => [
            ['privilegeTarget' => 'Test:DenyDelete', 'permission' => 'DENY'],
        ]];
        $configuration = $this->createMock(ConfigurationManager::class);
        $configuration->method('getConfiguration')->willReturn($policy);
        $objects = $this->createMock(ObjectManager::class);
        $this->policyService = new PolicyService();
        $this->policyService->injectConfigurationManager($configuration);
        $this->policyService->injectObjectManager($objects);
        $context = $this->createMock(Context::class);
        $context->expects(self::never())->method('getRoles');
        $this->authorization = new ToolAuthorizationService(new PrivilegeManager($objects, $context), $this->policyService);
    }

    public function testDefaultPolicyDeniesToolsWithoutAnExplicitGrant(): void
    {
        self::assertFalse($this->authorization->isGranted($this->subject('content_find_nodes'), $this->account()));
        self::assertFalse($this->authorization->isGranted($this->subject('uncovered_tool'), $this->account('Test:Reader')));
    }

    public function testGrantsAndInheritedRolesAreEvaluatedForTheConnectionAccount(): void
    {
        foreach (['Test:Reader', 'Test:InheritedReader', 'SJS.Flow.MCP:ToolUser'] as $role) {
            self::assertTrue($this->authorization->isGranted($this->subject('content_find_nodes'), $this->account($role)));
        }
        // Decisions must not be cached across bearer accounts, even for the same tool.
        self::assertFalse($this->authorization->isGranted($this->subject('content_find_nodes'), $this->account()));
    }

    public function testExplicitDenyOverridesAnInheritedBroadGrant(): void
    {
        $account = $this->account('Test:Restricted');
        self::assertTrue($this->authorization->isGranted($this->subject('content_find_nodes'), $account));
        self::assertFalse($this->authorization->isGranted($this->subject('content_delete_node'), $account));
    }

    public function testRegexUsesTheFullExposedNameAndSupportsOrdinaryDelimiters(): void
    {
        $privilege = $this->privilege('^content_(find|list)_nodes$');
        self::assertTrue($privilege->matchesSubject($this->subject('content_find_nodes')));
        self::assertTrue($privilege->matchesSubject($this->subject('content_list_nodes')));
        self::assertFalse($privilege->matchesSubject($this->subject('find_nodes')));
        self::assertFalse($privilege->matchesSubject($this->subject('content_find_nodes_extra')));
        self::assertFalse($privilege->matchesSubject($this->subject('CONTENT_find_nodes')));
        self::assertTrue($this->privilege('^tool[/#~]name$')->matchesSubject($this->subject('tool~name')));
    }

    public function testInvalidRegexFailsClosedAsAPolicyError(): void
    {
        $this->expectException(InvalidPolicyException::class);
        $this->privilege('[')->matchesSubject($this->subject('content_find_nodes'));
    }

    public function testWrongSubjectTypeIsRejected(): void
    {
        $this->expectException(InvalidPrivilegeTypeException::class);
        $this->privilege('.*')->matchesSubject($this->createMock(MethodPrivilegeSubject::class));
    }

    public function testListingFiltersToolsAndDoesNotExecuteThem(): void
    {
        $featureSet = $this->createMock(FeatureSetInterface::class);
        $featureSet->method('toolsList')->willReturn([
            $this->tool('find_nodes'),
            $this->tool('delete_node'),
        ]);
        $featureSet->expects(self::never())->method('toolsCall');
        $result = $this->rpc('tools/list', [], $featureSet, $this->account('Test:Reader'))['result'];
        self::assertSame(['content_find_nodes'], array_column($result['tools'], 'name'));
        self::assertSame(0, $result['ttlMs']);
        self::assertSame('private', $result['cacheScope']);
        self::assertSame([], $this->rpc('tools/list', [], $featureSet, $this->account())['result']['tools']);
    }

    public function testDirectDeniedCallNeverReachesTheFeatureSet(): void
    {
        $featureSet = $this->createMock(FeatureSetInterface::class);
        $featureSet->method('hasTool')->with('content_delete_node')->willReturn(true);
        $featureSet->expects(self::never())->method('toolsCall');
        $response = $this->rpc('tools/call', ['name' => 'content_delete_node', 'arguments' => []], $featureSet, $this->account('Test:Restricted'));
        self::assertSame(['code' => -32001, 'message' => 'Tool access denied'], $response['error']);
    }

    public function testAllowedCallPassesArgumentsThroughWithoutListingFirst(): void
    {
        $featureSet = $this->createMock(FeatureSetInterface::class);
        $featureSet->expects(self::never())->method('toolsList');
        $featureSet->method('hasTool')->with('content_find_nodes')->willReturn(true);
        $featureSet->expects(self::once())->method('toolsCall')->with('content_find_nodes', ['term' => 'hello'])->willReturn(Tool\Content::text('found'));
        $response = $this->rpc('tools/call', ['name' => 'content_find_nodes', 'arguments' => ['term' => 'hello']], $featureSet, $this->account('Test:Reader'));
        self::assertSame('found', $response['result']['content'][0]['text']);
    }

    public function testUnknownToolKeepsTheExistingInvalidParamsResponse(): void
    {
        $featureSet = $this->createMock(FeatureSetInterface::class);
        $featureSet->expects(self::never())->method('toolsCall');
        $response = $this->rpc('tools/call', ['name' => 'missing', 'arguments' => []], $featureSet, $this->account());
        self::assertSame(-32602, $response['error']['code']);
    }

    public function testOptionDefinedToolsAreFilteredAndProtectedBeforeCallbackExecution(): void
    {
        $featureSet = new OptionDefinedFeatureSet();
        $featureSet->setOptions(['tools' => ['ping' => [
            'callback' => 'TestCallback::ping',
            'inputSchema' => ['type' => 'object', 'properties' => []],
        ]]]);
        $featureSet->initialize();
        $tool = array_values($featureSet->toolsList())[0];
        $objects = $this->createMock(ObjectManager::class);
        $objects->expects(self::once())->method('get')->with('TestCallback')->willReturn(new class {
            public function ping(ServerContext $context, array $input): string
            {
                return 'pong';
            }
        });
        self::assertSame([], $this->rpc('tools/list', [], $featureSet, $this->account())['result']['tools']);
        $params = ['name' => $tool->nameWithPrefix(), 'arguments' => []];
        self::assertSame(-32001, $this->rpc('tools/call', $params, $featureSet, $this->account())['error']['code']);
        $response = $this->rpc('tools/call', $params, $featureSet, $this->account('SJS.Flow.MCP:ToolUser'), function () use ($featureSet, $objects): void {
            foreach ($featureSet->toolsList() as $tool) {
                (new \ReflectionProperty($tool, 'objectManager'))->setValue($tool, $objects);
            }
        });
        self::assertSame('pong', $response['result']['content'][0]['text']);
    }

    private function privilege(string $matcher): ToolPrivilege
    {
        return new ToolPrivilege(new PrivilegeTarget('Test:Tool', ToolPrivilege::class, $matcher), $matcher, PrivilegeInterface::GRANT, []);
    }

    private function subject(string $name): ToolPrivilegeSubject
    {
        return new ToolPrivilegeSubject($name, 'test', 'content');
    }

    private function account(string ...$roles): Account
    {
        $account = $this->createMock(Account::class);
        $account->method('getRoles')->willReturn(array_map(fn(string $role) => $this->policyService->getRole($role), $roles));
        return $account;
    }

    private function tool(string $name): Tool
    {
        $tool = new class($name, '', new ObjectSchema()) extends Tool {
            public function run(ServerContext $serverContext, array $input): Tool\Content
            {
                throw new \LogicException('Listing must not run tools.');
            }
        };
        $tool->prefix = 'content';
        return $tool;
    }

    private function rpc(string $method, array $params, FeatureSetInterface $featureSet, Account $account, ?\Closure $beforeRequest = null): array
    {
        $request = $this->createMock(ActionRequest::class);
        $request->method('getArguments')->willReturn(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
        $context = new ServerContext(new Connection('test', $account, ''), $request);
        $objects = $this->createMock(ObjectManager::class);
        $objects->method('get')->willReturn($featureSet);
        $configuration = new Configuration([], [new FeatureSet('content', get_class($featureSet), $featureSet->getOptions())]);
        $server = new Server('test', $configuration, $context, $objects, new NullLogger(), $this->authorization);
        $beforeRequest?->__invoke();
        return json_decode($server->handleRequest(), true, 512, JSON_THROW_ON_ERROR);
    }
}
