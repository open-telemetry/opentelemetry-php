### Deprecated

- The `Common\Adapter\HttpDiscovery` classes. Use `php-http/discovery` directly instead: `Psr17FactoryDiscovery`
  for `MessageFactoryResolver`, `HttpAsyncClientDiscovery` for `HttpPlugClientResolver`, and
  `Common\Http\Psr\Client\Discovery::find()` for `PsrClientResolver`.
