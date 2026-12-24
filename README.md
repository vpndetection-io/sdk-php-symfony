# [<img src="https://s3.vpndetection.io/vpndetection-public/brand/mark.svg" alt="VPNDetection" height="28"/>](https://vpndetection.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony) VPNDetection Symfony Bundle

[![Packagist](https://img.shields.io/packagist/v/vpndetection/symfony.svg)](https://packagist.org/packages/vpndetection/symfony)
[![license](https://img.shields.io/packagist/l/vpndetection/symfony.svg)](LICENSE)

A Symfony bundle that looks each visitor up before your controller runs, set up in YAML: a VPN, Tor, a proxy or a relay. It is the official one for [VPNDetection](https://vpndetection.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony), and it refuses nobody unless you write a condition.

## Getting Started

```bash
composer require vpndetection/symfony
```

It works with Symfony 6.4, 7 and 8 on PHP 8.2 or newer. Flex leaves this bundle to you, so register it by hand:

```php
// config/bundles.php
VPNDetection\Symfony\VPNDetectionBundle::class => ['all' => true],
```

```yaml
# config/packages/vpndetection.yaml
vpndetection:
    api_key: "%env(default::VPNDETECTION_API_KEY)%"
```

The [console](https://app.vpndetection.io/auth/signup?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony) gives you a key for free, no card asked. Put it in `.env.local` on your machine, and in production in the environment or in Symfony's own vault, with `php bin/console secrets:set VPNDETECTION_API_KEY` before you build the cache.

An insurer's website shows a price for any car you describe to it. That is how customers like it, and it is also how a competitor copies the whole price list overnight, over a VPN and one invented car at a time. So a hidden visitor gets a range:

```php
// src/Controller/QuoteController.php
namespace App\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use VPNDetection\Middleware\Lookup;

final class QuoteController extends AbstractController
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[Route('/quote', name: 'quote', methods: ['POST'])]
    public function quote(?Lookup $vpndetection = null): Response
    {
        $price = 412.60; // your own calculation

        return $this->json(match ($this->decide($vpndetection)) {
            'limit' => ['from' => 400, 'to' => 500],
            default => ['price' => $price],
        });
    }

    private function decide(?Lookup $found): string
    {
        $visitor = $found?->result;
        if ($visitor === null) {
            $this->logger->error('quote given unchecked', ['why' => $found?->error?->kind->value]);

            return 'record';
        }

        return match (true) {
            $visitor->isRelay => 'allow',
            $visitor->isTor, $visitor->isVpn => 'limit',
            default => 'allow',
        };
    }
}
```

**The name of that argument matters.** The bundle leaves what it found in the request attribute `vpndetection`, and Symfony hands it to any controller argument called `$vpndetection`. In a service or a listener, `VPNDetectionListener::lookup($request)` returns the same thing.

`record` gives the full price, since somebody who came for a quote shouldn't pay for our bad day. The line in the log lets you count how often that was. A customer whose iPhone uses iCloud Private Relay sees the full price as well.

Try it without a VPN of your own, in a `WebTestCase`. The address is a server of IVPN's in Singapore, and the lookup is real:

```php
$client = static::createClient();
$client->request('POST', '/quote', server: ['REMOTE_ADDR' => '146.70.236.144']);

self::assertJsonStringEqualsJsonString('{"from": 400, "to": 500}', $client->getResponse()->getContent());
```

## Look nobody up on the other pages

The bundle does its work ahead of the router. That makes a refusal cheap, but it also means a lookup for everybody who opens the home page, or tries a URL that doesn't exist. `skip_paths` takes patterns like those of `access_control`, and with a negative one you name the pages to keep:

```yaml
# config/packages/vpndetection.yaml
vpndetection:
    api_key: "%env(default::VPNDETECTION_API_KEY)%"
    skip_paths: ["^/(?!quote)"]
```

On a skipped page `$vpndetection` is `null`. What a page includes through `forward()` or ESI is the same visitor, and isn't looked up again.

## Name your proxies

The address it asks about is `$request->getClientIp()`. Behind nginx with PHP-FPM that is right from the start. Behind a load balancer, or with an app server such as FrankenPHP behind nginx, it is your own proxy's address until you say so:

```yaml
# config/packages/framework.yaml
framework:
    trusted_proxies: '127.0.0.1,10.0.0.0/8'
```

From Symfony 7.1 the value can be `private_ranges`, and from 7.2 the variable `SYMFONY_TRUSTED_PROXIES` does the same with no YAML. Stay away from `REMOTE_ADDR` as the value unless nobody can get past the proxy. It trusts whoever connects, so a visitor who sends `X-Forwarded-For: 1.1.1.1` is looked up as `1.1.1.1`.

You can tell that a proxy is missing when nobody is ever on a VPN and PHP's error log says, once an hour, that the address "is not a public address". With a CDN in front there is no such line, because the CDN's address is public. For Cloudflare alone, add `client_ip_header: CF-Connecting-IP`, and let no one but Cloudflare reach the server, since the header is believed from anyone. [The visitor's address](https://docs.vpndetection.io/get-started/visitor-address?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony) has the other CDNs.

YAML can't hold a function. If yours needs one, such as `Selectors::xff(2)` to count two proxies from the right, write a factory that returns a `VPNDetectionListener` of your own making, and register it as the service `vpndetection.listener`. It replaces the bundle's.

## Refuse in YAML, make exceptions in PHP

```yaml
# config/packages/vpndetection.yaml
vpndetection:
    api_key: "%env(default::VPNDETECTION_API_KEY)%"
    block_condition: { isTor: true }
```

Tor now gets a JSON `403` on every page that isn't skipped. Inside one condition all terms must hold, as in `{ isVpn: true, location: { country: [SG, HK] } }`. A list, such as `[{ isTor: true }, { isPubproxy: true }]`, refuses whoever matches one of its entries. A `false` is ignored, so [no condition can make an exception](https://docs.vpndetection.io/get-started/web-apps?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony).

A listener can. This one runs after the router, so it knows the route, and it answers in your words. Take `block_condition` out when you add it, or the bundle answers first:

```php
// src/EventListener/NoTor.php
namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use VPNDetection\Symfony\VPNDetectionListener;

#[AsEventListener(priority: 31)]
final class NoTor
{
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $visitor = VPNDetectionListener::lookup($request)?->result;
        if ($visitor?->isTor && !$visitor->isRelay && $request->attributes->get('_route') === 'quote') {
            $event->setResponse(new Response('We give no quotes over Tor.', 403));
        }
    }
}
```

The bundle runs at priority 33 and the router at 32. If you need to know who is logged in, go below the firewall's 8.

## Let Google see your prices

`allow_bots: true` sends the `User-Agent` along when it names a crawler (four different ones an hour for an address, at most). A crawler whose owner vouches for the address is then never refused, and `block_condition: { userAgent: { verdict: spoofed } }` refuses those that borrowed the name. Your plan has to [answer the verdict](https://vpndetection.io/pricing?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony). If it doesn't, nobody is let through by it, and PHP's error log tells you.

## A quote with no answer

The visitor gets in after 2.5 seconds at most, no condition is tried, and `$vpndetection->error` has the reason. `fail_closed: true` turns everybody away instead, which suits [very few pages](https://docs.vpndetection.io/get-started/production?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony). Your own machine still gets in, since a private address is answered without asking us.

The bundle logs `quota_exceeded`, `unauthorized` and `forbidden` as errors to your `logger`, each no more than once a minute, and a passing failure (`network`, `server_error`, `rate_limited`) to PHP's error log. **A key that never arrived** gets one warning there an hour. `default::` keeps the site up while the variable is missing, where a plain `%env(VPNDETECTION_API_KEY)%` answers each page with a 500. So look at **API** > **Keys** in the console once your visitors are back after a deploy. If the key's **Last used** is older than the deploy, PHP didn't see the key, and PHP-FPM is often why, as it hides the server's environment unless its pool says otherwise.

A misspelled option stops `cache:clear`, and so does a condition that would refuse the whole world, such as `{ isVpn: false }`. A value read from `%env()%` is only seen with a request, so open one page as well.

## Share the answers between servers

An answer is good for an hour, and waits in `cache.app` for the visitor's next click. Unless you changed it, that is a folder on the server that asked. With several servers, give them a pool in Redis:

```yaml
# config/packages/cache.yaml
framework:
    cache:
        pools:
            visitors.cache:
                adapter: cache.adapter.redis
```

Then set `cache_pool: visitors.cache` for the bundle. (Symfony looks for Redis on `localhost`, unless `default_redis_provider` in the same file says where it is.) Once you count your visitors in millions a day, [look them up in a file](https://docs.vpndetection.io/get-started/api-or-database?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony) instead.

## Every option

| `vpndetection:` | Default | What it changes |
| --- | --- | --- |
| `api_key` | | your key |
| `skip_paths` | none | paths where nobody is looked up |
| `client_ip_header` | `getClientIp()` | the header with the visitor's address |
| `block_condition` | nobody | whom to refuse |
| `allow_bots` | `false` | let proven crawlers past the condition |
| `fail_closed` | `false` | refuse when no answer comes |
| `timeout`, `retries` | `2.5`, `0` | seconds a visitor may wait, and further attempts |
| `cache_pool` | `cache.app` | where answers stay; `false` forgets them after the request |
| `on_missing_field` | `warn` | what a condition on a field outside your plan does: `warn` in PHP's error log, `ignore`, or `throw` on each request |
| `base_url` | our API | a stand-in, to rehearse a bad day |

## Three values, not two

`$visitor->isHosting` can be `true`, `false` or `null`. The last one means [your plan doesn't answer it](https://docs.vpndetection.io/get-started/plans-and-fields?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony#a-missing-field-is-not-false), and `if` treats it as a no:

```php
if ($visitor->isHosting) { /* never, with a free key */ }
if ($visitor->isHosting === null) { /* always, with a free key */ }
```

## Other Libraries

There are official VPNDetection client libraries available for many languages including PHP, Python, Go, Java, Ruby, and many popular frameworks such as Django, Rails, and Laravel. See our GitHub at https://github.com/vpndetection-io for more.

## About VPNDetection

VPN Detection API: Accurate anonymity detection identifying VPNs, residential proxies, hosting servers, Tor nodes, CDNs, relays and more.

[<picture><source media="(prefers-color-scheme: dark)" srcset="https://s3.vpndetection.io/vpndetection-public/brand/logo-dark.svg"><img src="https://s3.vpndetection.io/vpndetection-public/brand/logo.svg" alt="VPNDetection" height="40"/></picture>](https://vpndetection.io/?utm_source=readme&utm_medium=referral&utm_campaign=sdk-php-symfony)

## License

This project is licensed under the [MIT License](LICENSE).
