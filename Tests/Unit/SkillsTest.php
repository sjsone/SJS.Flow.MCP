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
use SJS\Flow\MCP\Domain\MCP\Resource;
use SJS\Flow\MCP\Domain\MCP\Skill;
use SJS\Flow\MCP\Domain\Server\Server;
use SJS\Flow\MCP\Domain\Server\Server\Configuration;
use SJS\Flow\MCP\Domain\Server\Server\Configuration\FeatureSet;
use SJS\Flow\MCP\Extension\ExtensionInterface;
use SJS\Flow\MCP\Extension\SupportedExtension;
use SJS\Flow\MCP\FeatureSet\FeatureSetInterface;
use SJS\Flow\MCP\FeatureSet\SkillsFeatureSetInterface;
use SJS\Flow\MCP\Security\Authorization\ToolAuthorizationService;
use SJS\Flow\MCP\Transport\JsonRPC\Request;

final class SkillsTest extends TestCase
{
    private SkillsFeatureSetInterface $featureSet;
    private string $lastResponse;

    protected function setUp(): void
    {
        $frontmatter = [
            'name' => 'demo',
            'description' => 'Test workflow',
            'license' => 'MIT',
            'metadata' => (object) [],
            'future-field' => ['enabled' => true, 'values' => ['one', 'two']],
        ];
        $contents = [
            'SKILL.md' => "---\nname: demo\ndescription: Test workflow\nlicense: MIT\nmetadata: {}\nfuture-field:\n  enabled: true\n  values: [one, two]\n---\n\nRead references/guide.md.\n",
            'references/guide.md' => "Guide: ä\r\n",
            'empty.txt' => '',
            'zero.txt' => '0',
            'asset.bin' => "\x00\xFF\x80",
        ];
        $manifest = [];
        $resources = [];
        foreach ($contents as $path => $bytes) {
            $uri = 'skill://acme/demo/' . $path;
            $manifest[] = ['uri' => $uri, 'digest' => 'sha256:' . hash('sha256', $bytes), 'size' => strlen($bytes)];
            $resources[$uri] = $path === 'asset.bin'
                ? Resource::createBlobResource($uri, $path, $bytes, mimeType: 'application/octet-stream', size: strlen($bytes))
                : Resource::createTextResource($uri, $path, $bytes, mimeType: 'text/plain', size: strlen($bytes));
        }
        $skill = new Skill('skill://acme/demo/SKILL.md', $frontmatter, $manifest);
        $this->featureSet = $this->createSkillsProvider();
        $this->featureSet->method('skillsList')->willReturn([$skill]);
        $this->featureSet->method('skillsGet')->willReturnCallback(
            fn(string $uri): ?Skill => $uri === $skill->uri ? $skill : null,
        );
        $this->featureSet->method('resourcesRead')->willReturnCallback(
            fn(string $uri): array => isset($resources[$uri]) ? [$resources[$uri]] : [],
        );
    }

    public function testDiscoveryAdvertisesEnabledSkillsOnlyWhenAProviderIsConfigured(): void
    {
        $enabled = $this->rpc('server/discover');
        self::assertSame([], $enabled['result']['capabilities']['extensions'][SupportedExtension::SKILLS->value]);
        self::assertInstanceOf(\stdClass::class, json_decode($this->lastResponse)->result->capabilities->extensions->{SupportedExtension::SKILLS->value});
        self::assertSame('complete', $enabled['result']['resultType']);
        self::assertSame(['2026-07-28'], $enabled['result']['supportedVersions']);
        $disabled = $this->rpc('server/discover', providers: []);
        self::assertArrayNotHasKey('extensions', $disabled['result']['capabilities']);
        self::assertSame(-32601, $this->rpc('skills/list', providers: [])['error']['code']);
    }

    public function testListAndGetPreserveProviderEntriesAndFrontmatter(): void
    {
        $list = $this->rpc('skills/list')['result'];
        self::assertSame('complete', $list['resultType']);
        self::assertSame(0, $list['ttlMs']);
        self::assertSame('private', $list['cacheScope']);
        self::assertCount(1, $list['skills']);
        $entry = $list['skills'][0];
        self::assertSame('skill://acme/demo/SKILL.md', $entry['uri']);
        self::assertSame('MIT', $entry['frontmatter']['license']);
        self::assertSame([], $entry['frontmatter']['metadata']);
        self::assertInstanceOf(\stdClass::class, json_decode($this->lastResponse)->result->skills[0]->frontmatter->metadata);
        self::assertSame(['enabled' => true, 'values' => ['one', 'two']], $entry['frontmatter']['future-field']);
        self::assertCount(5, $entry['resources']);
        self::assertSame($entry, $this->rpc('skills/get', ['uri' => $entry['uri']])['result']['skill']);
        foreach ($entry['resources'] as $resource) {
            $result = $this->rpc('resources/read', ['uri' => $resource['uri']])['result'];
            self::assertSame('complete', $result['resultType']);
            self::assertSame('private', $result['cacheScope']);
            $content = $result['contents'][0];
            $bytes = $content['text'] ?? base64_decode($content['blob'], true);
            self::assertSame($resource['size'], strlen($bytes));
            self::assertSame($resource['digest'], 'sha256:' . hash('sha256', $bytes));
        }
    }

    public function testEmptyAndZeroTextAndBinaryContentSurviveSerialization(): void
    {
        foreach (['empty.txt' => '', 'zero.txt' => '0'] as $file => $expected) {
            $content = $this->rpc('resources/read', ['uri' => 'skill://acme/demo/' . $file])['result']['contents'][0];
            self::assertSame($expected, $content['text']);
            self::assertSame(strlen($expected), $content['size']);
        }
        $content = $this->rpc('resources/read', ['uri' => 'skill://acme/demo/asset.bin'])['result']['contents'][0];
        self::assertArrayNotHasKey('text', $content);
        self::assertSame("\x00\xFF\x80", base64_decode($content['blob'], true));
    }

    public function testUnknownResourceReturnsInvalidParams(): void
    {
        self::assertSame(-32602, $this->rpc('resources/read', ['uri' => 'skill://missing/SKILL.md'])['error']['code']);
    }

    public function testUnknownSkillAndInvalidParametersReturnInvalidParams(): void
    {
        foreach ([['uri' => 'skill://missing/SKILL.md'], ['uri' => 'skill://acme/demo/zero.txt'], ['uri' => 42], []] as $params) {
            self::assertSame(-32602, $this->rpc('skills/get', $params)['error']['code']);
        }
        self::assertSame(-32602, $this->rpc('skills/list', ['cursor' => 42])['error']['code']);
        self::assertSame(-32602, $this->rpc('skills/list', ['_meta' => null])['error']['code']);
        self::assertSame(-32602, $this->rpc('skills/list', ['_meta' => []])['error']['code']);
    }

    public function testNestedAndLegacyRequestMetadataAreParsed(): void
    {
        $request = Request::fromArray(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'skills/list', 'params' => ['_meta' => self::metadata()]]);
        self::assertSame('2026-07-28', $request->meta->clientProtocolVersion);
        self::assertSame('Test', $request->meta->clientInfo['name']);
        self::assertSame([], $request->meta->clientCapabilities);
        $legacy = Request::fromArray(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', '_meta' => ['protocolVersion' => '2026-07-28']]);
        self::assertSame('2026-07-28', $legacy->meta->clientProtocolVersion);
    }

    public function testPaginationMergesProvidersAndKeepsSameNamedSkillsDistinct(): void
    {
        $skills = [];
        for ($i = 0; $i < 53; $i++) {
            $skills[] = new Skill('skill://team-' . $i . '/demo/SKILL.md', ['name' => 'demo', 'description' => 'Demo'], 'dynamic');
        }
        $firstProvider = $this->createSkillsProvider();
        $firstProvider->method('skillsList')->willReturn(array_slice($skills, 0, 30));
        $secondProvider = $this->createSkillsProvider();
        $secondProvider->method('skillsList')->willReturn(array_slice($skills, 30));
        $providers = [$firstProvider, $secondProvider];
        $first = $this->rpc('skills/list', providers: $providers)['result'];
        self::assertCount(50, $first['skills']);
        $second = $this->rpc('skills/list', ['cursor' => $first['nextCursor']], $providers)['result'];
        self::assertCount(3, $second['skills']);
        self::assertArrayNotHasKey('nextCursor', $second);
        self::assertCount(53, array_unique(array_column([...$first['skills'], ...$second['skills']], 'uri')));
        self::assertSame(-32602, $this->rpc('skills/list', ['cursor' => 'invalid'], $providers)['error']['code']);
    }

    public function testUnlistedSkillsCanBeRetrievedWithoutEnumeratingTheCatalog(): void
    {
        $provider = $this->createSkillsProvider();
        $provider->expects(self::never())->method('skillsList');
        $provider->method('skillsGet')->with('skill://hidden/SKILL.md')->willReturn(new Skill(
            'skill://hidden/SKILL.md',
            ['name' => 'hidden', 'description' => 'Unlisted'],
            'dynamic',
        ));
        self::assertSame('dynamic', $this->rpc('skills/get', ['uri' => 'skill://hidden/SKILL.md'], [$provider])['result']['skill']['resources']);
    }

    public function testDuplicateUrisFromProvidersAreReportedAsConfigurationErrors(): void
    {
        $result = $this->rpc('skills/list', providers: [$this->featureSet, $this->featureSet]);
        self::assertSame(-32603, $result['error']['code']);
    }

    public function testProviderRegistrationAloneDoesNotEnableSkills(): void
    {
        $disabled = $this->rpc('server/discover', capabilities: []);
        self::assertArrayNotHasKey('extensions', $disabled['result']['capabilities']);
        self::assertSame(-32601, $this->rpc('skills/list', capabilities: [])['error']['code']);
        self::assertSame(-32601, $this->rpc('skills/get', ['uri' => 'skill://acme/demo/SKILL.md'], capabilities: [])['error']['code']);
    }

    public function testDiscoveryUsesGenericExtensionMetadataAndConfiguredCoreCapabilities(): void
    {
        $provider = $this->createMock(TestExtensionFeatureSetInterface::class);
        $provider->method('getExtensionType')->willReturn(SupportedExtension::SKILLS);
        $provider->method('getExtensionSettings')->willReturn(['directoryRead' => false]);
        $result = $this->rpc('server/discover', providers: [$provider], capabilities: [
            'resources' => ['subscribe' => true],
            'extensions' => [SupportedExtension::SKILLS->value => [], 'com.example/unimplemented' => []],
        ])['result'];
        self::assertSame(['subscribe' => true], $result['capabilities']['resources']);
        self::assertSame([
            SupportedExtension::SKILLS->value => ['directoryRead' => false],
        ], $result['capabilities']['extensions']);
    }

    public function testMultipleProvidersAdvertiseTheirExtensionOnlyOnce(): void
    {
        $result = $this->rpc('server/discover', providers: [$this->featureSet, $this->createSkillsProvider()]);
        self::assertSame([SupportedExtension::SKILLS->value => []], $result['result']['capabilities']['extensions']);
    }

    public function testConflictingExtensionSettingsAreRejected(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Conflicting settings for extension: ' . SupportedExtension::SKILLS->value);
        $this->rpc('server/discover', providers: [$this->featureSet, $this->createSkillsProvider(['revision' => 'different'])]);
    }

    /** @return SkillsFeatureSetInterface&\PHPUnit\Framework\MockObject\MockObject */
    private function createSkillsProvider(array $settings = []): SkillsFeatureSetInterface
    {
        $provider = $this->createMock(SkillsFeatureSetInterface::class);
        $provider->method('getExtensionType')->willReturn(SupportedExtension::SKILLS);
        $provider->method('getExtensionSettings')->willReturn($settings);
        return $provider;
    }

    private static function metadata(): array
    {
        return [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientInfo' => ['name' => 'Test', 'version' => '1'],
            'io.modelcontextprotocol/clientCapabilities' => [],
        ];
    }

    /** Exercises the real Server dispatch and JSON serialization. */
    private function rpc(string $method, array $params = [], ?array $providers = null, ?array $capabilities = null): array
    {
        $providers ??= [$this->featureSet];
        $request = $this->createMock(ActionRequest::class);
        $request->method('getArguments')->willReturn([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => array_replace(['_meta' => self::metadata()], $params),
        ]);
        $context = new ServerContext(new Connection('test', new Account(), ''), $request);
        $manager = $this->createMock(ObjectManager::class);
        $manager->method('get')->willReturnOnConsecutiveCalls(...$providers);
        $featureSets = [];
        foreach ($providers as $index => $provider) {
            $featureSets[] = new FeatureSet((string) $index, get_class($provider), $provider->getOptions());
        }
        $capabilities ??= ['extensions' => [SupportedExtension::SKILLS->value => []]];
        $server = new Server('test', new Configuration($capabilities, $featureSets), $context, $manager, new NullLogger(), $this->createMock(ToolAuthorizationService::class));
        $this->lastResponse = $server->handleRequest();
        return json_decode($this->lastResponse, true, 512, JSON_THROW_ON_ERROR);
    }
}

interface TestExtensionFeatureSetInterface extends FeatureSetInterface, ExtensionInterface
{
}
