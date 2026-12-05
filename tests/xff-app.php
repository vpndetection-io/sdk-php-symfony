<?php

declare(strict_types=1);

// The listener behind `php -S`, for a test that sends a request carrying two X-Forwarded-For lines
// over a socket. The request is Symfony's own `Request::createFromGlobals()`, read from the server's
// globals, and the lookup goes to a stand-in HTTP client that records the address it was asked about.
// It answers what the listener resolved and what was asked, as JSON.

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Psr\Http\Message\RequestInterface;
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

require __DIR__ . '/../vendor/autoload.php';

$asked = [];
$handler = static function (RequestInterface $request) use (&$asked) {
    $path = $request->getUri()->getPath();
    $asked[] = $path;
    return Create::promiseFor(new PsrResponse(
        200,
        ['Content-Type' => 'application/json'],
        json_encode(['ip' => ltrim($path, '/'), 'is_vpn' => false], JSON_THROW_ON_ERROR),
    ));
};
$client = new Client(new Options(
    cache: false,
    retries: 0,
    httpClient: new GuzzleClient(['handler' => HandlerStack::create($handler)]),
));
$listener = new VPNDetectionListener(
    new Core(new MwOptions(client: $client, ipSelector: Selectors::xff(1)), Selectors::default()),
);

$kernel = new class implements HttpKernelInterface {
    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        return new Response('ok');
    }
};
$request = Request::createFromGlobals();
$listener->onKernelRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));

header('Content-Type: application/json');
echo json_encode(['resolved' => VPNDetectionListener::lookup($request)?->ip, 'asked' => $asked]);
