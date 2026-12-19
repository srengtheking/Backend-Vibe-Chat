<?php

namespace App\Support;

use Illuminate\Support\ConfigurationUrlParser;

final class MigrationDatabase
{
    public static function connection(array $config, ?string $override = null): array
    {
        // Resolve DB_URL before choosing the host, otherwise it overrides DB_HOST.
        $connection = (new ConfigurationUrlParser)->parseConfiguration($config);
        $host = $connection['host'] ?? '';
        if (! is_string($host)) {
            return $config;
        }

        $connection['host'] = $override ?: preg_replace(
            '/^(ep-[a-z0-9-]+)-pooler(\.[a-z0-9.-]+\.neon\.tech)$/iD',
            '$1$2',
            $host
        );

        return $connection;
    }
}
