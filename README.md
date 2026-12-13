# SJS.Flow.MCP

Model Context Protocol (MCP) server foundation for Neos Flow 8/9, with extensible FeatureSets for tools, resources and completions.

## Quick Start

### Using Neos

> [!NOTE]
> For Neos CMS, go to **[SJS.Neos.MCP](https://github.com/sjsone/SJS.Neos.MCP)**.
>
> It builds on this package and adds persistent connections and backend modules for managing access tokens.

### Using Flow directly

Install `composer require sjs/flow-mcp`, implement `SJS\Flow\MCP\Domain\Connection\ConnectionProviderInterface` to resolve bearer tokens to accounts and register your FeatureSets in `Configuration/Settings.Server.yaml`:

```yaml
SJS:
  Flow:
    MCP:
      server:
        mcp:
          featureSets:
            example: \Vendor\Site\MCP\ExampleFeatureSet
```

The default endpoint is `/mcp`; named servers use `/mcp/{serverName}`.
The base package ships without application tools or a connection provider.
See the [FeatureSet guide](Documentation/FeatureSetGuide.md) for implementing tools and resources or [SJS.Neos.MCP.OAuth](https://github.com/sjsone/SJS.Neos.MCP.OAuth) for OAuth integration with Neos.
