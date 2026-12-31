<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class ComposeReviewTest extends TestCase
{
    private const DIR = __DIR__.'/../../deployment/compose/';

    public function test_mock_runtime_keeps_access_local_and_migration_credentials_out_of_fpm(): void
    {
        $services = Yaml::parseFile(self::DIR.'compose.yaml')['services'];
        $active = array_filter($services, fn ($service) => ! isset($service['profiles']));
        $this->assertSame(['nginx', 'app', 'db'], array_keys($active));
        foreach ($active as $service) {
            $this->assertNotEmpty($service['healthcheck']['test']);
        }
        $this->assertSame('localhost', $services['db']['environment']['MARIADB_ROOT_HOST']);
        $this->assertSame('/srv/app/storage/framework/views', $services['app']['environment']['VIEW_COMPILED_PATH']);
        $this->assertStringContainsString('test -w storage/framework/views', $services['app']['healthcheck']['test'][1]);
        $this->assertStringNotContainsString('MockInventorySeeder', json_encode($services, JSON_THROW_ON_ERROR));
        // The site-specific operator is excluded from the public distribution.
        if (is_file(self::DIR.'mock.sh')) {
            $this->assertStringNotContainsString('MockInventorySeeder', file_get_contents(self::DIR.'mock.sh'));
        }
        $this->assertSame('laravel_env', $services['app']['secrets'][0]['source']);
        $this->assertStringNotContainsString('migration.env', json_encode($services['app']));
        $this->assertSame('http://127.0.0.1:18080', $services['app']['environment']['APP_URL']);
        $this->assertStringContainsString('listen unix:/run/iw-access/dashboard.sock;', file_get_contents(self::DIR.'nginx.conf'));
        $binds = array_column(array_filter($services['nginx']['volumes'], 'is_array'), null, 'target');
        $this->assertFalse($binds['/run/iw-access']['bind']['create_host_path']);
        $this->assertTrue($binds['/srv/app/public']['read_only']);
    }

    public function test_review_stack_has_no_host_exposure_or_privileged_services(): void
    {
        $spec = Yaml::parseFile(self::DIR.'compose.yaml');
        $this->assertCount(6, $spec['services']);
        foreach ($spec['networks'] as $network) {
            $this->assertTrue($network['internal']);
        }
        foreach ($spec['services'] as $name => $service) {
            foreach (['ports', 'privileged', 'cap_add', 'devices', 'pid', 'ipc'] as $key) {
                $this->assertArrayNotHasKey($key, $service);
            }
            $this->assertTrue($service['read_only']);
            $this->assertSame(['ALL'], $service['cap_drop']);
            $this->assertContains('no-new-privileges:true', $service['security_opt']);
            $this->assertStringNotContainsString('docker.sock', json_encode($service));
            if (isset($service['image'])) {
                $this->assertMatchesRegularExpression('/:[v]?\d+\.\d+\.\d+[^@]*@sha256:[a-f0-9]{64}$/', $service['image']);
            } else {
                $this->assertSame('app', $name);
            }
        }
        $this->assertMatchesRegularExpression('/^FROM php:8\.3\.\d+-fpm-bookworm@sha256:[a-f0-9]{64}$/m', file_get_contents(self::DIR.'Dockerfile'));
    }

    public function test_mock_mode_and_private_service_routes(): void
    {
        $services = Yaml::parseFile(self::DIR.'compose.yaml')['services'];
        $this->assertSame('mock', $services['app']['environment']['METRICS_MODE']);
        $this->assertSame('none', $services['nginx']['network_mode']);
        $this->assertStringContainsString('listen 127.0.0.1:8080;', file_get_contents(self::DIR.'nginx.conf'));
        $this->assertStringContainsString('unix:/run/iw/php.sock', file_get_contents(self::DIR.'nginx.conf'));
        $this->assertStringContainsString('listen = /run/iw/php.sock', file_get_contents(self::DIR.'pool.conf'));
        $this->assertSame('service:app', $services['prometheus']['network_mode']);
        $this->assertContains('--web.listen-address=127.0.0.1:9090', $services['prometheus']['command']);
        foreach (['prometheus', 'alertmanager', 'blackbox'] as $name) {
            $this->assertSame(['monitoring'], $services[$name]['profiles']);
        }
        foreach (Yaml::parseFile(self::DIR.'prometheus.yml')['scrape_configs'] as $job) {
            $this->assertSame([], $job['static_configs']);
        }
        $this->assertSame([['name' => 'review-only']], Yaml::parseFile(self::DIR.'alertmanager.yml')['receivers']);
    }
}
