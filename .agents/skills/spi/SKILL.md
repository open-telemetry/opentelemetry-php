---
name: spi
description: >-
  How opentelemetry-php discovers and wires components through SPI (the tbachert/spi Composer plugin and
  Nevay\SPI\ServiceLoader). Use when adding, moving, renaming or debugging a component that must be found
  automatically: a declarative-config ComponentProvider, an EnvComponentLoader, an auto-instrumentation, a hook
  manager, a Registry registrar (exporter or transport factory, propagator), a configuration resolver or an env
  source; when editing `extra.spi`, `extra.spi-config` or a `_register.php`; or when a component is "not found",
  "unknown provider" or "not defined for" at runtime.
---

# Wiring components with SPI

Components in this repository are not wired by hand. A package declares "this class provides that service", and the
code that needs the service asks the service loader for every provider. Nothing else connects the two, so a
component that is not declared is silently absent.

## How it works

- [`tbachert/spi`](https://github.com/Nevay/spi) is a Composer plugin. When the autoloader is dumped it reads
  the declarations of every installed package and writes a precompiled map of service to providers.
- `Nevay\SPI\ServiceLoader::load(Service::class)` returns the providers for a service. It is lazy: a provider is
  instantiated when the iteration reaches it.
- A provider needs a public constructor with no arguments. It gets everything else through the method the service
  interface defines.
- The application must allow the plugin (`composer config allow-plugins.tbachert/spi true`). Without it there is no
  map, and only `ServiceLoader::register()` calls made at runtime are seen, such as those of a `_register.php`.
- Providers of dev dependencies are skipped when the autoloader is dumped with `--no-dev`.

## Services

The service is the interface. A provider is registered against its fully qualified name.

| Service interface | Provides | Loaded by |
|---|---|---|
| `OpenTelemetry\API\Configuration\Config\ComponentProvider` | A component for declarative (file) configuration: sampler, processor, exporter, propagator, detector, instrumentation config | `Config\SDK\Configuration` |
| `OpenTelemetry\API\Configuration\ConfigEnv\EnvComponentLoader` | The same kind of component, built from environment variables | `SdkAutoloader` |
| `OpenTelemetry\API\Instrumentation\AutoInstrumentation\Instrumentation` | An auto-instrumentation that installs hooks | `SdkAutoloader::registerInstrumentations()` |
| `OpenTelemetry\API\Instrumentation\AutoInstrumentation\HookManagerInterface` | The mechanism that installs hooks. The first available provider is used | `SdkAutoloader::getHookManager()` |
| `OpenTelemetry\SDK\RegistrarInterface` | Exporter factories, transport factories and propagators for the static `Registry` | `Registry`, on its first lookup |
| `OpenTelemetry\SDK\Common\Configuration\Resolver\ResolverInterface` | A source of configuration values, consulted before the environment and `php.ini` | `CompositeResolver` |
| `OpenTelemetry\Config\SDK\Configuration\Environment\EnvSourceProvider` | A source of variables for `${VAR}` substitution in a config file, such as a `.env` file | `Config\SDK\Configuration` |
| `OpenTelemetry\API\Trace\SpanSuppression\SemanticConventionResolver` | Semantic conventions for span suppression | The `semconv` span suppression strategy |

To add a new extension point, define an interface in the lowest package that can own it (`API` if instrumentation or
other packages implement it), and load it with `ServiceLoader::load()` where it is consumed. Don't add a static
registry or another registration mechanism.

## Which one to implement

Declarative configuration is the preferred way to configure a component. Start with a `ComponentProvider`, and
treat it as the complete, primary interface: every option of the component is a property of its node.

Don't add a new environment variable to make a component configurable. Environment-based configuration is kept
for the variables the spec defines and for what already exists.

- Any new component, or a new option on an existing one: a `ComponentProvider`. This is usually all that is needed.
- Code that hooks functions: an `Instrumentation`, with a `ComponentProvider` for its configuration object.
- An exporter, transport or propagator that the spec's `OTEL_*_EXPORTER`, `OTEL_EXPORTER_OTLP_PROTOCOL` or
  `OTEL_PROPAGATORS` variables must select by name: a `ComponentProvider`, plus a `RegistrarInterface` so that the
  name resolves under environment-based configuration.
- An `EnvComponentLoader` only when the component must also work without a config file and a variable for it
  already exists, in the spec or in a released version. Add it next to the `ComponentProvider`, never instead of
  it. See `Config/SDK/ComponentProvider/Trace/SpanSuppressionStrategySemConv.php` and
  `SDK/ConfigEnv/Trace/SpanSuppressionStrategySemConv.php`.

If a task seems to need a new variable, propose the config-file property instead, and say so in the PR.

## Declare the provider

Prefer `extra.spi-config.autoload-files` with a `_register.php`. The plugin compiles the file's registrations into
the map and removes the file from `autoload.files`, so nothing is included at runtime. If the application has not
allowed the plugin, the file stays in `autoload.files` and registers the providers when Composer includes it. The
component works either way, which a plain `extra.spi` list does not.

1. A `_register.php` in the package root registers every provider the package ships:

   ```php
   <?php

   /**
    * This file must *only* be used to register SPI components, as it
    * will be pruned automatically via the tbachert/spi plugin.
    */

   declare(strict_types=1);

   use Nevay\SPI\ServiceLoader;
   use OpenTelemetry\API\Configuration\Config\ComponentProvider;
   use OpenTelemetry\Contrib\Otlp\Config\SpanExporterOtlpHttp;
   use OpenTelemetry\Contrib\Otlp\Registrar;
   use OpenTelemetry\SDK\RegistrarInterface;

   ServiceLoader::register(RegistrarInterface::class, Registrar::class);
   ServiceLoader::register(ComponentProvider::class, SpanExporterOtlpHttp::class);
   ```

2. The package's `composer.json` lists the file in `autoload.files` and sets `extra.spi-config.autoload-files` to
   `true`:

   ```json
   {
       "require": {
           "tbachert/spi": "^1.0.5"
       },
       "autoload": {
           "files": ["_register.php"]
       },
       "extra": {
           "spi-config": {
               "autoload-files": true
           }
       }
   }
   ```

   `true` means every entry of `autoload.files`, so a file added there later needs no second edit. Prefer it. It
   is only right while every entry does nothing but register providers, because the plugin includes each of them
   at install time to collect the registrations. A package with any other autoload file names its registration
   files instead, as `src/SDK/composer.json` does: `"autoload-files": ["_register.php"]`.

3. The root `composer.json` lists the same file in its own `autoload.files` and `extra.spi-config.autoload-files`,
   with the `src/...` path, because development and CI install the root. The root has other autoload files, so
   its `extra.spi-config.autoload-files` stays a list.

Rules for the file:

- It opens with the docblock shown above, word for word, between `<?php` and `declare(strict_types=1);`. The file
  is dropped from `autoload.files` when the plugin runs, so anything else put in it silently stops running. The
  docblock is what warns the next person. Keep it when editing the file, and add it to a `_register.php` that
  lacks it. opentelemetry-php-contrib uses the same text, for example in `src/Instrumentation/Laravel/_register.php`.
- It contains `ServiceLoader::register()` calls and nothing else. The plugin runs it while dumping the autoloader
  to collect them, so it must have no other effect, and must not call `Registry::register*()` or build anything.
- A package that does not require `tbachert/spi` starts it with a `class_exists(ServiceLoader::class)` guard, as
  `Extension/Propagator/B3/_register.php` does.
- Leave `extra.spi-config.prune-autoload-files` unset. Its default removes the file, which is the point.
- Keep other autoload files, such as `functions.php`, out of `extra.spi-config.autoload-files`. Where a package
  has one, list the registration files by name instead of using `true`.

### Existing `extra.spi` lists

Many providers in this repository are still listed under `extra.spi`, keyed by the service interface, and the root
`composer.json` repeats those lists. They need the plugin to be found at all. Don't add a new list. For a new
provider, use the package's `_register.php`, creating it if the package has none. When adding to a package that
already has an `extra.spi` list for that service, follow the maintainers' lead on whether to extend the list or move
it, and don't declare one provider both ways. A provider used only by tests or examples (`OpenTelemetry\Tests\...`,
`OpenTelemetry\Example\...`) is declared in the root file only.

The map is rebuilt only when the autoloader is dumped. After changing a `_register.php` or `extra.spi`, run
`composer dump-autoload` (`make install` in Docker), or the new provider is not found.

## Component providers

A `ComponentProvider` is identified by two things, and both are read by reflection:

- Its type is the declared return type of `createPlugin()`. Declare the interface the consumer asks for, such as
  `SpanExporterInterface`, not the concrete class, and not `mixed`.
- Its name is the name of the node `getConfig()` returns. That is the key users write in the file.

A second provider with the same type and name fails the parse with `Duplicate component provider registered`.

```php
/**
 * @implements ComponentProvider<SpanProcessorInterface>
 */
final class SpanProcessorBatch implements ComponentProvider
{
    #[\Override]
    public function createPlugin(array $properties, Context $context): SpanProcessorInterface
    {
        return new BatchSpanProcessor(
            exporter: $properties['exporter']->create($context),
            // ...
        );
    }

    #[\Override]
    public function getConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode('batch');
        $node
            ->children()
                ->integerNode('schedule_delay')->min(0)->defaultValue(5000)->end()
                ->append($registry->component('exporter', SpanExporterInterface::class)->isRequired())
            ->end()
        ;

        return $node;
    }
}
```

- Get nested components from the registry, never by instantiating them: `component()` for one, `componentList()`
  for a list, `componentMap()` for a map keyed by provider name, `componentNames()` for names without properties.
  Each yields a `ComponentPlugin`, and `->create($context)` builds it.
- Take providers, the logger and other shared objects from `$context`, so that the component uses what the file
  configured.
- Property names and defaults follow the
  [opentelemetry-configuration](https://github.com/open-telemetry/opentelemetry-configuration) schema.
- Put the provider in the package that owns the component, in a `Config\` namespace
  (`Contrib/Otlp/Config/`, `Extension/Propagator/B3/Config/`). `Config/SDK/ComponentProvider/` is for components
  of the SDK itself.
- The interface is in `API` and its symfony/config types are only needed when `open-telemetry/sdk-configuration`
  runs, so a package can ship a provider without requiring `symfony/config`.

`src/Config/SDK/Configuration/README.md` has the full example.

## Environment component loaders

An `EnvComponentLoader` is the environment-variable counterpart of a `ComponentProvider`. It is the secondary
path: write one only in the cases listed under [Which one to implement](#which-one-to-implement), and keep it to
the variables that already exist. An option that has no variable stays file-only, at its default here.

Its type is the declared return type of `load()`, and `name()` is its name within that type. A duplicate type and
name throws.

- For a component selected by a variable's value, `name()` is that value, such as `semconv`.
- For an `InstrumentationConfiguration`, `GeneralInstrumentationConfiguration` or `DistributionConfiguration`,
  `name()` is the configuration class name, and every loader of the type is loaded.
- Read variables through the `EnvResolver` argument, not `getenv()` or `$_SERVER`. Existing variables the spec
  doesn't define use the `OTEL_PHP_` prefix.
- Load a nested component with `$registry->load($type, $name, $env, $context)`.

See `examples/src/ExampleConfigLoader.php`.

## Instrumentations

An `Instrumentation` receives the hook manager, the configuration and a context of providers:

```php
final class ExampleInstrumentation implements Instrumentation
{
    #[\Override]
    public function register(HookManagerInterface $hookManager, ConfigProperties $configuration, Context $context): void
    {
        $config = $configuration->get(ExampleConfig::class) ?? new ExampleConfig();
        if (!$config->enabled) {
            return;
        }

        $tracer = $context->tracerProvider->getTracer('example-instrumentation');
        $hookManager->hook(Example::class, 'test', /* pre */ ..., /* post */ ...);
    }
}
```

- Install hooks with `$hookManager->hook()`, not `\OpenTelemetry\Instrumentation\hook()`, so that the instrumentation
  works with any hook manager and can be disabled.
- Take tracers, meters, loggers and propagators from `$context`. They are late-binding, because instrumentations are
  registered during autoload, before the SDK is built. Don't call `Globals` inside `register()`.
- Read settings from `$configuration->get(MyConfig::class)`, and handle `null` by falling back to the configuration
  class's defaults. The object comes from the instrumentation's `ComponentProvider`, under the
  `instrumentation/development` node of the config file. Without a config file it is `null` unless an
  `EnvComponentLoader` builds it, so the defaults must be sensible. Add a loader only for variables the
  instrumentation already has.
- An exception thrown from `register()` is logged and the instrumentation is skipped.

`examples/src/` has `ExampleInstrumentation`, `ExampleConfig` and `ExampleConfigProvider`, and
`examples/instrumentation/otel-sdk.yaml` configures them. `ExampleConfigLoader` shows the environment path.

## Registry registrars

The static `Registry` serves environment-based configuration. A package adds to it with a `RegistrarInterface`,
which runs lazily on the first lookup. That makes registration independent of the order in which Composer includes
autoload files.

```php
final class Registrar implements RegistrarInterface
{
    #[\Override]
    public function register(): void
    {
        Registry::registerSpanExporterFactory('otlp', SpanExporterFactory::class);
        Registry::registerTransportFactory('http', OtlpHttpTransportFactory::class);
    }
}
```

Declare the registrar in the package's `_register.php`, as described under
[Declare the provider](#declare-the-provider). The registrar is where `Registry::register*()` calls belong, never
the `_register.php` itself.

Register without `$clobber`, so that a component an application or distribution registered explicitly wins. The
order in which registrars run is not defined. A package that must replace another package's component passes
`$clobber`.

`RegistrarInterface` and the `Registry` are a bridge for SDK 1.x and go away in SDK 2.0. Don't build new extension
points on them.

## Requirements

A provider that only works when something else is present declares it with an attribute. An unmet requirement means
the provider is not registered, with no error:

```php
use Nevay\SPI\ServiceProviderDependency\ExtensionDependency;
use Nevay\SPI\ServiceProviderDependency\PackageDependency;

#[PackageDependency('open-telemetry/transport-grpc', '^1')]
final class SpanExporterOtlpGrpc implements ComponentProvider

#[ExtensionDependency('opentelemetry', '^1.0')]
final class ExtensionHookManager implements HookManagerInterface
```

Use an attribute rather than a runtime `class_exists()` or `extension_loaded()` check inside the provider. When a
package's version constraint changes, update the matching `PackageDependency`. `make spi` fails on outdated ones.

## Consuming a service

```php
foreach (ServiceLoader::load(Instrumentation::class) as $instrumentation) {
    try {
        $instrumentation->register($hookManager, $configuration, $context);
    } catch (Throwable $t) {
        self::logError(sprintf('Unable to load instrumentation: %s', $instrumentation::class), ['exception' => $t]);
    }
}
```

One broken provider must not take the others down, so catch per provider and log. Instantiation itself can throw a
`ServiceConfigurationError`. Where that must be survived too, iterate by hand as `Registry` does:
`for ($it = $loader->getIterator(); $it->valid(); $it->next())`, with `$it->current()` inside the `try`.

`deptrac.yaml` decides which layers may use `Nevay\SPI`. Run `make deptrac` after adding a call in a new place.

## Tests

- `ServiceLoader::register()` changes global static state. Run such a test in a separate process
  (`#[RunInSeparateProcess]`, `#[PreserveGlobalState(false)]`), or save and restore the loader's mappings as
  `tests/Unit/SDK/RegistryRegistrarTest.php` does.
- A provider that tests need on every run is declared in the root `composer.json`.
- Tests of SPI wiring go in `tests/Integration/`. `tests/Integration/Config/ConfigurationTest.php` parses files
  against every registered `ComponentProvider`.

## Checklist

1. The component is configurable from a config file through a `ComponentProvider`, and the change adds no new
   environment variable.
2. The class implements the service interface and has no required constructor arguments.
3. The return type of `createPlugin()` or `load()` is the component's interface.
4. It is registered in the package's `_register.php`, which keeps its "must only register SPI components"
   docblock and is listed in `autoload.files`, with `extra.spi-config.autoload-files` set to `true` or naming it,
   in the package's `composer.json` and in the root one. No new `extra.spi` list.
5. The package requires `tbachert/spi`, or guards its `_register.php`.
6. Requirements on other packages or extensions are attributes.
7. `composer dump-autoload` has run, and `make test`, `make deptrac`, `make spi` and `make packages-composer` pass.
8. The package has a changelog fragment naming the new component, if its users can see it.

## When a component is not found

Errors such as `unknown provider "x"`, `Span exporter factory not defined for: x`, `Transport factory not defined for
protocol: x` or `Loader for <type> <name> not found` mean the lookup found no provider. Check, in order:

1. The plugin is allowed: `composer config allow-plugins.tbachert/spi` prints `true`.
2. The autoloader was dumped after the last change to a `_register.php` or `extra.spi`, and not with `--no-dev` for
   a dev dependency.
3. The class is registered against the right service. The old key
   `OpenTelemetry\Config\SDK\Configuration\ComponentProvider` is no longer loaded. Use
   `OpenTelemetry\API\Configuration\Config\ComponentProvider`.
4. The type matches. The consumer asks for the interface that `createPlugin()` or `load()` must declare as its
   return type.
5. A `PackageDependency` or `ExtensionDependency` on the provider is satisfied.
6. The name matches the node name or `name()`.
