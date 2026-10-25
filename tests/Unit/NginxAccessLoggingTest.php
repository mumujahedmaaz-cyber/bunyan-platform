<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NginxAccessLoggingTest extends TestCase
{
    public function test_log_format_only_contains_approved_operational_variables(): void
    {
        $config = $this->loggingConfig();
        $this->assertSame(1, preg_match("/log_format bunyan_safe escape=json\\s+((?:'[^']*'\\s*)+);/s", $config, $format));
        preg_match_all('/\$[a-zA-Z0-9_]+/', $format[1], $variables);

        $this->assertEqualsCanonicalizing([
            '$time_iso8601', '$request_id', '$remote_addr', '$bunyan_log_method',
            '$bunyan_log_route', '$status', '$body_bytes_sent', '$request_time', '$upstream_response_time',
        ], $variables[0]);

        preg_match_all("/'([^']*)'/", $format[1], $fragments);
        $line = strtr(implode('', $fragments[1]), [
            '$time_iso8601' => '2026-10-25T00:00:00+00:00', '$request_id' => str_repeat('a', 32),
            '$remote_addr' => '127.0.0.1', '$bunyan_log_method' => 'GET', '$bunyan_log_route' => 'other',
            '$status' => '200', '$body_bytes_sent' => '123', '$request_time' => '0.012', '$upstream_response_time' => '-',
        ]);
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $record['status']);
        $this->assertSame(0.012, $record['request_time']);
        $this->assertSame('127.0.0.1', $record['client_address']);
    }

    #[DataProvider('requestTargets')]
    public function test_request_targets_become_fixed_categories_without_any_secret(string $target, string $expected): void
    {
        $rules = $this->mapRules('$request_uri', '$bunyan_log_route');
        $category = $rules['default'];
        foreach ($rules as $pattern => $label) {
            if (str_starts_with($pattern, '~') && preg_match('#'.substr($pattern, 1).'#', $target) === 1) {
                $category = $label;
                break;
            }
        }

        $this->assertSame($expected, $category);
        $this->assertStringNotContainsString('SAFELOG_SECRET', $category);
    }

    public static function requestTargets(): array
    {
        return [
            'verification token and query' => ['/applications/verify/SAFELOG_SECRET?token=SAFELOG_SECRET', 'application_verification'],
            'attendance token' => ['/attend/SAFELOG_SECRET', 'workshop_attendance'],
            'certificate code' => ['/verify/SAFELOG_SECRET?signature=SAFELOG_SECRET', 'certificate_verification'],
            'review query' => ['/reviews?review_token=SAFELOG_SECRET', 'reviews'],
            'login query' => ['/admin/login?password=SAFELOG_SECRET', 'admin_login'],
            'admin path value' => ['/admin/invitations/SAFELOG_SECRET', 'admin'],
            'program path value' => ['/programs/SAFELOG_SECRET/runs/SAFELOG_SECRET', 'programs'],
            'internal API query' => ['/api/internal/automation/outbox/claim?api_key=SAFELOG_SECRET', 'internal_automation'],
            'future invitation route' => ['/invitations/SAFELOG_SECRET', 'other'],
            'future reset route' => ['/reset-password/SAFELOG_SECRET', 'other'],
            'encoded separators' => ['/applications%2Fverify%2FSAFELOG_SECRET', 'other'],
            'double encoded path' => ['/%2561ttend/SAFELOG_SECRET', 'other'],
            'encoded token' => ['/attend/%53AFELOG_SECRET', 'workshop_attendance'],
            'unknown static asset' => ['/build/SAFELOG_SECRET?secret=SAFELOG_SECRET', 'assets'],
            'home query secret' => ['/?token=SAFELOG_SECRET', 'home'],
            'health query secret' => ['/up?secret=SAFELOG_SECRET', 'health'],
            'front controller direct query' => ['/index.php?token=SAFELOG_SECRET', 'other'],
        ];
    }

    public function test_custom_methods_and_all_map_results_cannot_echo_client_input(): void
    {
        $routes = $this->mapRules('$request_uri', '$bunyan_log_route');
        $methods = $this->mapRules('$request_method', '$bunyan_log_method');

        $this->assertSame('other', $routes['default']);
        $this->assertSame('OTHER', $methods['default']);
        $this->assertArrayNotHasKey('SAFELOG_SECRET', $methods);
        foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $this->assertSame($method, $methods[$method]);
        }
    }

    public function test_all_repository_nginx_access_log_directives_use_the_safe_format(): void
    {
        $configs = glob(dirname(__DIR__, 2).'/docker/nginx/*.conf');
        $this->assertNotEmpty($configs);
        $directives = [];
        foreach ($configs as $file) {
            preg_match_all('/^\s*access_log\s+([^;]+);/m', file_get_contents($file), $matches);
            array_push($directives, ...$matches[1]);
        }

        $this->assertSame(['/var/log/nginx/access.log bunyan_safe'], $directives);
    }

    public function test_docker_loads_the_http_context_logging_definitions_before_the_server(): void
    {
        $dockerfile = file_get_contents(dirname(__DIR__, 2).'/Dockerfile');

        $this->assertStringContainsString('COPY docker/nginx/safe-logging.conf /etc/nginx/conf.d/00-bunyan-safe-logging.conf', $dockerfile);
        $this->assertStringContainsString('COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf', $dockerfile);
    }

    /** @return array<string, string> */
    private function mapRules(string $source, string $destination): array
    {
        $pattern = '/map\s+'.preg_quote($source, '/').'\s+'.preg_quote($destination, '/').'\s*\{([^}]+)\}/s';
        $this->assertSame(1, preg_match($pattern, $this->loggingConfig(), $map));
        $rules = [];
        foreach (preg_split('/\R/', trim($map[1])) as $line) {
            $this->assertSame(1, preg_match('/^\s*(\S+)\s+([a-zA-Z_]+);\s*$/', $line, $entry), $line);
            $rules[$entry[1]] = $entry[2];
        }

        return $rules;
    }

    private function loggingConfig(): string
    {
        return preg_replace('/^\s*#.*$/m', '', file_get_contents(dirname(__DIR__, 2).'/docker/nginx/safe-logging.conf'));
    }
}
