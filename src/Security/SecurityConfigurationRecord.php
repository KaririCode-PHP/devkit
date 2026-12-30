<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects the owner configuration into the record whose digest binds evidence to it.
 *
 * @internal
 */
final class SecurityConfigurationRecord
{
    /** @return array<string, mixed> */
    public static function fields(SecurityConfiguration $configuration): array
    {
        $transport = $configuration->composerTransport;
        $record = [
            'schema_version' => $transport instanceof ComposerTransport ? '1.1' : '1.0',
            'required' => $configuration->required,
            'providers' => array_map(self::provider(...), $configuration->providers),
        ];
        if ($transport instanceof ComposerTransport) {
            $record['composer_transport'] = null === $transport->endpoint ? ['mode' => 'direct'] : ['mode' => 'proxy', 'endpoint' => $transport->endpoint];
        }

        return $record;
    }

    /** @return array<string, string|int> */
    private static function provider(ConfiguredProvider $provider): array
    {
        return [
            'version' => $provider->version,
            'path' => $provider->pin->path,
            'sha256' => $provider->pin->sha256->digits,
            'timeout_ms' => $provider->pin->budget->timeoutMs,
            'output_bytes' => $provider->pin->budget->outputBytes,
        ];
    }
}
