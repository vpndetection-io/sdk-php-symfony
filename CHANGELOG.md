# Changelog

What each release changed for you, newest first. Each line is a commit's summary, linked to its full description and diff. Releases before 2.0.4 are described by their release commits.

## 3.1.0 - 2027-01-01

### Features

- Require PHP 8.3 and vpndetection 5.6.0 so filtered lists of rules still block ([`f511662`](https://github.com/vpndetection-io/sdk-php-symfony/commit/f5116621d8e4c17d4deed708a50b4e44f3d237de))

### Fixes

- Allow a JSON environment variable to supply one rule in a list ([`639be74`](https://github.com/vpndetection-io/sdk-php-symfony/commit/639be74405f5cc555241b15b5b7cd63174b29f89))

## 3.0.18 - 2026-12-31

### Fixes

- Require vpndetection 5.5.2: an any-of entry that names nothing no longer blocks ([`f1f45fc`](https://github.com/vpndetection-io/sdk-php-symfony/commit/f1f45fcadb3f8c18bbc29f8bef1090f968b213ba))
- Take an empty timeout or retries setting as the default ([`c05638c`](https://github.com/vpndetection-io/sdk-php-symfony/commit/c05638cfe66bcb53712a8a826cfc74afa0e3c9ff))

## 3.0.17 - 2026-12-29

### Fixes

- Require vpndetection 5.5.1: a visitor's address written with its port is read ([`97eb0ee`](https://github.com/vpndetection-io/sdk-php-symfony/commit/97eb0eecc2cb5b3183e79aefe148a7fa9d8a3b8c))

## 3.0.16 - 2026-12-28

### Features

- Require vpndetection 5.5.0: match on proxies, five more crawlers, long batch lines ([`5048486`](https://github.com/vpndetection-io/sdk-php-symfony/commit/50484860c07d310afd4c49cac69e266cf2d223a3))

## 3.0.15 - 2026-12-27

### Fixes

- Require vpndetection 5.4.3: a base URL no request can be sent to stops the app, not the check ([`000700a`](https://github.com/vpndetection-io/sdk-php-symfony/commit/000700ad556a55b3a90e4caf397dc7903c943b86))

## 3.0.14 - 2026-12-27

### Fixes

- Require vpndetection 5.4.2: recognize 4 more crawlers, log a base URL that answers 404, and keep secrets out of errors ([`607d9a7`](https://github.com/vpndetection-io/sdk-php-symfony/commit/607d9a71cb5c8cc8d8f415c94fa882f08618d486))

## 3.0.13 - 2026-12-26

### Fixes

- Keep a setting read from the environment: timeout, retries, fail_closed and allow_bots ([`5507cfb`](https://github.com/vpndetection-io/sdk-php-symfony/commit/5507cfba1cdfec4c7e8f2cdf6b08e9796147499a))
- Refuse a negative timeout or retries when the container is built ([`4d3782e`](https://github.com/vpndetection-io/sdk-php-symfony/commit/4d3782eab2e213045a6ccd5489b13d72570b2904))

## 3.0.12 - 2026-12-26

### Fixes

- Require vpndetection 5.4.1: recognize 8 more crawlers, and refuse an answer missing a required member ([`b964e36`](https://github.com/vpndetection-io/sdk-php-symfony/commit/b964e36a80fa9d89fb643f01af9cf58f767598d5))

## 3.0.11 - 2026-12-25

### Features

- Require vpndetection 5.4.0: text that is no IP address is refused, and Lookup says when an agent was withheld ([`f05ef81`](https://github.com/vpndetection-io/sdk-php-symfony/commit/f05ef81f1ed7ecdf8bfc3cf1a47e119b8c7ba4d6))

## 3.0.10 - 2026-12-24

### Features

- Require vpndetection 5.3.0: a refused key and a failed lookup are logged, and a long User-Agent no longer gets past a block ([`2f05dc8`](https://github.com/vpndetection-io/sdk-php-symfony/commit/2f05dc8c21d54baa70326e9675bd31904d1952de))

### Fixes

- Refuse at cache:clear a block_condition that constrains nothing ([`5901228`](https://github.com/vpndetection-io/sdk-php-symfony/commit/5901228c6ab8717c75ce85b78fff2af379c169ce))

## 3.0.9 - 2026-12-23

### Fixes

- Require vpndetection 5.2.7: allowBots remembers only a public address ([`c6f0795`](https://github.com/vpndetection-io/sdk-php-symfony/commit/c6f07959737bedd023cdfd0bf7913fc77e6df859))

## 3.0.8 - 2026-12-22

### Fixes

- Require vpndetection 5.2.6: zoned addresses, and one private warning ([`503c1af`](https://github.com/vpndetection-io/sdk-php-symfony/commit/503c1af77680eb3fe833e0a94f14090a4b079d0c))

## 3.0.7 - 2026-12-21

### Fixes

- Require vpndetection 5.2.5: a NaN bound is refused when built ([`68f3ead`](https://github.com/vpndetection-io/sdk-php-symfony/commit/68f3ead39fae50f0bcc3b5c9e94648ffa0a24266))

## 3.0.6 - 2026-12-19

### Fixes

- Require vpndetection 5.2.4: guzzle 7.19.1 or 8.8.1 ([`ee8b5d3`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ee8b5d316ab6390f711a3796c7a5f73e4a4ff1fe))

## 3.0.5 - 2026-12-07

### Fixes

- Require vpndetection/vpndetection 5.2.3: a spent quota is logged once a minute, and warnings once an hour, across requests ([`6228695`](https://github.com/vpndetection-io/sdk-php-symfony/commit/622869566724f1364beb6e6d7d03a5a625734ffb))

## 3.0.4 - 2026-12-06

### Fixes

- Require vpndetection/vpndetection 5.2.2: a bad batch entry or build is refused ([`6150e84`](https://github.com/vpndetection-io/sdk-php-symfony/commit/6150e84efa153ffe6a815b616428e5b2f10f850c))

## 3.0.3 - 2026-12-05

### Fixes

- Require vpndetection 5.2.1: a NaN or infinite cache TTL is refused ([`ee783d8`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ee783d8dacb081e8b6e69394ccc45a9ab19a27c2))

## 3.0.2 - 2026-12-05

### Features

- Require vpndetection 5.2.0: ISP proxy flags, and a spent quota logged once a minute ([`3f72475`](https://github.com/vpndetection-io/sdk-php-symfony/commit/3f724757d0f9f93d322f22bb250cad5a9fa18cf7))

### Fixes

- Read a repeated X-Forwarded-For as one list ([`cb5af35`](https://github.com/vpndetection-io/sdk-php-symfony/commit/cb5af355b5c12907119df072e3567d247fe1ce98))

## 3.0.1 - 2026-11-29

### Features

- Require vpndetection 5.1.0: a capped answer raises CapReachedException ([`0018119`](https://github.com/vpndetection-io/sdk-php-symfony/commit/001811923c477715a0a1a9bb09f7fe26d75c3e2d))

## 3.0.0 - 2026-11-29

### Breaking changes

- Require vpndetection 5.0.0: a capped lookup is a failed lookup, logged at error level ([`db24ced`](https://github.com/vpndetection-io/sdk-php-symfony/commit/db24ced41511506b8af8d64661ef6dda28cde834))

## 2.4.7 - 2026-11-29

### Features

- Require vpndetection/vpndetection 4.23.0: an answer without is_vpn reads ([`b6f4a2e`](https://github.com/vpndetection-io/sdk-php-symfony/commit/b6f4a2eb708bd9d07aba3813618f76cdcfdbbbd1))

## 2.4.6 - 2026-11-27

### Features

- Require vpndetection/vpndetection 4.22.0: a keyless answer without the AS's type reads ([`e6315fa`](https://github.com/vpndetection-io/sdk-php-symfony/commit/e6315fa30ebbce840b05d44afc96e9153eb60312))

### Fixes

- allow_bots: an address's crawler agents are remembered across requests ([`ab5ada2`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ab5ada2208a3c1db4a78934d0733dec564baa9b1))

## 2.4.5 - 2026-11-26

### Fixes

- Require vpndetection/vpndetection 4.21.1: a condition on the verdict is no plan gap for a request that sent no agent ([`ad79374`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ad793744e7043eff64b9b165a452513bbde10f19))

## 2.4.4 - 2026-11-26

### Features

- Require vpndetection/vpndetection 4.21.0: allowBots sends only a crawler's User-Agent, at most four an address ([`a90a214`](https://github.com/vpndetection-io/sdk-php-symfony/commit/a90a214819eade9e23c032550fb09476ff04f210))

## 2.4.3 - 2026-11-25

### Fixes

- Require vpndetection/vpndetection 4.20.1: its README and doc comments name the Data plan, not the retired plans ([`ddfd5f8`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ddfd5f8fc79548b8fb9b62ceedf9a3f560ab951e))

## 2.4.2 - 2026-11-24

### Fixes

- Require vpndetection/vpndetection 4.20.0: a condition on a list member matches any element ([`2ded6d5`](https://github.com/vpndetection-io/sdk-php-symfony/commit/2ded6d5e41833597a2131caff83cab0470da2be7))

## 2.4.1 - 2026-11-24

### Fixes

- Require vpndetection/vpndetection 4.19.1: a first_seen or last_seen that is not a day is refused ([`845ab88`](https://github.com/vpndetection-io/sdk-php-symfony/commit/845ab88b73ba535d8810f7e24b24326a1d3bf312))
- Fix the README's setup failing every keyless request ([`70d1bca`](https://github.com/vpndetection-io/sdk-php-symfony/commit/70d1bcab3b47b4fb302248004567077332e2d0bf))

## 2.4.0 - 2026-11-23

### Features

- Add allow_bots: send the request's User-Agent, and let a verified crawler through ([`b77297a`](https://github.com/vpndetection-io/sdk-php-symfony/commit/b77297a7d675aa3030d39657bdc0e68f75b4ee81))

### Fixes

- Require vpndetection/vpndetection 4.19.0: the user agent a lookup sends, and the middleware's allowBots ([`d58abd6`](https://github.com/vpndetection-io/sdk-php-symfony/commit/d58abd60ad28377c0107f9a963c860b476a54449))

## 2.3.21 - 2026-11-22

### Fixes

- Require vpndetection/vpndetection 4.18.0: is_bot and bot, and the AS's country and RPKI status required ([`880b246`](https://github.com/vpndetection-io/sdk-php-symfony/commit/880b246b382e0866ee511ea9e6f2d9c59e98ae20))

## 2.3.20 - 2026-11-20

### Fixes

- Require vpndetection/vpndetection 4.17.0: the network, service, company and abuse members ([`57542a6`](https://github.com/vpndetection-io/sdk-php-symfony/commit/57542a67e33329513b1f695a71208d43d4856e51))

## 2.3.19 - 2026-11-19

### Fixes

- Require vpndetection/vpndetection 4.16.1: re-pinned to spec 2026.11.18 ([`9e2b095`](https://github.com/vpndetection-io/sdk-php-symfony/commit/9e2b0957c2a340b844da353ce380e9a2aa332c88))

## 2.3.18 - 2026-11-18

### Fixes

- Require vpndetection/vpndetection 4.16.0: vocabulary values as served, plan name and cap_reached ([`1f2a75f`](https://github.com/vpndetection-io/sdk-php-symfony/commit/1f2a75fb09fa589a3a861a7f85210187a1b48dba))

## 2.3.17 - 2026-11-15

### Fixes

- Require vpndetection 4.15.0: is_bogon on every answer, and provider_name beside each provider ([`85697b4`](https://github.com/vpndetection-io/sdk-php-symfony/commit/85697b4563e71bc72ba8f2439e171acc43c003ec))

## 2.3.16 - 2026-11-11

### Fixes

- Require vpndetection 4.14.1: the free plan's daily trial, never a trial key ([`9284c8b`](https://github.com/vpndetection-io/sdk-php-symfony/commit/9284c8bfc510954a0570c332725c1d34f0722ffa))

## 2.3.15 - 2026-11-11

### Features

- Require vpndetection 4.14.0: trial_expired on a trial key's answers ([`5d66972`](https://github.com/vpndetection-io/sdk-php-symfony/commit/5d66972155d6dd0f4659d673d520c650cd86a977))

## 2.3.14 - 2026-11-11

### Fixes

- Require vpndetection 4.13.2: the Unlimited tier and its terms ([`e23eeb7`](https://github.com/vpndetection-io/sdk-php-symfony/commit/e23eeb7d34eb233f837c150e078259e3f11a85a3))

## 2.3.13 - 2026-11-11

### Fixes

- Require vpndetection 4.13.1: plainer words on lookups without a key ([`f377609`](https://github.com/vpndetection-io/sdk-php-symfony/commit/f377609a5789368dd2b1f795a7051d91ba1ef7e7))

## 2.3.12 - 2026-11-11

### Features

- Require vpndetection 4.13.0: a lookup without a key answers more ([`59e459f`](https://github.com/vpndetection-io/sdk-php-symfony/commit/59e459f0bcc7a2810aa931ef77e7aea96804af25))

## 2.3.11 - 2026-11-07

### Features

- Require vpndetection 4.12.0: downloads take the build a webhook names ([`b5f16b5`](https://github.com/vpndetection-io/sdk-php-symfony/commit/b5f16b5ed8e22660c4f44019c1c5d55aa7ad14af))

## 2.3.10 - 2026-11-02

### Fixes

- Require vpndetection 4.11.3: a bad per-call retry count or concurrency is refused ([`8360dca`](https://github.com/vpndetection-io/sdk-php-symfony/commit/8360dcab799b1c193872d958f1134493d241c059))

## 2.3.9 - 2026-10-30

### Fixes

- Require vpndetection 4.11.2: a lowercase t or z in a date-time reads, a final newline is refused ([`06b1867`](https://github.com/vpndetection-io/sdk-php-symfony/commit/06b186722509e3d774e1c4b02f57f5ae754dcd1e))

## 2.3.8 - 2026-10-26

### Fixes

- Require vpndetection 4.11.1: re-pinned to the 2026.10.25 spec ([`27cb551`](https://github.com/vpndetection-io/sdk-php-symfony/commit/27cb5516cba469ae41e42cb1fb0858b28706071a))

## 2.3.7 - 2026-10-21

### Fixes

- Require vpndetection 4.11.0, which refuses an answer of the wrong type ([`efe5df5`](https://github.com/vpndetection-io/sdk-php-symfony/commit/efe5df55f5d60098c88cd0aeb47f4043dfa21a75))

## 2.3.6 - 2026-10-20

### Features

- Require vpndetection 4.10.0: lookup results carry location and asn ([`d2ecd56`](https://github.com/vpndetection-io/sdk-php-symfony/commit/d2ecd562ff8e8f80a6643def536c44a9625dc074))

## 2.3.5 - 2026-10-19

### Fixes

- Require vpndetection 4.9.0: num_ports and num_proxies in the pubproxy detail ([`e2da4da`](https://github.com/vpndetection-io/sdk-php-symfony/commit/e2da4da1a5c29717febf961d0311efab6af01244))

## 2.3.4 - 2026-10-18

### Fixes

- Require vpndetection 4.8.0: isPubproxy and the pubproxy detail ([`616fdfe`](https://github.com/vpndetection-io/sdk-php-symfony/commit/616fdfe03f62d374d9cbbf090e60c77be0d49528))

## 2.3.3 - 2026-10-17

### Features

- Require vpndetection 4.7.0: OauthMetadata carries registration_endpoint ([`384329b`](https://github.com/vpndetection-io/sdk-php-symfony/commit/384329bdec99572ade889d9a6a2c08e0e1c94a2f))

## 2.3.2 - 2026-10-16

### Fixes

- Require vpndetection 4.6.2: the spec re-pinned to 2026.10.15 ([`8b6b291`](https://github.com/vpndetection-io/sdk-php-symfony/commit/8b6b291bbfde545889343d8525012eb2f06a7560))

## 2.3.1 - 2026-10-15

### Fixes

- Require vpndetection 4.6.1: OAuth discovery and device authorization retry an unreadable answer ([`08fbba8`](https://github.com/vpndetection-io/sdk-php-symfony/commit/08fbba8b8c090dc386dfd8e59280bf86176b5069))

## 2.3.0 - 2026-10-13

### Features

- Keep answers in the app's cache pool between requests ([`016f6c4`](https://github.com/vpndetection-io/sdk-php-symfony/commit/016f6c4e6828a09e5384d467c819539a14aae78c))

## 2.2.0 - 2026-10-11

### Features

- Skip the paths in skip_paths, which the bundle's config now takes ([`fe30882`](https://github.com/vpndetection-io/sdk-php-symfony/commit/fe3088272a0d78065f30d6f557994c3ba7c4ccd9))

## 2.1.1 - 2026-10-10

### Fixes

- Require vpndetection/vpndetection 4.5.2: the spec re-pinned to 2026.10.09 ([`355c605`](https://github.com/vpndetection-io/sdk-php-symfony/commit/355c605ec65337420e6de3e0e2c09c10308fe834))

## 2.1.0 - 2026-10-10

### Features

- Support Symfony 8 ([`0073449`](https://github.com/vpndetection-io/sdk-php-symfony/commit/0073449b29ce9680916564df21d098a5b6e76e50))

## 2.0.10 - 2026-10-07

### Fixes

- Require vpndetection 4.5.1: unreadable answers retry as server_error ([`2f514bd`](https://github.com/vpndetection-io/sdk-php-symfony/commit/2f514bd7dc200b928e2e30aad923c549fcf4cd94))

## 2.0.9 - 2026-10-04

### Features

- Require vpndetection 4.5.0: the authorization code sign-in ([`6e12ea8`](https://github.com/vpndetection-io/sdk-php-symfony/commit/6e12ea83b34aa0efc9bdac607dfa2421275b2d65))

## 2.0.8 - 2026-10-04

### Fixes

- Require vpndetection 4.4.3, re-pinned to spec 2026.10.03 ([`74e8f44`](https://github.com/vpndetection-io/sdk-php-symfony/commit/74e8f44f53206259331a787cba204c96abcab340))

## 2.0.7 - 2026-09-29

### Fixes

- Require vpndetection 4.4.2: 26 more reserved ranges are answered locally ([`ee224c4`](https://github.com/vpndetection-io/sdk-php-symfony/commit/ee224c47ba1cf9401b1eb550d452bfb063f57752))

## 2.0.6 - 2026-09-28

### Fixes

- Require vpndetection 4.4.1: IPv4-mapped visitors are looked up, not waved through ([`0ba3eb4`](https://github.com/vpndetection-io/sdk-php-symfony/commit/0ba3eb4e745afb094e498ca8ee8fd2698ed140db))

## 2.0.5 - 2026-09-27

### Features

- Require vpndetection 4.4.0: OauthMetadata carries clientIdMetadataDocumentSupported ([`8e9e4fa`](https://github.com/vpndetection-io/sdk-php-symfony/commit/8e9e4fa991f407ecf30fb6cef75b849d1a99e89d))

## 2.0.4 - 2026-09-23

### Fixes

- Raise the vpndetection/vpndetection floor to 4.3.2 ([`b338f16`](https://github.com/vpndetection-io/sdk-php-symfony/commit/b338f16d3a957973987cf7dfae5fb322b3f1e8a2))
