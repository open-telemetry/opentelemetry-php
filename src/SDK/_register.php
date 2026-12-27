<?php

/**
 * This file must *only* be used to register SPI components, as it
 * will be pruned automatically via the tbachert/spi plugin.
 */

declare(strict_types=1);

use Nevay\SPI\ServiceLoader;
use OpenTelemetry\SDK\RegistrarInterface;
use OpenTelemetry\SDK\SdkRegistrar;

ServiceLoader::register(RegistrarInterface::class, SdkRegistrar::class);
