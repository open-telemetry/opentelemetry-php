### Changed

- `HttpEndpointResolver` without a factory resolver finds its URI factory with `Psr17FactoryDiscovery`, instead of
  the deprecated `MessageFactoryResolver`.
