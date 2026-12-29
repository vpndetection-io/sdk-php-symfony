<?php

declare(strict_types=1);

namespace VPNDetection\Symfony\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;
use VPNDetection\Client;
use VPNDetection\Middleware\Core;
use VPNDetection\Middleware\Options as MwOptions;
use VPNDetection\Options;
use VPNDetection\Symfony\Selectors;
use VPNDetection\Symfony\VPNDetectionBundle;
use VPNDetection\Symfony\VPNDetectionListener;

/**
 * The listener, driven with real Symfony request events, plus the shared corpus.
 *
 * A request with no REMOTE_ADDR resolves to nothing, and one from 127.0.0.1 is a bogon
 * answered locally. Anything that needs a served answer therefore has to arrive
 * wearing a public address, through a selector.
 */
final class ListenerTest extends TestCase
{
    private const PUBLIC_IP = '45.83.91.1';

    /** An origin that refuses every connection, so an answer can only come from a cache. */
    private const REFUSED = 'http://127.0.0.1:9';

    /** @return array<string, mixed> */
    private static function corpus(): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        return $data['middleware'];
    }

    private static function toIdiom(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map([self::class, 'toIdiom'], $value);
        }
        $out = [];
        foreach ($value as $key => $entry) {
            $out[lcfirst(str_replace('_', '', ucwords((string) $key, '_')))] = self::toIdiom($entry);
        }
        return $out;
    }

    /** @param array<string, mixed> $body */
    private static function serving(array $body, int $status = 200): Stub
    {
        $ip = $body['ip'] ?? self::PUBLIC_IP;
        return new Stub(Stub::lookups([$ip => ['status' => $status, 'body' => $body]]));
    }

    private static function client(Stub $stub): Client
    {
        return new Client(new Options(cache: false, retries: 0, httpClient: $stub->client));
    }

    private static function request(array $headers = [], string $ip = '127.0.0.1'): Request
    {
        $server = ['REMOTE_ADDR' => $ip];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        return new Request(server: $server);
    }

    private static function dispatch(VPNDetectionListener $listener, Request $request): ?Response
    {
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response('ok');
            }
        };
        $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        $listener->onKernelRequest($event);
        return $event->getResponse();
    }

    private static function listener(MwOptions $options, mixed $onBlocked = null): VPNDetectionListener
    {
        return new VPNDetectionListener(new Core($options, Selectors::default()), $onBlocked);
    }

    public function testItRunsBeforeTheRouter(): void
    {
        // Not a taste question: refusing after routing would cost a route match on
        // every blocked request, and any router-priority listener would see one.
        $events = VPNDetectionListener::getSubscribedEvents();
        self::assertSame(['onKernelRequest', 33], $events[KernelEvents::REQUEST]);
    }

    public function testEnrichesTheRequestAndLeavesTheDecisionToTheApp(): void
    {
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $listener = self::listener(new MwOptions(
            client: self::client($stub),
            ipSelector: fn (Request $r): string => self::PUBLIC_IP,
        ));
        $request = self::request();
        self::assertNull(self::dispatch($listener, $request));

        $lookup = VPNDetectionListener::lookup($request);
        self::assertNotNull($lookup);
        self::assertTrue($lookup->result?->isVpn);
        self::assertSame(self::PUBLIC_IP, $lookup->ip);
    }

    public function testBlocksWhenTheConditionMatches(): void
    {
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $listener = self::listener(new MwOptions(
            client: self::client($stub),
            ipSelector: fn (Request $r): string => self::PUBLIC_IP,
            blockCondition: ['isVpn' => true],
        ));
        $response = self::dispatch($listener, self::request());
        self::assertSame(403, $response?->getStatusCode());
        self::assertSame('{"error":"access denied"}', $response?->getContent());
    }

    public function testOnBlockedReplacesTheRefusal(): void
    {
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true, 'vpn' => ['provider' => 'nordvpn']]);
        $listener = self::listener(
            new MwOptions(
                client: self::client($stub),
                ipSelector: fn (Request $r): string => self::PUBLIC_IP,
                blockCondition: ['isVpn' => true],
            ),
            fn (Request $r, $lookup): Response => new JsonResponse(
                ['why' => $lookup->result->vpn->provider],
                451
            ),
        );
        $response = self::dispatch($listener, self::request());
        self::assertSame(451, $response?->getStatusCode());
        self::assertSame('{"why":"nordvpn"}', $response?->getContent());
    }

    public function testASubRequestIsNotClassifiedAgain(): void
    {
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $listener = self::listener(new MwOptions(
            client: self::client($stub),
            ipSelector: fn (Request $r): string => self::PUBLIC_IP,
        ));
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response('ok');
            }
        };
        $event = new RequestEvent($kernel, self::request(), HttpKernelInterface::SUB_REQUEST);
        $listener->onKernelRequest($event);

        // Every forward() and ESI fragment is a sub-request for the SAME visitor, so
        // classifying one would multiply the cost of a single page view.
        self::assertSame([], $stub->calls);
    }

    public function testAFailingLookupLetsTheVisitorThrough(): void
    {
        $failing = self::client(self::serving(['ip' => self::PUBLIC_IP, 'rc' => 'boom'], 500));
        $listener = self::listener(new MwOptions(
            client: $failing,
            ipSelector: fn (Request $r): string => self::PUBLIC_IP,
            blockCondition: ['isVpn' => true],
        ));
        $request = self::request();
        self::assertNull(self::dispatch($listener, $request));
        self::assertNotNull(VPNDetectionListener::lookup($request)?->error);
    }

    public function testAForgedXForwardedForIsIgnoredByDefault(): void
    {
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $listener = self::listener(new MwOptions(client: self::client($stub)));
        $request = self::request(['X-Forwarded-For' => self::PUBLIC_IP]);
        self::dispatch($listener, $request);

        self::assertSame('127.0.0.1', VPNDetectionListener::lookup($request)?->ip);
        self::assertSame([], $stub->calls, 'a bogon is answered locally, so nothing was asked');

        $explicit = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $viaSelector = self::listener(new MwOptions(
            client: self::client($explicit),
            ipSelector: Selectors::xff(),
        ));
        $forged = self::request(['X-Forwarded-For' => self::PUBLIC_IP]);
        self::dispatch($viaSelector, $forged);
        self::assertSame(self::PUBLIC_IP, VPNDetectionListener::lookup($forged)?->ip);
    }

    // The corpus's `failedLookups`, through the listener: the request goes on with nothing attached
    // (or is refused under failClosed), and the failure is said once a minute at its own level.
    public function testAFailedLookupIsSaidAtItsLevelOnceAMinute(): void
    {
        $failed = self::corpus()['failedLookups'];
        self::assertNotEmpty($failed['cases']);
        foreach ($failed['cases'] as $case) {
            foreach ([false, true] as $closed) {
                $why = "{$case['name']}, " . ($closed ? 'failClosed' : 'fail open');
                $errors = $warnings = [];
                $stub = new Stub(Stub::lookups([self::PUBLIC_IP => [
                    'status' => $case['status'], 'headers' => $case['headers'], 'body' => $case['body'],
                ]]));
                $listener = self::listener(new MwOptions(
                    client: self::client($stub),
                    blockCondition: self::toIdiom($failed['condition']),
                    failClosed: $closed,
                    onWarn: function (string $m) use (&$warnings): void {
                        $warnings[] = $m;
                    },
                    onError: function (string $m) use (&$errors): void {
                        $errors[] = $m;
                    },
                ));
                for ($i = 0; $i < 4; $i++) {
                    $request = self::request([], self::PUBLIC_IP);
                    self::assertSame($closed ? 403 : null, self::dispatch($listener, $request)?->getStatusCode(), $why);
                    $found = VPNDetectionListener::lookup($request);
                    self::assertNotNull($found?->error, $why);
                    self::assertNull($found->result, $why);
                }
                foreach (['error' => $errors, 'warn' => $warnings] as $level => $lines) {
                    $want = ($case['log']['level'] ?? null) === $level ? 1 : 0;
                    self::assertCount($want, $lines, "{$why}: {$level}");
                    foreach ($lines as $line) {
                        self::assertStringContainsString("a lookup raised {$case['log']['names']}", $line, $why);
                    }
                }
            }
        }
    }

    public function testALongAgentIsCutSoARefusedVisitorStaysRefused(): void
    {
        $long = self::corpus()['longAgent'];
        foreach ($long['agents'] as $agent) {
            $header = $agent['prefix'] . str_repeat($agent['repeat'], $agent['times']);
            $stub = self::serving(['ip' => $long['ip'], 'is_vpn' => true]);
            $listener = self::listener(new MwOptions(
                client: self::client($stub),
                blockCondition: self::toIdiom($long['condition']),
                allowBots: true,
                onMissingField: 'ignore',
            ));

            $response = self::dispatch($listener, self::request(['User-Agent' => $header], $long['ip']));

            self::assertSame(403, $response?->getStatusCode());
            self::assertCount($long['expect']['requests'], $stub->requests);
            parse_str($stub->requests[0]->getUri()->getQuery(), $query);
            self::assertSame(substr($header, 0, $agent['sentBytes']), $query['user_agent'] ?? null);
        }
    }

    public function testTheWarningNamesAZonedAddressWithoutItsZone(): void
    {
        $zoned = self::corpus()['bogonWarning']['zoned'];
        $warnings = [];
        $stub = new Stub();
        $listener = self::listener(new MwOptions(
            client: self::client($stub),
            ipSelector: Selectors::header('X-Client-IP'),
            onWarn: function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            },
        ));

        self::dispatch($listener, self::request(['X-Client-IP' => $zoned['ip']], self::PUBLIC_IP));

        self::assertCount(1, $warnings);
        self::assertStringContainsString("as {$zoned['names']}, which", $warnings[0]);
        self::assertStringNotContainsString('forged', $warnings[0]);
    }

    public function testCorpusConditions(): void
    {
        // Decoded with objects too, so a detail served as `{}` is not sent as `[]`.
        $wire = json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            false,
            512,
            JSON_THROW_ON_ERROR
        )->middleware->conditions;
        foreach (self::corpus()['conditions'] as $i => $case) {
            $why = "{$case['name']}: {$case['why']}";
            $ip = $case['bogon'] ?? $case['body']['ip'];
            $stub = self::serving(isset($case['body']) ? (array) $wire[$i]->body : ['ip' => $ip]);
            $warnings = [];
            $listener = self::listener(new MwOptions(
                client: self::client($stub),
                ipSelector: fn (Request $r) => $ip,
                blockCondition: self::toIdiom($case['condition']),
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $response = self::dispatch($listener, self::request());
            self::assertSame($case['expect']['blocked'] ? 403 : null, $response?->getStatusCode(), $why);

            $reported = array_values(array_filter(
                $warnings,
                static fn (string $m): bool => str_contains($m, 'does not include')
            ));
            self::assertCount($case['expect']['missing'] === [] ? 0 : 1, $reported, $why);
        }
    }

    /**
     * The free plan leaves out the AS's `type` and `isBot`: a condition on either is warned about by its
     * path and never blocks, while the same condition on an answer that serves it blocks.
     */
    public function testAMemberAKeylessAnswerLeavesOutIsReportedAndNeverBlocks(): void
    {
        $asn = [
            'asn' => 9009, 'name' => 'M247 Europe SRL', 'domain' => 'm247global.com',
            'prefix' => '146.70.116.0/24', 'country' => 'US', 'rpki_status' => 'valid',
        ];
        $free = ['ip' => self::PUBLIC_IP, 'is_vpn' => false, 'asn' => $asn];
        $paid = ['ip' => self::PUBLIC_IP, 'is_vpn' => false, 'is_bot' => true, 'asn' => [...$asn, 'type' => 'hosting']];
        $cases = [
            'asn.type' => [['asn' => ['type' => ['hosting', 'business']]], 'blockCondition names asn.type,'],
            "asn.type ''" => [['asn' => ['type' => ['', 'hosting']]], 'blockCondition names asn.type,'],
            'isBot' => [['isBot' => true], 'blockCondition names isBot,'],
        ];
        foreach ($cases as $name => [$condition, $message]) {
            foreach ([[$free, null, 1], [$paid, 403, 0]] as [$body, $status, $warned]) {
                $warnings = [];
                $listener = self::listener(new MwOptions(
                    client: self::client(self::serving($body)),
                    ipSelector: fn (Request $r) => self::PUBLIC_IP,
                    blockCondition: $condition,
                    onWarn: function (string $m) use (&$warnings): void {
                        $warnings[] = $m;
                    },
                ));
                $why = $name . (isset($body['is_bot']) ? ' on an answer that serves it' : ' on the free plan');
                self::assertSame($status, self::dispatch($listener, self::request())?->getStatusCode(), $why);
                self::assertCount($warned, $warnings, $why);
                if ($warned > 0) {
                    self::assertStringContainsString($message, $warnings[0], $why);
                }
            }
        }
    }

    /**
     * An answer that leaves out `is_vpn` (it reads null): a condition on `isVpn` is warned about and
     * never blocks, while the same condition on an answer that serves it blocks.
     */
    public function testAnIsVpnTheAnswerLeavesOutIsReportedAndNeverBlocks(): void
    {
        $basics = ['ip' => self::PUBLIC_IP, 'is_relay' => false, 'is_tor' => false];
        $served = ['ip' => self::PUBLIC_IP, 'is_vpn' => true];
        foreach ([[$basics, null, 1], [$served, 403, 0]] as [$body, $status, $warned]) {
            $warnings = [];
            $listener = self::listener(new MwOptions(
                client: self::client(self::serving($body)),
                ipSelector: fn (Request $r) => self::PUBLIC_IP,
                blockCondition: ['isVpn' => true],
                onWarn: function (string $m) use (&$warnings): void {
                    $warnings[] = $m;
                },
            ));
            $why = isset($body['is_vpn']) ? 'on an answer that serves it' : 'on an answer that leaves it out';
            self::assertSame($status, self::dispatch($listener, self::request())?->getStatusCode(), $why);
            self::assertCount($warned, $warnings, $why);
            if ($warned > 0) {
                self::assertStringContainsString('blockCondition names isVpn,', $warnings[0], $why);
            }
        }
    }

    /**
     * A capped lookup is a failed lookup: the request passes with nothing attached and no condition
     * evaluated (one on a member the basics lack would throw under `on_missing_field` throw),
     * `fail_closed` refuses it, and an error-level message naming quota_exceeded goes out once however
     * many requests are capped. An uncapped request logs nothing.
     */
    public function testACappedLookupIsAFailedLookupLoggedAtErrorLevel(): void
    {
        $case = self::corpus()['capped'];
        $capped = (array) json_decode(
            (string) file_get_contents(__DIR__ . '/../testdata/testdata.json'),
            false,
            512,
            JSON_THROW_ON_ERROR
        )->middleware->capped->body;

        foreach ([false, true] as $failClosed) {
            $logged = [];
            $stub = self::serving($capped);
            $listener = self::listener(new MwOptions(
                client: new Client(new Options(cache: false, retries: 3, httpClient: $stub->client)),
                ipSelector: fn (Request $r): string => $capped['ip'],
                blockCondition: self::toIdiom($case['condition']),
                failClosed: $failClosed,
                onMissingField: 'throw',
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));
            $why = $failClosed ? 'fail_closed' : 'fail open';

            foreach ([1, 2, 3] as $n) {
                $request = self::request();
                $response = self::dispatch($listener, $request);
                $lookup = VPNDetectionListener::lookup($request);

                self::assertSame($failClosed ? 403 : null, $response?->getStatusCode(), "{$why}: request {$n}");
                self::assertNull($lookup?->result, "{$why}: nothing is attached");
                self::assertSame('quota_exceeded', $lookup?->error?->kind->value, $why);
                self::assertTrue($lookup?->error?->result?->capReached, "{$why}: the error carries the basics");
            }
            self::assertCount(3, $stub->calls, "{$why}: a capped answer is never retried");
            self::assertCount(1, $logged, "{$why}: one message however many requests are capped");
            self::assertStringContainsString($case['expect']['log']['names'], $logged[0], $why);
        }

        $logged = [];
        $uncapped = self::listener(new MwOptions(
            client: self::client(self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => false, 'cap_reached' => false])),
            ipSelector: fn (Request $r): string => self::PUBLIC_IP,
            blockCondition: ['isVpn' => true],
            onError: function (string $m) use (&$logged): void {
                $logged[] = $m;
            },
        ));
        self::assertNull(self::dispatch($uncapped, self::request()));
        self::assertSame([], $logged, 'an uncapped request logs nothing');
    }

    /**
     * The bundle sends a capped lookup's message to the app's `logger` service at error level, and
     * to PHP's error log where the app has none.
     */
    public function testTheBundleLogsACappedLookupToTheAppsLoggerAtErrorLevel(): void
    {
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var list<array{string, string}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [(string) $level, (string) $message];
            }
        };
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([[
            'client_ip_header' => 'CF-Connecting-IP',
        ]], $builder);
        $builder->register('logger', \Psr\Log\LoggerInterface::class)->setSynthetic(true)->setPublic(true);
        $builder->register('test.client', Client::class)->setSynthetic(true)->setPublic(true);
        $builder->getDefinition('vpndetection.listener')->getArgument(0)->getArgument(0)
            ->replaceArgument(0, new Reference('test.client'));
        $builder->compile();
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_relay' => false, 'is_tor' => false, 'cap_reached' => true]);
        $builder->set('test.client', self::client($stub));
        $builder->set('logger', $logger);

        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);
        foreach ([1, 2] as $n) {
            self::assertNull(self::dispatch($listener, self::request(['CF-Connecting-IP' => self::PUBLIC_IP])), "request {$n}");
        }

        self::assertCount(1, $logger->records, 'one message');
        self::assertSame('error', $logger->records[0][0]);
        self::assertStringContainsString('quota_exceeded', $logger->records[0][1]);
    }

    /**
     * The bundle's wiring, compiled for real.
     *
     * A YAML key that silently produces no selector, or one the container cannot
     * instantiate, looks identical to a working config until the first request.
     */
    public function testTheBundleCompilesAndWiresTheConfiguredSelector(): void
    {
        foreach ([null, 'CF-Connecting-IP'] as $header) {
            $builder = new ContainerBuilder();
            $bundle = new VPNDetectionBundle();
            $config = ['api_key' => 'k', 'client_ip_header' => $header];
            $instanceof = [];
            $bundle->loadExtension($config, new ContainerConfigurator(
                $builder,
                new PhpFileLoader($builder, new FileLocator()),
                $instanceof,
                __DIR__,
                'vpndetection'
            ), $builder);
            $builder->compile();

            $listener = $builder->get('vpndetection.listener');
            self::assertInstanceOf(VPNDetectionListener::class, $listener);
        }
    }

    /**
     * A condition as `config/packages/vpndetection.yaml` gives it, through the bundle's
     * own config tree and container. Every other test builds the core by hand, so a key
     * the bundle dropped on its way to the core would pass them all.
     */
    public function testAConfiguredConditionRefusesTheRequest(): void
    {
        $builder = new ContainerBuilder();
        // What the kernel sets before it loads any bundle's configuration.
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([[
            'block_condition' => ['isVpn' => true],
            'client_ip_header' => 'CF-Connecting-IP',
        ]], $builder);
        // The one thing YAML cannot name is the client answering, which is the stub here.
        $builder->register('test.client', Client::class)->setSynthetic(true)->setPublic(true);
        $builder->getDefinition('vpndetection.listener')->getArgument(0)->getArgument(0)
            ->replaceArgument(0, new Reference('test.client'));
        $builder->compile();
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $builder->set('test.client', self::client($stub));

        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);
        $response = self::dispatch($listener, self::request(['CF-Connecting-IP' => self::PUBLIC_IP]));

        self::assertSame(403, $response?->getStatusCode());
        self::assertCount(1, $stub->calls);
    }

    /** Some proxies write a visitor's address with its port. Through the bundle's own config and container. */
    public function testAVisitorsAddressWrittenWithItsPortIsStillRefused(): void
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([[
            'block_condition' => ['isVpn' => true],
            'client_ip_header' => 'CF-Connecting-IP',
        ]], $builder);
        $builder->register('test.client', Client::class)->setSynthetic(true)->setPublic(true);
        $builder->getDefinition('vpndetection.listener')->getArgument(0)->getArgument(0)
            ->replaceArgument(0, new Reference('test.client'));
        $builder->compile();
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $builder->set('test.client', self::client($stub));
        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);

        $response = self::dispatch($listener, self::request(['CF-Connecting-IP' => self::PUBLIC_IP . ':51234']));

        self::assertSame(403, $response?->getStatusCode());
        self::assertSame(['/' . self::PUBLIC_IP], $stub->calls);
    }

    /**
     * `skip_paths` as `config/packages/vpndetection.yaml` gives it: a matching path is
     * never looked up and carries no answer, and any other path still is.
     */
    public function testAConfiguredSkipPathIsNeverLookedUp(): void
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([[
            'client_ip_header' => 'CF-Connecting-IP',
            'skip_paths' => ['^/healthz', '^/assets/'],
        ]], $builder);
        $builder->register('test.client', Client::class)->setSynthetic(true)->setPublic(true);
        $builder->getDefinition('vpndetection.listener')->getArgument(0)->getArgument(0)
            ->replaceArgument(0, new Reference('test.client'));
        $builder->compile();
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        $builder->set('test.client', self::client($stub));
        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);

        foreach (['/healthz', '/healthz/db', '/assets/app.css'] as $path) {
            $request = Request::create($path, server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => self::PUBLIC_IP]);
            self::assertNull(self::dispatch($listener, $request));
            self::assertNull(VPNDetectionListener::lookup($request));
        }
        self::assertCount(0, $stub->calls);

        $request = Request::create('/checkout', server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => self::PUBLIC_IP]);
        self::dispatch($listener, $request);
        self::assertTrue(VPNDetectionListener::lookup($request)?->result?->isVpn);
        self::assertCount(1, $stub->calls);
    }

    /**
     * Under PHP-FPM the container, and the client in it, is built for every request,
     * so only the framework's pool carries an answer from one request to the next.
     * Another client sharing the pool writes the answer, and the bundle's own client
     * reaches only an origin that refuses it: it can answer from the pool alone.
     */
    public function testTheBundleKeepsAnswersInTheFrameworksPool(): void
    {
        $pool = new ArrayAdapter();
        $stub = self::serving(['ip' => self::PUBLIC_IP, 'is_vpn' => true]);
        (new Client(new Options(
            apiKey: 'k',
            baseUrl: self::REFUSED,
            cacheStore: new Psr16Cache($pool),
            httpClient: $stub->client,
        )))->lookup(self::PUBLIC_IP);
        $config = ['api_key' => 'k', 'base_url' => self::REFUSED, 'client_ip_header' => 'CF-Connecting-IP'];

        foreach ([[], ['cache_pool' => 'cache.app']] as $pooled) {
            $request = self::request(['CF-Connecting-IP' => self::PUBLIC_IP]);
            self::dispatch(self::compiled([...$config, ...$pooled], $pool), $request);
            self::assertTrue(VPNDetectionListener::lookup($request)?->result?->isVpn);
        }
        self::assertCount(1, $stub->calls);

        $request = self::request(['CF-Connecting-IP' => self::PUBLIC_IP]);
        self::dispatch(self::compiled([...$config, 'cache_pool' => false], $pool), $request);
        self::assertNull(VPNDetectionListener::lookup($request)?->result);
        self::assertNotNull(VPNDetectionListener::lookup($request)?->error);
    }

    public function testANamedPoolThatDoesNotExistIsRefused(): void
    {
        $this->expectException(ServiceNotFoundException::class);
        self::compiled(['cache_pool' => 'app.missing'], new ArrayAdapter());
    }

    /** @param array<string, mixed> $config */
    private static function compiled(array $config, ArrayAdapter $pool): VPNDetectionListener
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        (new VPNDetectionBundle())->getContainerExtension()->load([$config], $builder);
        $builder->register('cache.app', ArrayAdapter::class)->setSynthetic(true)->setPublic(true);
        $builder->compile();
        $builder->set('cache.app', $pool);
        $listener = $builder->get('vpndetection.listener');
        self::assertInstanceOf(VPNDetectionListener::class, $listener);
        return $listener;
    }

    public function testASkipPathThatIsNotARegularExpressionIsRefused(): void
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);
        (new VPNDetectionBundle())->getContainerExtension()->load([['skip_paths' => ['^/(unclosed']]], $builder);
    }

    /**
     * A key past its quota is refused with a `429` `quota_exceeded`, no `Retry-After` and no answer to
     * carry: a failed lookup like a capped one. The request passes with nothing attached and no
     * condition evaluated, `fail_closed` refuses it, and an error-level message naming quota_exceeded
     * goes out once however many requests are refused. Any other failure logs nothing.
     */
    public function testASpentQuotaIsAFailedLookupLoggedAtErrorLevel(): void
    {
        $case = self::corpus()['quotaSpent'];
        self::assertSame(429, $case['status']);
        self::assertSame([], $case['headers'], 'a spent quota carries no Retry-After');
        $ip = '146.70.116.130';

        foreach ([false, true] as $failClosed) {
            $logged = [];
            $stub = new Stub(Stub::lookups([$ip => [
                'status' => $case['status'], 'headers' => $case['headers'], 'body' => $case['body'],
            ]]));
            $listener = self::listener(new MwOptions(
                client: new Client(new Options(cache: false, retries: 3, httpClient: $stub->client)),
                ipSelector: fn (Request $r): string => $ip,
                blockCondition: self::toIdiom($case['condition']),
                failClosed: $failClosed,
                onMissingField: 'throw',
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));
            $why = $failClosed ? 'fail_closed' : 'fail open';

            foreach ([1, 2, 3] as $n) {
                $request = self::request();
                $response = self::dispatch($listener, $request);
                $lookup = VPNDetectionListener::lookup($request);

                self::assertSame($failClosed ? 403 : null, $response?->getStatusCode(), "{$why}: request {$n}");
                self::assertNull($lookup?->result, "{$why}: nothing is attached");
                self::assertSame('quota_exceeded', $lookup?->error?->kind->value, $why);
                self::assertNull($lookup?->error?->result, "{$why}: a spent quota carries no answer");
            }
            self::assertCount(3, $stub->calls, "{$why}: a spent quota is never retried");
            self::assertCount(1, $logged, "{$why}: one message however many requests are refused");
            self::assertStringContainsString($case['expect']['log']['names'], $logged[0], $why);
        }
    }

    // Nor a refused key, which is an error of its own.
    public function testAFailureThatIsNotAQuotaLogsNothingAtErrorLevel(): void
    {
        foreach ([
            'an outage' => [500, [], ['error' => 'boom']],
            'a throttle' => [429, ['Retry-After' => '1'], ['error' => 'slow down']],
        ] as $why => [$status, $headers, $body]) {
            $logged = [];
            $stub = new Stub(Stub::lookups(['146.70.116.130' => ['status' => $status, 'headers' => $headers, 'body' => $body]]));
            $listener = self::listener(new MwOptions(
                client: self::client($stub),
                ipSelector: fn (Request $r): string => '146.70.116.130',
                blockCondition: ['isVpn' => true],
                onError: function (string $m) use (&$logged): void {
                    $logged[] = $m;
                },
            ));

            self::assertNull(self::dispatch($listener, self::request()), $why);
            self::assertSame([], $logged, $why);
        }
    }

    /** A condition on the new ISP proxy flag blocks a served ISP proxy through the listener, and passes any other. */
    public function testAConditionOnIsIspproxyBlocksAServedIspProxy(): void
    {
        $proxy = [
            'ip' => self::PUBLIC_IP, 'is_vpn' => false, 'is_ispproxy' => true,
            'ispproxy' => ['provider' => 'brightdata', 'provider_name' => 'Bright Data',
                'first_seen' => '2026-12-01', 'last_seen' => '2026-12-03', 'confidence' => 'high'],
        ];
        $other = ['ip' => self::PUBLIC_IP, 'is_vpn' => false, 'is_ispproxy' => false, 'ispproxy' => new \stdClass()];
        foreach ([['isIspproxy' => true], ['ispproxy' => ['confidence' => ['high', 'medium']]]] as $condition) {
            foreach ([[$proxy, 403], [$other, null]] as [$body, $status]) {
                $warnings = [];
                $listener = self::listener(new MwOptions(
                    client: self::client(self::serving($body)),
                    ipSelector: fn (Request $r): string => self::PUBLIC_IP,
                    blockCondition: $condition,
                    onWarn: function (string $m) use (&$warnings): void {
                        $warnings[] = $m;
                    },
                ));
                $why = json_encode($condition) . ($status === 403 ? ' on an ISP proxy' : ' on any other');
                self::assertSame($status, self::dispatch($listener, self::request())?->getStatusCode(), $why);
                self::assertSame([], $warnings, "{$why}: no plan gap");
            }
        }
    }

    public function testCorpusRefusesAConditionThatConstrainsNothing(): void
    {
        foreach (self::corpus()['invalidConditions'] as $case) {
            $refused = false;
            try {
                self::listener(new MwOptions(blockCondition: self::toIdiom($case['condition'])));
            } catch (\InvalidArgumentException $e) {
                $refused = str_contains($e->getMessage(), 'constrains nothing');
            }
            self::assertTrue($refused, "{$case['name']}: {$case['why']}");
        }
    }
}
