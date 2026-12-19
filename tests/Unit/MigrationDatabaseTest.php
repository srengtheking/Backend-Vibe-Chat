<?php

namespace Tests\Unit;

use App\Support\MigrationDatabase;
use PHPUnit\Framework\TestCase;

class MigrationDatabaseTest extends TestCase
{
    public function test_neon_migrations_use_the_same_endpoint_without_pooling(): void
    {
        $config = ['host' => 'ep-branch-123-pooler.c-9.us-east-1.aws.neon.tech', 'sslmode' => 'require'];
        $direct = MigrationDatabase::connection($config);
        $this->assertSame('ep-branch-123.c-9.us-east-1.aws.neon.tech', $direct['host']);
        $this->assertSame('require', $direct['sslmode']);
        $this->assertSame($direct, MigrationDatabase::connection($direct));
        $this->assertSame('localhost', MigrationDatabase::connection(['host' => 'localhost'])['host']);
    }

    public function test_url_and_override_preserve_connection_details(): void
    {
        $config = ['host' => 'ignored', 'url' => 'postgresql://alice:pass%40word@ep-chat-pooler.us-east-1.aws.neon.tech:5432/chat?sslmode=require'];
        $parsed = MigrationDatabase::connection($config);
        $this->assertSame('ep-chat.us-east-1.aws.neon.tech', $parsed['host']);
        $this->assertSame('chat', $parsed['database']);
        $this->assertSame('pass@word', $parsed['password']);
        $this->assertSame('require', $parsed['sslmode']);
        $this->assertArrayNotHasKey('url', $parsed);
        $this->assertSame('custom.example.org', MigrationDatabase::connection($config, 'custom.example.org')['host']);
    }
}
