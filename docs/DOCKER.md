# Docker runtime

[Handbook](README.md) · [Configuration](CONFIGURATION.md) · [CLI](CLI.md#container)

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

`kcode` stays on the host and runs the tools through Docker Compose, in a PHP
service that mounts the project at its host path and runs as the host user.
The generated image starts from the official PHP CLI Alpine image of the
configured version and adds the configured extensions, Composer, Git and
unzip. Native Windows paths are not supported; use WSL2.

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

A sidecar is reached by its service name. The Redis tag is an example, not an
immutable pin, and the generated Dockerfile also refers to its base images by
tag: a rebuild can pull newer images. A custom `docker.image` replaces the
generated image and must provide compatible tools and extensions. Keep
credentials out of `devkit.php`.

```bash
kcode up
kcode --docker test
kcode exec composer --version
kcode shell
kcode ps
kcode logs --follow
kcode down
```

Rebuild with `kcode up --build` deliberately, and remember that
`kcode down --volumes` deletes the data the services persisted.
`KCODE_DOCKER_BINARY` selects a Compose-compatible CLI, and `XDEBUG_MODE`,
`XDEBUG_CONFIG` and `XDEBUG_SESSION` are forwarded to each command, for
example `XDEBUG_MODE=debug kcode --docker test`. Use `--no-docker` for host
mode and for `kcode evidence`, which needs host Python. Do not reuse a
`vendor/` tree installed on the host inside the container when the two
environments differ. Bind mounts and access to the Docker daemon are not
security isolation. See [ADR-007](adr/ADR-007-container-runtime.md).
