<!-- package-badges:start -->
[![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain)
[![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=sdk_configuration)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=sdk_configuration)
<!-- package-badges:end -->

# OpenTelemetry SDK configuration

## Installation

```shell
composer require open-telemetry/sdk-configuration
```

### Choose a YAML parser

Loading a YAML file needs `symfony/yaml` or ext-yaml. Prefer `symfony/yaml`:

```shell
composer require symfony/yaml
```

The spec says files SHOULD be parsed with the
[YAML 1.2 core schema](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#yaml-file-format).
`symfony/yaml` follows it for booleans. ext-yaml parses YAML 1.1, where `yes`, `no`, `on` and `off`
are booleans. With ext-yaml, quote those values when you mean a string.

The spec doesn't list boolean values itself. The core schema's booleans are `true`, `True`, `TRUE`,
`false`, `False` and `FALSE`, and a boolean setting accepts only those, including from `${VAR}`. An
unquoted `on` or `yes` is accepted with ext-yaml but is an error with `symfony/yaml`, and `${VAR}` set
to `on`, `yes` or `1` is an error with either.

When both are installed, `symfony/yaml` is used.

## Usage

### Create the SDK from a [configuration file](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#file-based-configuration-model)

```php
use OpenTelemetry\Config\SDK\Configuration;

$configuration = Configuration::parseFile(__DIR__ . '/otel-sdk-config.yaml');
$sdkBuilder = $configuration->create();
```

To add components of your own, see [component providers](Configuration/README.md).

#### Supported file format

This package's major version matches the `file_format` major version it implements: `1.x` of this
package implements `file_format: "1.x"`, as defined by
[opentelemetry-configuration](https://github.com/open-telemetry/opentelemetry-configuration/tree/v1.0.0).
Only one schema major version is supported at a time.

Within that major version, the
[file format rules](https://github.com/open-telemetry/opentelemetry-configuration/blob/v1.0.0/VERSIONING.md#file-format)
apply:

- a `MINOR` version at or below the implemented one is used as-is;
- a higher `MINOR` version is accepted with a warning, since minor schema changes are additive.
  Properties it introduces that this SDK doesn't know are dropped, and the warning names them. See
  [Unknown properties in a newer minor](#unknown-properties-in-a-newer-minor);
- a different `MAJOR` version is an error, as it may reinterpret existing properties.

The `1.0-rc.*` release candidates and the superseded `0.x` formats are rejected.

Quote the version: an unquoted `1.0` is YAML for a float, not the string `"1.0"`.

Not every property of the schema is acted on yet; unimplemented ones are validated and
ignored, so a valid `1.0` file always parses. See
[Settings that parse but have no effect](#settings-that-parse-but-have-no-effect).

#### Distribution-specific settings

The `distribution` key is the schema's standardized location for settings outside the OpenTelemetry
configuration model. Each key under it names a distribution; this one uses
`opentelemetry_php/development`:

```yaml
file_format: "1.0"
distribution:
  opentelemetry_php/development:
    span_suppression_strategy/development:
      semconv:         # or `spankind:`; omit the block for no suppression
    response_propagator/development:
      composite_list: my_response_propagator
```

`response_propagator/development` takes `composite` and `composite_list`, like the schema's
`propagator`. Response propagators aren't in the specification. None ship with a component
provider, so each name needs one registered by another package. The contrib `servertiming` and
`traceresponse` propagators register for `OTEL_EXPERIMENTAL_RESPONSE_PROPAGATORS` only, and can't
be named here yet.

Any distribution may claim a key there, so one file can carry the settings of several. Keys this SDK
has no provider for are logged at warning level and ignored, rather than failing the parse. That
covers another distribution's keys, and ours when the package providing them is not installed. A
typo in a key above therefore falls back to the default, and the warning is the only sign of it.
The warning is emitted when the SDK is created, so a configured `log_level` applies to it.

#### Performance considerations

Parsing and processing the configuration is rather expensive. It is highly recommended to provide the `$cacheFile`
parameter when running in a shared-nothing setup.

```php
$configuration = Configuration::parseFile(
    __DIR__ . '/otel-sdk-config.yaml',
    __DIR__ . '/var/cache/opentelemetry.php',
);
$sdkBuilder = $configuration->create();
```

## Deviations from the specification

### Components that are not provided

A file that names one of these fails to parse, unless another package registers a provider for it:

- The `pull` metric reader, and with it `prometheus/development`.
- The `always_record` and `jaeger_remote/development` samplers.
- The `event_to_span_event_bridge/development` log record processor.

The `container` resource detector is ignored with a warning, as are other unknown detectors.

### Components outside the schema

`memory/development` is a span, metric and log record exporter that keeps exported data in memory.
It is meant for tests.

### Settings that parse but have no effect

These are validated, so a file that sets them still parses, but the SDK doesn't act on them yet:

- `logger_provider.limits`. Log record limits come from the `OTEL_LOGRECORD_*` and
  `OTEL_ATTRIBUTE_*` environment variables only.
- `meter_provider.exemplar_filter`.
- A view's `stream.aggregation_cardinality_limit`, and a reader's `cardinality_limits`. The metrics
  SDK has no cardinality limits.
- A reader's `producers`.
- The periodic reader's `interval` and `timeout`.
- `default_histogram_aggregation` on the metric exporters.
- `minimum_severity` and `trace_based` in `logger_configurator/development`.

### Unknown properties in a newer minor

Parse [SHOULD return an error](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/configuration/sdk.md#parse)
for content that doesn't conform to the schema. This SDK checks against the `1.0` schema, so a file
with a newer `MINOR` would fail on the first property that minor added. Instead, when `file_format`
is a newer minor, unknown properties are dropped, and the newer-minor warning lists each one by
path, such as `tracer_provider.id_generator`. A `1.0` file is checked strictly.

The tolerance has limits:

- Only new properties are tolerated. A newer minor that adds an enum value, allows `null` for a
  property, lowers a `minimum` or drops a required property still fails to parse.
- A new built-in component, such as the `always_record` sampler, still fails as an unknown provider.
  See [Components that are not provided](#components-that-are-not-provided).
- A misspelt property only warns, in any component, including those from other packages.
- Dropping a property can change what the file means, such as a new property that turns something
  off. The warning is the only sign, and a `log_level` above `warn` hides it.
- `file_format` has to be a quoted string in the file itself. It is read before substitution, so
  `"${FILE_FORMAT}"` is checked strictly, as is an unquoted `1.2`.
- `instrumentation/development` is unaffected. Its shared nodes, such as `general`, already ignore
  unknown properties, and each instrumentation's own properties are checked strictly.
- Unknown top-level properties are ignored whatever the version, and aren't listed in the warning.

### View aggregations

- `base2_exponential_bucket_histogram` is validated, then logs a warning and uses the reader's
  default aggregation. The SDK has no exponential histogram.
- `explicit_bucket_histogram` without `boundaries` takes them from the instrument's advisory
  parameters. Without those, it uses the SDK's default of
  `[0, 5, 10, 25, 50, 75, 100, 250, 500, 1000]`, not the 15 boundaries in the schema. The spec
  [allows the older set](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/metrics/sdk.md#explicit-bucket-histogram-aggregation)
  for backwards compatibility.
- A view whose aggregation doesn't suit the instrument, such as `explicit_bucket_histogram` on an
  asynchronous instrument, is applied as given. The spec says it
  [SHOULD warn and ignore the view](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/metrics/sdk.md#measurement-processing).

### Quoted values on typed settings

A quoted value on a boolean, integer or float setting is converted, so `"true"` is `true` and `"5"`
is `5`. In the core schema a quoted value is a string, and the spec's
[substitution examples](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/data-model.md#environment-variable-substitution)
resolve `"${BOOL_VALUE}"` to the string `"true"`. The YAML parsers don't report quoting, so a quoted
value can't be told apart from an unquoted one.

### Instrumentation configuration

`Configuration::getInstrumentationConfig()` returns a `ConfigProperties`. In the
[spec](https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#configproperties),
`ConfigProperties` is a view of one mapping node, with typed accessors for its scalars, mappings
and sequences. Any instrumentation can read its own node with them:

```yaml
instrumentation/development:
  php:
    slim:
      enabled: true
      urls:
        excluded: [/health]
```

```php
$slim = $configuration->getInstrumentationConfig()->getMapping('php')?->getMapping('slim');
$enabled = $slim?->getBool('enabled') ?? true;
$excludedUrls = $slim?->getMapping('urls')?->getStringList('excluded') ?? [];
```

PHP adds `get()`, which returns a configuration object by its class. The object is created and
validated by a component provider:

```php
$http = $configuration->getInstrumentationConfig()->get(HttpConfig::class);
```

If any component provider's configuration is invalid, a warning is logged and `get()` returns null for
every class, but the accessors still work. The reverse holds for an invalid substitution, such as
`${1NVALID}`: a warning is logged, the accessors find no properties, and `get()` still works unless
the substitution is in a node that a component provider reads.

An entry under `php` with no component provider is logged at `debug`, because an instrumentation may
read it with the accessors. A misspelt name is only visible there. The file's `log_level` applies to
these messages in the configuration provider of an SDK built with `create()`. The SDK autoloader, and
a direct call to `getInstrumentationConfig()` without a `Context`, use `OTEL_LOG_LEVEL` instead.

The SDK autoloader, and `create()->buildAndRegisterGlobal()`, register the same configuration with
`Globals`, for instrumentations that don't register through the `Instrumentation` SPI:

```php
$http = Globals::configProvider()->getInstrumentationConfig()->get(HttpConfig::class);
```

Read it inside a hook, not from the instrumentation's autoload file. Calling any `Globals` method
builds the SDK, and a call made before the SDK autoloader has run leaves every global noop.

`ConfigProperties` is marked experimental.

#### How the accessors treat types

- A missing property, a null and a value of the wrong type are all null. `has()` tells a null from a
  missing property, and a wrong type is logged at `debug` with its path.
- Values are not converted, except that `getFloat()` accepts an integer. `getInt()` on `"30"` is null,
  and so is `getString()` on an unquoted `1.0`.
- A list accessor returns null if any item has the wrong type. A list that mixes types, such as
  `[404, 5xx]`, contains a null or holds other lists can't be read by any accessor.
- `{}` and `[]` are the same empty array in PHP, so either is both an empty mapping and an empty list.
  A mapping with the keys `0`, `1` and so on, in order, is read as a list.
- A value that contains a substitution gets its type afterwards, so `${ENABLED}` set to `true` is a
  boolean. Booleans, integers, hexadecimal integers and floats are recognized. Anything else is a
  string, including `null`, `~`, `0o17`, `.inf`, `.nan` and integers with leading zeros, such as `007`.
  An empty result is null.
- An unquoted date, such as `2024-01-01`, is an integer timestamp with `symfony/yaml`. Quote it to get a
  string.
- A quoted `"${COUNT}"` set to `5` is an integer, where the spec makes it a string. See
  [Quoted values on typed settings](#quoted-values-on-typed-settings).
- An integer too large for PHP is a string with `symfony/yaml`. ext-yaml reduces it to `PHP_INT_MAX`.
- ext-yaml applies its YAML 1.1 rules to keys as well, so an unquoted `on:` becomes the key `1`.

The top level has only `php` and `general`. Other languages' nodes are left out, because they can use
substitution prefixes that this SDK doesn't know.

#### Name an instrumentation's properties

The schema leaves the content of `php.<name>` open. To keep it consistent with the rest of the file:

- Use `snake_case` names, and `included` and `excluded` lists for matching.
- Nest properties that belong together, such as `client` and `server`, rather than repeating a prefix
  as in `client_headers`. Otherwise prefer a shallow node.
- Read shared settings from `general`, and add a property to `php.<name>` only to override one.

#### Read general configuration in a component provider

The `general` configurations, such as `General\HttpConfig` and `General\SanitizationConfig`, are
created before the `php` ones, so a `php` instrumentation's component provider can read them from
its `Context`. The extension is null when the file has no matching `general` section, and with an
older `sdk-configuration` that doesn't provide it, so keep a fallback:

```php
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\InstrumentationConfiguration;
use OpenTelemetry\API\Instrumentation\Configuration\General\SanitizationConfig;

public function createPlugin(array $properties, Context $context): InstrumentationConfiguration
{
    $sanitization = $context->getExtension(SanitizationConfig::class);
    // ...
}
```

## Contributing

This repository is a read-only git subtree split.
To contribute, please see the main [OpenTelemetry PHP monorepo](https://github.com/open-telemetry/opentelemetry-php).
