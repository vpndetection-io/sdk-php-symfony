<?php

declare(strict_types=1);

namespace VPNDetection\Symfony\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use VPNDetection\Symfony\VPNDetectionBundle;
use VPNDetection\Symfony\VPNDetectionListener;

/**
 * PHP-FPM, mod_php and the built-in server build the container afresh for every request, and the
 * middleware's core with it, so a bound the core keeps itself is a bound of one request: six requests
 * against a spent quota wrote six error lines. Each request here is a fresh container over one
 * `cache.app` on disk, as the bundle wires it by default, served by a real origin answering `429`, and
 * what the app's logger and PHP's error log hold afterwards is counted.
 */
final class SpentQuotaTest extends TestCase
{
    private const PUBLIC_IP = '146.70.116.130';
    private const PRIVATE_IP = '10.0.0.7';

    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;
    private static string $dir = '';

    /** @var list<array{string, string}> Each [level, message] the app's logger was handed. */
    private array $logged = [];

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/vpndetection-symfony-quota-' . bin2hex(random_bytes(6));
        mkdir(self::$dir);
        self::$port = random_int(20000, 60000);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/spent-quota-api.php'],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['FAKE_API_DIR' => self::$dir],
        );
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', self::$port);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(50_000);
        }
        self::fail('the stand-in API never listened');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::remove(self::$dir);
    }

    private static function remove(string $path): void
    {
        if (is_dir($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
                self::remove($path . '/' . $entry);
            }
            @rmdir($path);
            return;
        }
        @unlink($path);
    }

    protected function setUp(): void
    {
        // A cache of this test's own, and nothing logged yet.
        self::remove(self::$dir . '/cache');
        @unlink(self::$dir . '/requests.jsonl');
        $this->logged = [];
    }

    /**
     * One request, as PHP-FPM serves it: the container, the listener and its core built afresh, over the
     * app's `cache.app` and `logger`.
     *
     * @param array<string, mixed> $more Options on top of the bundle's defaults, as the same YAML would set them
     */
    private function visit(string $peer, array $more = []): void
    {
        $logger = new class ($this->logged) extends AbstractLogger {
            /** @param list<array{string, string}> $records */
            public function __construct(private array &$records)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [(string) $level, (string) $message];
            }
        };
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([[
            'api_key' => 'k',
            'base_url' => 'http://127.0.0.1:' . self::$port,
            ...$more,
        ]], $builder);
        $builder->register('cache.app', FilesystemAdapter::class)->setSynthetic(true)->setPublic(true);
        $builder->register('logger', AbstractLogger::class)->setSynthetic(true)->setPublic(true);
        $builder->compile();
        $builder->set('cache.app', new FilesystemAdapter('vpndetection', 0, self::$dir . '/cache'));
        $builder->set('logger', $logger);

        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response('ok');
            }
        };
        $event = new RequestEvent($kernel, new Request(server: ['REMOTE_ADDR' => $peer]), HttpKernelInterface::MAIN_REQUEST);
        $listener->onKernelRequest($event);
        self::assertNull($event->getResponse(), 'a spent quota fails open');
    }

    private function quotaLines(): int
    {
        return count(array_filter(
            $this->logged,
            static fn (array $record): bool => $record[0] === 'error'
                && str_starts_with($record[1], '[vpndetection] quota_exceeded'),
        ));
    }

    private static function lookups(): int
    {
        return count(array_filter(explode("\n", (string) @file_get_contents(self::$dir . '/requests.jsonl'))));
    }

    public function testASpentQuotaIsLoggedOnceAcrossRequestsThroughCacheApp(): void
    {
        foreach ([1, 2, 3] as $_) {
            $this->visit(self::PUBLIC_IP);
        }

        self::assertSame(3, self::lookups(), 'every request asked the API');
        self::assertSame(1, $this->quotaLines(), 'three requests, one error in the app\'s logger');
    }

    public function testWithoutAPoolEachRequestLogsASpentQuota(): void
    {
        foreach ([1, 2, 3] as $_) {
            $this->visit(self::PUBLIC_IP, ['cache_pool' => false]);
        }

        self::assertSame(3, $this->quotaLines(), 'a bound kept per request holds nothing between them');
    }

    public function testAWarningIsGivenOnceAcrossRequestsThroughCacheApp(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'vpndetection-warnings');
        $previous = ini_set('error_log', $log);
        try {
            foreach ([1, 2, 3] as $_) {
                $this->visit(self::PRIVATE_IP);
            }
            self::assertSame(0, self::lookups(), 'a private address is answered locally');
            self::assertSame(1, substr_count((string) file_get_contents($log), 'not a public address'));
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
            @unlink($log);
        }
    }
}
