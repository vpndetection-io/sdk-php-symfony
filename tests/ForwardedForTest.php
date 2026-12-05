<?php

declare(strict_types=1);

namespace VPNDetection\Symfony\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use VPNDetection\Client;
use VPNDetection\Middleware\Core;
use VPNDetection\Middleware\Options as MwOptions;
use VPNDetection\Options;
use VPNDetection\Symfony\Selectors;
use VPNDetection\Symfony\VPNDetectionListener;

/**
 * A repeated `X-Forwarded-For` is one list (RFC 9110, section 5.3): the visitor's own line first, the
 * proxy's second, and the depth-1 selector must pick the proxy's entry, which is the last of both lines
 * joined. Read from the first line alone, the visitor's forged address would stand in for the proxy's.
 *
 * Both addresses here are public: a documentation address is a bogon, answered locally with no lookup,
 * so a test using one could not tell which entry was picked.
 */
final class ForwardedForTest extends TestCase
{
    private const FORGED = '1.2.3.4';
    private const PROXIED = '45.83.91.1';

    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        self::$port = random_int(20000, 60000);
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/xff-app.php'],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', self::$port);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(50_000);
        }
        self::fail('the listener never listened');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    /**
     * Two `X-Forwarded-For` lines on one socket, through `php -S` and Symfony's own `Request::createFromGlobals()`.
     * PHP's server joins the lines with a comma before any framework reads them, which is what makes
     * this green; the header bag below is the path that keeps them apart.
     */
    public function testTwoLinesOverASocketReachTheSelectorAsOneList(): void
    {
        $answer = $this->get(['X-Forwarded-For: ' . self::FORGED, 'X-Forwarded-For: ' . self::PROXIED]);

        self::assertSame(self::PROXIED, $answer['resolved'], "the proxy's entry, never the visitor's");
        self::assertSame(['/' . self::PROXIED], $answer['asked'], 'the proxy was the address looked up');
    }

    public function testOneLineOverASocketStillReadsItsLastEntryAtDepthOne(): void
    {
        $answer = $this->get(['X-Forwarded-For: ' . self::FORGED . ', ' . self::PROXIED]);

        self::assertSame(self::PROXIED, $answer['resolved']);
    }

    /**
     * A request whose header bag holds the two lines apart, as a bag built from a PSR-7 request or a
     * runtime that hands them over one by one does: `get()` returns the first, so the selector read the
     * visitor's forged line.
     */
    public function testALineKeptApartInTheHeaderBagIsReadAsOneList(): void
    {
        $stub = new Stub(Stub::lookups([
            self::PROXIED => ['status' => 200, 'body' => ['ip' => self::PROXIED, 'is_vpn' => false]],
            self::FORGED => ['status' => 200, 'body' => ['ip' => self::FORGED, 'is_vpn' => false]],
        ]));
        $client = new Client(new Options(cache: false, retries: 0, httpClient: $stub->client));
        $listener = new VPNDetectionListener(
            new Core(new MwOptions(client: $client, ipSelector: Selectors::xff(1)), Selectors::default()),
        );
        $request = new Request(server: ['REMOTE_ADDR' => '127.0.0.1']);
        $request->headers->set('X-Forwarded-For', [self::FORGED, self::PROXIED]);
        self::assertSame([self::FORGED, self::PROXIED], $request->headers->all('x-forwarded-for'), 'two lines, not one');

        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response('ok');
            }
        };
        $listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));

        self::assertSame(self::PROXIED, VPNDetectionListener::lookup($request)?->ip);
        self::assertSame(['/' . self::PROXIED], $stub->calls);
    }

    public function testAHeaderTheRequestLacksIsNull(): void
    {
        $request = new Request(server: ['REMOTE_ADDR' => '127.0.0.1']);

        self::assertSame('127.0.0.1', (Selectors::xff(1))($request), 'no list falls back to the framework address');
        self::assertSame('127.0.0.1', (Selectors::header('CF-Connecting-IP'))($request));
    }

    /**
     * @param list<string> $lines Raw header lines.
     * @return array{resolved: ?string, asked: list<string>}
     */
    private function get(array $lines): array
    {
        $socket = fsockopen('127.0.0.1', self::$port, $errno, $error, 5);
        self::assertNotFalse($socket, "connect: {$error}");
        fwrite($socket, "GET / HTTP/1.1\r\nHost: app\r\n" . implode("\r\n", $lines) . "\r\nConnection: close\r\n\r\n");
        $raw = (string) stream_get_contents($socket);
        fclose($socket);
        self::assertStringStartsWith('HTTP/1.1 200', $raw);
        [, $body] = explode("\r\n\r\n", $raw, 2);
        /** @var array{resolved: ?string, asked: list<string>} $answer */
        $answer = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        return $answer;
    }
}
