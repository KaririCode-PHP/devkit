# Docker runtime

[Handbook](README.md) · [Configuration](CONFIGURATION.md)

```mermaid
flowchart LR
    A["Host kcode"] --> B["Generated compose.yaml"]
    B --> C["PHP service"]
    B --> D["Optional sidecars"]
    C --> E["Project bind mount at host path"]
    C --> F["Tools as host UID:GID"]
    E --> G["Source, tests, .kcode, reports"]
    C --> D
```

The CLI remains on the host and wraps tool execution in Compose. Default image generation uses PHP CLI Alpine, Composer, git and configured extensions. Native Windows paths are not supported; use WSL2.

```php
<?php
return [
    'docker' => [
        'enabled' => true,
        'php_version' => '8.4',
        'extensions' => ['pcov', 'xdebug', 'intl', 'zip', 'redis'],
        'ini' => ['memory_limit' => '512M'],
        'services' => ['redis' => 'redis:7-alpine'],
    ],
];
```

The Redis tag is illustrative, not an immutable image pin. Access sidecars by service name. Custom docker.image must provide compatible tools and extensions. Do not commit credentials in config.

```bash
kcode up
kcode --docker test
kcode exec composer --version
kcode shell
kcode ps
kcode logs --follow
kcode down
```

Use up --build deliberately; down --volumes can destroy persisted service data. KCODE_DOCKER_BINARY selects a Compose-compatible CLI. XDEBUG_MODE can be forwarded per command. Use --no-docker for host mode and Python evidence. Do not reuse an incompatible host-generated vendor tree inside a container. Bind mounts and Docker daemon access are not security isolation guarantees. See [ADR-007](adr/ADR-007-container-runtime.md).
