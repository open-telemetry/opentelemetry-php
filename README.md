# OpenTelemetry for PHP

![CI Build](https://github.com/open-telemetry/opentelemetry-php/workflows/PHP%20QA/badge.svg)
[![codecov](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg)](https://codecov.io/gh/open-telemetry/opentelemetry-php)
<!-- php-support-badges:start -->
[![PHP 8.2](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)](docs/versioning.md#php-version-support)
[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](docs/versioning.md#php-version-support)
[![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)](docs/versioning.md#php-version-support)
[![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)](docs/versioning.md#php-version-support)
[![PHP 8.6](https://img.shields.io/badge/PHP-8.6-777BB4?logo=php&logoColor=white)](docs/versioning.md#php-version-support)
<!-- php-support-badges:end -->
[![Slack](https://img.shields.io/badge/slack-@cncf/otel--php-brightgreen.svg?logo=slack)](https://cloud-native.slack.com/archives/D03FAB6GN0K)

This is the **[monorepo](https://en.wikipedia.org/wiki/Monorepo)** for the **main** components of [OpenTelemetry](https://opentelemetry.io/) for PHP.

## Documentation

Please read the official documentation: https://opentelemetry.io/docs/instrumentation/php/

API Documentation is available here: https://open-telemetry.github.io/opentelemetry-php/

For applications using FrankenPHP worker mode, RoadRunner, queue workers, or
another long-lived PHP runtime, see the [worker-mode guide](docs/worker-mode.md).

## AI Assistance
If you're planning on using AI to contribute to the OpenTelemetry PHP repositories, please follow the [OpenTelemetry GenAI Policies](https://github.com/open-telemetry/community/blob/main/policies/genai.md).
## Packages

Each package's CI status and test coverage on `main`.

<!-- package-table:start -->
| Package | CI | Coverage |
|---|---|---|
| [API](src/API) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=api)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=api) |
| [Config/SDK](src/Config/SDK) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=sdk_configuration)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=sdk_configuration) |
| [Context](src/Context) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=context)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=context) |
| [Contrib/Grpc](src/Contrib/Grpc) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=transport_grpc)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=transport_grpc) |
| [Contrib/Otlp](src/Contrib/Otlp) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=exporter_otlp)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=exporter_otlp) |
| [Contrib/Zipkin](src/Contrib/Zipkin) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=exporter_zipkin)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=exporter_zipkin) |
| [Extension/Propagator/B3](src/Extension/Propagator/B3) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=extension_propagator_b3)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=extension_propagator_b3) |
| [SDK](src/SDK) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) | [![Coverage](https://codecov.io/gh/open-telemetry/opentelemetry-php/branch/main/graph/badge.svg?component=sdk)](https://app.codecov.io/gh/open-telemetry/opentelemetry-php/components?components%5B0%5D=sdk) |
| [SemConv](src/SemConv) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) |  |
| [proto/otel](proto/otel) | [![CI](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/open-telemetry/opentelemetry-php/actions/workflows/php.yml?query=branch%3Amain) |  |
<!-- package-table:end -->

Releases for both this repository and [contrib](https://github.com/open-telemetry/opentelemetry-php-contrib) are
based on read-only [git subtree splits](https://github.com/splitsh/lite) from our monorepo. You should refer to
[packagist.org](https://packagist.org/packages/open-telemetry/) for all packages, their versions and details.

You can also look at the read-only repositories, which live in the
[opentelemetry-php](https://github.com/opentelemetry-php) organization.

Maintainers release with the workflows described in [RELEASING.md](./RELEASING.md).

## Contributing

[![GitHub repo Good Issues for newbies](https://img.shields.io/github/issues/open-telemetry/opentelemetry-php/good%20first%20issue?style=flat&logo=github&logoColor=green&label=Good%20First%20issues)](https://github.com/open-telemetry/opentelemetry-php/issues?q=is%3Aopen+is%3Aissue+label%3A%22good+first+issue%22) [![GitHub Help Wanted issues](https://img.shields.io/github/issues/open-telemetry/opentelemetry-php/help%20wanted?style=flat&logo=github&logoColor=b545d1&label=%22Help%20Wanted%22%20issues)](https://github.com/open-telemetry/opentelemetry-php/issues?q=is%3Aopen+is%3Aissue+label%3A%22help+wanted%22) [![GitHub Help Wanted PRs](https://img.shields.io/github/issues-pr/open-telemetry/opentelemetry-php/help%20wanted?style=flat&logo=github&logoColor=b545d1&label=%22Help%20Wanted%22%20PRs)](https://github.com/open-telemetry/opentelemetry-php/pulls?q=is%3Aopen+is%3Aissue+label%3A%22help+wanted%22) [![GitHub repo Issues](https://img.shields.io/github/issues/open-telemetry/opentelemetry-php?style=flat&logo=github&logoColor=red&label=Issues)](https://github.com/open-telemetry/opentelemetry-php/issues?q=is%3Aopen)

We would love to have you on board, please see our [Contributing README](./CONTRIBUTING.md)

### Emeritus

- [Ago Allikmaa](https://github.com/agoallikmaa), Approver
- [Amber Sistla](https://github.com/zsistla), Triager
- [Beniamin](https://github.com/beniamin), Triager
- [Cedric Ziel](https://github.com/cedricziel), Approver
- [Fahmy Mohammed](https://github.com/Fahmy-Mohammed), Triager
- [Jodee Varney](https://github.com/jodeev), Triager
- [Kishan Sangani](https://github.com/kishannsangani), Triager
- [Levi Morrison](https://github.com/morrisonlevi), Triager
- [Przemyslaw Delewski](https://github.com/pdelewski), Triager
- [Timo Michna](https://github.com/tidal), Triager

For more information about the emeritus role, see the
[community repository](https://github.com/open-telemetry/community/blob/main/guides/contributor/membership.md#emeritus-maintainerapprovertriager).

## Specification conformance

We attempt to keep the [OpenTelemetry Specification Matrix](https://github.com/open-telemetry/opentelemetry-specification/blob/master/spec-compliance-matrix.md) up to date in order to show which features are available and which have not yet been implemented.

If you find an inconsistency in the data in the matrix, please let us know in our slack channel and we'll get it rectified.

## Backwards compatibility

See [compatibility readme](src/SDK/Common/Dev/Compatibility/README.md).

## Versioning

### PHP version support

OpenTelemetry for PHP supports a PHP version until 12 months after its security support ends.

<!-- php-support-summary:start -->
The lowest supported PHP version, 8.2, is supported until 2027-12-31. See [PHP version support](docs/versioning.md#php-version-support) for the policy and the full schedule.
<!-- php-support-summary:end -->

### Versioning rationale

Versioning rationale can be found in the [Versioning Documentation](/docs/versioning.md)
