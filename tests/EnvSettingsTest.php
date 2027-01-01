<?php

declare(strict_types=1);

namespace VPNDetection\Symfony\Tests;

use VPNDetection\Client;
use VPNDetection\Middleware\Condition;
use VPNDetection\Middleware\Options;
use VPNDetection\Symfony\VPNDetectionBundle;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Settings read from the environment, compiled the way a kernel compiles them: through the
 * extension, where each `%env()%` is a placeholder until a request.
 */
final class EnvSettingsTest extends TestCase
{
    protected function tearDown(): void
    {
        foreach (['T', 'R', 'F', 'A', 'RULE'] as $name) {
            unset($_ENV["VPNDETECTION_TEST_{$name}"]);
            putenv("VPNDETECTION_TEST_{$name}");
        }
    }

    public function testASettingReadFromTheEnvironmentReachesTheMiddleware(): void
    {
        foreach (['T' => '1.5', 'R' => '1', 'F' => 'false', 'A' => 'false'] as $name => $value) {
            $_ENV["VPNDETECTION_TEST_{$name}"] = $value;
            putenv("VPNDETECTION_TEST_{$name}={$value}");
        }

        $options = self::options([
            'timeout' => '%env(float:VPNDETECTION_TEST_T)%',
            'retries' => '%env(int:VPNDETECTION_TEST_R)%',
            'fail_closed' => '%env(bool:VPNDETECTION_TEST_F)%',
            'allow_bots' => '%env(bool:VPNDETECTION_TEST_A)%',
        ]);

        self::assertSame(1.5, $options->timeout);
        self::assertSame(1, $options->retries);
        self::assertFalse($options->failClosed);
        self::assertFalse($options->allowBots);
    }

    public function testOneOfSeveralBlockConditionsCanComeFromTheEnvironment(): void
    {
        $_ENV['VPNDETECTION_TEST_RULE'] = '{"isVpn":true}';
        $options = self::options([
            'block_condition' => ['%env(json:VPNDETECTION_TEST_RULE)%', ['isTor' => true]],
        ]);
        self::assertSame([['isVpn' => true], ['isTor' => true]], $options->blockCondition);
    }

    public function testAnEnvironmentRuleCanFollowAGapInTheList(): void
    {
        $_ENV['VPNDETECTION_TEST_RULE'] = '{"isVpn":true}';
        $options = self::options(['block_condition' => [3 => '%env(json:VPNDETECTION_TEST_RULE)%']]);
        $ip = '45.83.91.1';
        $stub = new Stub(Stub::lookups([$ip => Stub::ok(['ip' => $ip, 'is_vpn' => true])]));
        $client = new Client(new \VPNDetection\Options(httpClient: $stub->client));
        self::assertTrue(Condition::matches($options->blockCondition, $client->lookup($ip)));
        self::assertSame(['/' . $ip], $stub->calls);
    }

    public function testTheSameSettingsWrittenInTheConfigReachIt(): void
    {
        $options = self::options(['timeout' => 3, 'retries' => 2, 'fail_closed' => true, 'allow_bots' => true]);

        self::assertSame(3.0, $options->timeout);
        self::assertSame(2, $options->retries);
        self::assertTrue($options->failClosed);
        self::assertTrue($options->allowBots);
    }

    // `timeout: ~` in the YAML: a setting left empty is unset.
    public function testATimeoutOrRetryCountOfNullIsTheDefault(): void
    {
        $options = self::options(['timeout' => null, 'retries' => null]);

        self::assertSame([2.5, 0], [$options->timeout, $options->retries]);
    }

    public function testANegativeTimeoutOrRetryCountIsRefusedAtCompile(): void
    {
        foreach (['timeout', 'retries'] as $setting) {
            try {
                self::options([$setting => -1]);
                self::fail("a {$setting} of -1 compiled");
            } catch (InvalidConfigurationException $e) {
                self::assertStringContainsString("vpndetection.{$setting}", $e->getMessage());
            }
        }
    }

    /** @param array<string, mixed> $config */
    private static function options(array $config): Options
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $builder->setParameter('kernel.debug', false);
        $builder->registerExtension((new VPNDetectionBundle())->getContainerExtension());
        $builder->loadFromExtension('vpndetection', $config + ['api_key' => 'k', 'cache_pool' => false]);
        $builder->compile(resolveEnvPlaceholders: true);

        $listener = $builder->get('vpndetection.listener');
        $core = (new ReflectionProperty($listener, 'core'))->getValue($listener);
        return (new ReflectionProperty($core, 'options'))->getValue($core);
    }
}
