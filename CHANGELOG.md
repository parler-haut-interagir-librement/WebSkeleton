# Changelog

All notable changes to this template are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html); its version follows the version of Symfony. WebSkeleton is
built on [WebSymfony](https://github.com/parler-haut-interagir-librement/WebSymfony) and
[MicroSymfony](https://github.com/parler-haut-interagir-librement/MicroSymfony), which follows
[strangebuzz/MicroSymfony](https://github.com/strangebuzz/MicroSymfony).

## [Unreleased]

The next version is 8.2.5.

### Changed

- The version follows the other templates of PHIL, released together: nothing else changes in this one.

## [8.2.4] - 2026-12-29

### Security

- `egulias/email-validator` before 4.0.7 is refused: it carries two high advisories, GHSA-gqww-hx7q-rvqm and
  GHSA-8fc8-4g95-gg3h, an SMTP command injection among them.
- The development tools of `vendor-bin/twig` refuse `nette/php-generator` before 4.2.7 (GHSA-gf66-crvh-w4mc, high) and
  `nette/utils` before 4.1.7.

## [8.2.3] - 2026-12-26

### Security

- The floor of `twig/twig` rises to 3.32.1, the version that fixes its latest advisories, CVE-2026-156287 among them,
  and `composer audit` of the lock file is back to zero.
- `vendor-bin/twig` refuses `nette/php-generator` before 4.2.5 (GHSA-mp5c-9gfw-hcpj), a development tool only.
- The development tools of `vendor-bin/` refuse the versions that carry an advisory: `twig/twig` before 3.32.1
  (CVE-2026-156285 to CVE-2026-156288) in `twig`, `symfony/http-client` before 8.2.2 in `biome`, `symfony/serializer`
  before 8.2.2 in `composer-unused` and `colinodell/json5` before 3.1 in `infection`.

## [8.2.2] - 2026-12-18

### Added

- Symfony AI Mate in development: `symfony/ai-mate`, `symfony/ai-symfony-mate-extension` and
  `symfony/ai-monolog-mate-extension` (`^1.0@beta`) in `require-dev`, `mate/` initialised, the skills of the extensions
  in `.agents/skills/` (linked from `.claude/skills/`) and the managed block of `AGENTS.md`, imported by `CLAUDE.md`.
  The README and its French mirror describe it under "Tasks".
- `castor template:drift`: clones the template, or reads a checkout given to it, at the branch or tag of `--ref`, and
  lists the tooling files that the project changed or lacks (`.github/workflows`, `docker`, `vendor-bin` and the
  configurations of the gates), then the Composer constraints that differ from those of the template. It fails when it
  finds a drift, so that a scheduled job of the continuous integration of a project signals it.
- The README and its French mirror gain an "Upgrading from the template" section, the checklist for taking a new version
  of the template, and their "Requirements" name Composer 2.11 or later: the 2.2 LTS branch gets no fix after
  2026-12-31.
- `doc/extension-points.md` and its French mirror name the tooling files that `castor template:drift` watches: a
  change made to them on purpose is noted.

### Changed

- `doc/messenger-production.md` and its French mirror: the RabbitMQ example sets `confirm_timeout`, which Symfony 8.2.1
  fixed with `prefetch_count` (symfony/symfony#68689); a new section measures several workers against `--concurrency`
  on Redis and PostgreSQL under Docker, several workers growing with their number and `--concurrency` levelling off
  past 4; the table of the PHIL bundles adds what `phil/newsletter-bundle` and `phil/notifications-bundle` guard in
  0.6.0-alpha.

### Fixed

- The `version` parameter of `config/services.yaml`, the `version` global of Twig, says 8.2.1: the 8.2.1 release
  left it at 8.2.0.

### Security

- The floors of the components and bundles touched by the advisories of 2026-12-16 rise to their fixed versions
  (Symfony 8.2.2, UX Turbo 3.9.1, EasyAdmin 5.11.2), and `composer audit` of the lock file is back to
  zero.

## [8.2.1] - 2026-12-11

### Added

- Precompressed assets: in prod, `asset-map:compile` writes the Brotli, Zstandard and gzip copies of each compiled
  file at the strongest level, `config/packages/asset_mapper.yaml` listing the three formats so that a missing
  `brotli` or `zstd` command stops the build instead of leaving a warning. `symfony/process`, which runs the two
  commands, moves from `require-dev` to `require`. `docker/Dockerfile` installs both commands, and `docker/Caddyfile`,
  copied over the Caddyfile of the FrankenPHP image, serves the copies of a compiled file with
  `file_server { precompressed br zstd gzip }`, the rest going to `php_server` as before. `castor assets:precompressed`
  compiles the assets for prod and fails when a `.js` or `.css` file lacks one of its three copies; the new `assets`
  job of the continuous integration runs it. `doc/precompressed-assets.md` and its French mirror, listed in the README,
  describe the build, the web server, a check with `curl` by `Accept-Encoding`, and the proxies to trust
  (`SYMFONY_TRUSTED_PROXIES`, unset: none).
- `doc/messenger-production.md` and its French mirror, linked from `doc/workers.md` and the README: what Doctrine,
  Redis and RabbitMQ each need in production — `redeliver_timeout` above the longest handler, `--keepalive`,
  `--sleep=0.1` with the `NOTIFY` of PostgreSQL, a stable Redis consumer name drawn from the supervisor, `prefetch_count`
  rather than `basic.get`, no `confirm_timeout` on Symfony 8.2.0 —, an example of `messenger.yaml` for each, handlers
  that a message handled twice leaves right, a lock of `symfony/lock` where a duplicate may run in parallel, and what
  `phil/newsletter-bundle`, `phil/notifications-bundle` and `phil/import-wizard` already guard.
- `doc/extension-points.md` and its French mirror: what a site built from the template adds or changes first, where it
  lives, and what the rest of the template expects of it. The README gains a "Documentation" section that lists every
  document of `doc/`, its "Requirements", "Contributing" and "License" headings lose their emoji so that
  `phil-dev check-docs` finds them, and its licence section names the holder, a Parler Haut Interagir Librement
  project.

- `EntityDiscoveryTest`, in the integration suite: no namespace of `App` is mapped by hand, the entities of `src/` are
  read from their attributes, and every class of `src/` that carries `#[ORM\Entity]` or `#[ORM\MappedSuperclass]` is
  mapped.
- `doc/workers.md` and its French mirror: the time limits of the outbound calls, HTTP and SMTP; a transport and a worker
  for the slow messages, the alerts of `phil/error-tracking-bundle` first; the options of `messenger:consume`; and
  `--concurrency`, its probe by bus, transport and class of message, what each restart costs, and why it suits slow
  handlers only.
- `MAILER_FROM`, the sender of every message that names none: `framework.mailer.headers.From` in
  `config/packages/mailer.yaml`, `noreply@example.com` in `.env`, a step of "Before going live" in the README, and a
  test that a message without sender goes out from it while a message that names its own keeps it.
- `symfony/mime` as a development requirement, for that test: the template already installs it with `symfony/mailer`.
- A `twig-next` job in the continuous integration, which never blocks: the tests on the beta of Twig 4, which
  EasyAdmin 5.11 accepts, taken under an inline alias inside the PHIL bundles' Twig 3 range (`TWIG_NEXT`, followed by
  hand).

### Changed

- `PDO::ATTR_EMULATE_PREPARES` is off in `config/packages/doctrine.yaml`: under MySQL, `pdo_mysql` no longer emulates
  the prepared statements, the server prepares them and returns typed values. PostgreSQL already prepared them on the
  server and SQLite ignores the option. The test suites pass on MySQL 8.4.
- Symfony 8.2.1 in the lock, its first maintenance release, the requirements kept at `^8.2`: among its fixes, a `$`
  in the path of an `access_control` entry or a firewall no longer matches before a trailing newline, and the
  comparison constraints of the Validator refuse a value they cannot compare instead of letting it pass.
- Doctrine finds the entities of `src/` by the container scan, `auto_discover_entities: true` next to `auto_mapping`
  in `config/packages/doctrine.yaml` (DoctrineBundle 3.4, Symfony 8.2): the mapping of each context is removed, and a
  new context adds no Doctrine configuration for its entities. `auto_mapping` keeps the entities of the bundles.
- Mailpit is reached with `smtp://mailer:1025?timeout=10` in `compose.override.yaml`, and `.env` and the step of the
  mail in "Before going live" show an SMTP DSN with `?timeout=10` (Symfony 8.2): a server that stops answering holds the
  request, or the FrankenPHP worker, 10 s instead of PHP's `default_socket_timeout` of 60 s.

### Removed

- The exclusion of `src/*/Infrastructure/Persistence/Doctrine/Entity/` from the services in `config/services.yaml`: the
  scan keeps the entities out of the services by itself, and the exclusion would hide them from the discovery.
- The `MESSENGER_TRANSPORT_DSN` block of `.env`, which no transport read: `doc/workers.md` adds it back with the first
  transport.

### Fixed

- Rector: PHPStan is held at 2.3.x in `vendor-bin/rector`, because PHPStan 2.4.0 crashes Rector 2.9.2
  (`array_values(null)` in `PhpDocNodeResolver`, on type aliases).
- The `version` parameter of `config/services.yaml`, the `version` global of Twig, is `8.2.0`, the published version,
  instead of `8.2.0-RC3`; `VersionTest`, in the integration suite, checks that it names the last version of the
  changelog.
- The page of an account in the administration answers again on EasyAdmin 5.11, which converts the identifier of its
  URL with the DBAL type of the column before looking the entity up: `AdminAccountId`, a request listener, turns the
  string of an `AccountId` into the `AccountId` first, since `AccountIdType` refuses every string. A string that is
  no `AccountId` stays a 404. `symfony/event-dispatcher`, which the listener's attribute comes from, joins `require`;
  `doc/ddd.md` and its French mirror explain it.

### Security

- The image of `docker/Dockerfile` is to be built again, with `docker compose build --pull`, so that its floating tag
  `dunglas/frankenphp:1-php8.5` takes FrankenPHP 1.14.1, a security release that embeds the Mercure hub 1.1.7.
  `FRANKENPHP_CONFIG` in `compose.yaml` declares the worker by its `file`, without a `match` rule, builds no `root` from
  the request, and OPcache's JIT stays off: none of the three advisories of FrankenPHP (GHSA-2v8j-j26h-cpx5,
  GHSA-h69m-723r-5w86, GHSA-hg2f-3j3f-v3r3) reaches the template as it is shipped.
- EasyAdmin 5.11 (`^5.11`, locked at 5.11.0), which escapes the formatted value of `ColorField` in its `title`
  attribute and bounds the page number of an index; the advisories fixed in 5.10.1 and 5.10.2 (GHSA-c5xv-2j99-45jj,
  GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) can no longer be installed.

## [8.2.0] - 2026-11-29

### Added

- The watch of the site by `phil/monitoring-bundle`, registered and configured in `config/packages/phil_monitoring.yaml`:
  the endpoints of the uptime monitors, `/_health/live`, `/_health/ready` and `/_health/details`, outside any firewall,
  the detailed view for the bearer of `HEALTH_TOKEN` only; the checks of the database, of `cache.app` and of the store
  of `phil/error-tracking-bundle`, `error_tracking`, degraded when too many new groups of errors appear at once; the
  maintenance mode, which administrators see through; and the page of the Messenger queues, `/admin/queues`, for
  `ROLE_ADMIN`, linked from the menu of the administration.

### Changed

- Symfony 8.2.0, its stable release, instead of its release candidate: the Symfony components required at `^8.2`, kept
  on 8.2 by `extra.symfony.require`.
- The alerts of `phil/error-tracking-bundle` go through the command bus as an `AlertErrorGroup` message, handled at once
  until a transport is routed in `config/packages/messenger.yaml`, instead of being sent in the request outside
  Messenger.

### Removed

- The `when@test` block of `config/packages/security.yaml` and its lowest work factors of the password hashers: from
  Symfony 8.2, the test environment uses them by itself.

## [8.2.0-RC3] - 2026-11-26

### Added

- `symfony/panther` 2.4 as a development requirement, its `ServerExtension` in `phpunit.dist.xml` and its variables in
  `.env.test`: the E2E suite opens `/fr` in Chrome on `localhost` and waits for the theme switcher, hidden until its
  Stimulus controller runs, which proves that the JavaScript of the page runs under the Content Security Policy.
  `castor test:e2e` runs it alone, with Chrome and chromedriver on the `PATH`; the suite is left out of the `suites` of
  `PHIL_CASTOR`, so `castor test`, `castor coverage`, `castor ci` and the continuous integration need no browser.

### Fixed

- The stylesheet of the site, `styles/app.css`, is linked from `base.html.twig` after phil-ux instead of imported by
  `assets/app.js`: AssetMapper turned the imported stylesheet into a `data:` module of the import map, which the Content
  Security Policy of `phil/browser-security-bundle` refuses, so the module `app`, Stimulus, Turbo and every controller
  never ran in a browser. `doc/tailwind.md` follows.

## [8.2.0-RC2] - 2026-11-26

### Added

- `doc/tailwind.md`: Tailwind CSS instead of PHIL UX CSS, with the Shadcn kit of the Symfony UX Toolkit,
  `phil/ux-kit-shadcn` for the PHIL recipes under the same names and props, and `symfonycasts/tailwind-bundle` on
  AssetMapper — what to remove, what to add, the commands and what changes in the templates. PHIL UX stays the default.
- An accessibility test in the functional suite: `phil/accessibility-check` on the HTML of every page of the route smoke
  test, in French and in English, as a visitor and as an administrator; an error fails, a warning is written out. A route
  or a rule is left out in `EXCLUDED_ROUTES` or `DISABLED_RULES`, with its reason; the pages of EasyAdmin are left out
  for the icon-only menus of its layout. `phil/accessibility-check` is a direct development requirement.
- `doc/accessibility.md`: the accessibility test, and how a site checks what its authors publish with the validator
  constraint `AccessibleContent` or the workflow guard `PublicationGuard` of `phil/accessibility-check`, neither
  wired by default.
- Feature flags by `phil/feature-flags-bundle` 0.1: the flags declared in `config/packages/phil_feature_flags.yaml`,
  their states and the flags created in the administration kept in the database (a migration creates the two tables
  on SQLite, PostgreSQL and MySQL), each change authorized for `ROLE_ADMIN`, with a reason, and written to the
  `feature_flags` log channel before it applies; the screens under `/admin/flags`, linked from the dashboard, in the
  layout of the site. The adapters live in `src/Account/Infrastructure/FeatureFlags`: the member signed in is the
  subject of the targeting rules.
- The flag `text.slug-page` of the example, off by default: the page of the slug of a title, `/fr/slug` and
  `/en/slug`, which works without JavaScript, answers 404 while it is off (`#[IsFeatureEnabled]` on
  `SlugPageAction`), and the home page links to it only while it is on (`feature_enabled()` in Twig); both ways are
  tested.
- Circuit breakers by `phil/circuit-breaker-bundle` 0.2, declared in `config/packages/phil_circuit_breaker.yaml`,
  their states in the cache pool `cache.circuits` shared by the workers (`single_server` in production), each circuit
  forced open by its flag `circuit-open.<key>`. The example circuit `http.example` guards the scoped client
  `example.client`, whose base URI is `EXAMPLE_API_URL`; a test opens it with server errors. In the test environment,
  every HTTP client answers from `tests/Support/MockResponses`: no request leaves the machine. `symfony/http-client`,
  `symfony/clock` and `psr/log` are direct requirements, `symfony/http-client-contracts` a development one.
- `doc/feature-flags-and-circuit-breakers.md`: what is wired, the examples, where a flag is read in the layers (never
  in the Domain), how to add a flag or a circuit, and how to do without the screens.
- Typed identifiers of `phil/ddd-bundle` 0.2 in the context `Account`: `AccountId`, a UUIDv7 of its own class, is the
  identifier of `User`, stored by the DBAL type `AccountIdType` registered as `account_id` in `doctrine.yaml` (the same
  column as before: no migration); `UserRepository::find()` also takes the string of an `AccountId`, as EasyAdmin
  passes it, and finds nothing for any other string; `AccountPersonalData` turns the identifier of the privacy bundle
  back into an `AccountId`.
- `GET /api/accounts/{account}`, for `ROLE_ADMIN`: `ShowAccountAction` receives the placeholder as an `AccountId`
  through the value resolver of `phil/ddd-bundle` (anything else is a 404), asks `ShowAccountQuery` on the query bus,
  answered by the port `AccountViews` and its adapter `DoctrineAccountViews`, and writes `AccountView` with the
  Serializer, whose normaliser from the bundle gives the identifier as its string; no email address, no password.
  `symfony/serializer` is a direct requirement.
- `doc/ddd.md`: the typed identifiers from the column to the controller and the JSON, and the `make:ddd:*` commands of
  `phil/ddd-bundle` with `symfony/maker-bundle` in development, in the layout `src/<Context>/{Domain,Application,Infrastructure}`
  of the template, with the configuration left to write in YAML.

### Changed

- Every requirement of `composer.json`, `require` and `require-dev`, at its latest released version: `^X.Y` of the
  latest minor (`^0.Y.Z@alpha` for the PHIL packages), the Symfony components at `8.2.*`; among them
  `phil/privacy-bundle` 0.4, `phil/spam-protection-bundle` 0.3 and `phil/ux-kit` 0.7.
- `phil/dev-tools` 0.2.1-alpha.
- `castor.php` imports the common tasks of `phil/dev-tools`, `vendor/phil/dev-tools/resources/castor/tasks.php`, set by
  its `PHIL_CASTOR` constant, and keeps only the template's own tasks: the servers, Docker Compose, the database, the
  environments, `test:schema`, `lint:doctrine` and `check-requirements`. The names of the tasks stay; `castor lint`
  runs `lint:doctrine` after the common lints, `castor ci` runs `test:schema` after the coverage and the lints, and
  `castor test:suite <name>` runs one suite. `bin/coverage-checker.php` is gone: `castor coverage` checks the
  threshold itself.
- A migration drops the tables of `phil/privacy-bundle` whose features the template leaves off — the requests without
  an account, the consent to tracked emails, the erasure workflow —, which the bundle no longer maps from 0.4.
- PHPUnit writes without colours, so that `castor coverage` reads the summary of its text report;
  `castor test --options=--colors=always` shows them.
- The route smoke test, `RouteSmokeTest`, on `Testing\RouteSmokeTesting` of `phil/dev-tools`, with one set of route
  parameters per language of `app.locales`.
- The titles of the cards of the home page are `h2`, under its `h1`.
- The configuration back in YAML: `config/packages/*.yaml`, those of the PHIL bundles among them, with `when@dev`,
  `when@test` and `when@prod` blocks, `config/routes.yaml`, `config/routes/*.yaml` and `config/services.yaml`; only
  `config/bundles.php` and `config/preload.php` stay PHP. `castor lint:yaml` checks `config/` too.
- `phil/cors-bundle` instead of `nelmio/cors-bundle` for the cross-origin rules of `/api/`, in
  `config/packages/phil_cors.yaml`: the origins that the regular expression `CORS_ALLOW_ORIGIN` matches, `GET`, the
  `Content-Type` header, a preflight kept 3600 seconds, no credentials; the preflight is answered before the router.
  `CorsTest` checks the preflight and the simple request from an allowed origin, and the refusal of a foreign origin,
  of another method and of another header.
- `phil/ddd-bundle` 0.2.0-alpha, with `phil/feature-flags-bundle` 0.1.3-alpha, which accepts it.
- `symfony/uid` is no longer a direct requirement: the classes of `src/` use the identifiers of `phil/ddd-bundle`.
- The Doctrine mappings of the contexts declare no `alias`, deprecated by DoctrineBundle 3.4.
- `services.yaml` leaves out the views of the applications, `src/*/Application/**/*View.php`, as it does the commands
  and the queries.

## [8.2.0-RC1] - 2026-11-25

### Added

- Symfony 8.2 from its first release candidate, on PHP 8.5 or later, every other dependency at its latest version;
  installed by `composer create-project phil/webskeleton`, or used as a GitHub template repository.
- French and English: every page under `/fr` or `/en`, French by default, `/` sending a visitor to the language their
  browser prefers; the languages in one list, `app.locales`, one more by configuration; a language switcher and
  `hreflang` alternates in the layout.
- Domain, Application and Infrastructure layers in each bounded context, `src/<Context>/`, with `src/Shared` for what
  every context uses, on `phil/ddd-bundle`: a command bus in a Doctrine transaction, a query bus, the example context
  `Text` of a slug through the three layers; Deptrac checks the layers inside each context and the isolation between
  contexts.
- Member accounts in the context `Account`: sign-up through the command bus with validation, form login with a CSRF
  token and throttled attempts, the account page, sign-out by POST with a CSRF token, every page under `/fr` and
  `/en`; `ROLE_ADMIN` above `ROLE_USER`, the user checked again on each refresh, impersonation off, the session holding a
  crc32c hash of the password hash; the migration, and the fixtures `admin` and `member` loaded by
  `castor load-fixtures`. `phil/identity-client-bundle` is documented as the sign-in by OpenID Connect.
- The administration, EasyAdmin 5 in the theme of PHIL UX by `phil/ux-easyadmin-bundle`, at `/admin` for `ROLE_ADMIN`:
  the accounts listed and shown, and the errors of the site.
- The privacy choices of each member under the language prefix — the export of their data, the deletion of their
  account, the consent — and the redaction of the logs, by `phil/privacy-bundle`, with the account as a module of the
  export and the erasure.
- The errors of the requests, messages and commands kept in the database of the site, by `phil/error-tracking-bundle`.
- The main menu by `phil/menu-bundle`, and the creation and update dates of the accounts by
  `phil/doctrine-behaviours-bundle`.
- phil-ux, the stylesheet of `phil/ux-css`, and the recipes `Badge`, `Button`, `Card`, `Table` and `ThemeSwitcher` of
  the PHIL UX kit, light and dark.
- A Content Security Policy with nonces, the security headers and the violation reports, by
  `phil/browser-security-bundle`.
- The legal notice and the privacy policy in both languages, as drafts, by `phil/legal-notices-bundle`; the
  accessibility statement, unpublished until written, by `phil/accessibility-statement-bundle`.
- A contact form protected by a proof of work, by `phil/contact-form-bundle` and `phil/spam-protection-bundle`, with
  Mailpit in Docker Compose.
- `/sitemap.xml` with every page in every language and its alternates, by `phil/sitemap-bundle`;
  `/.well-known/security.txt`, by `phil/well-known-bundle`; the JSON-LD graph of each page, by
  `phil/structured-data-bundle`.
- The PHIL identity of WebSymfony: logo, copyright of Parler Haut, Interagir Librement, credit to Strangebuzz,
  cross-origin rules on `/api/` by NelmioCorsBundle.
- `compose.yaml` with FrankenPHP in worker mode and PostgreSQL, MySQL documented as the other choice, the Symfony binary
  with SQLite as the lighter one.
- The five test suites with the code coverage at 100 %, the quality gates of `phil/dev-tools` and the tasks in Castor,
  among them `castor secret`, which writes a random `APP_SECRET` to `.env.local`, and `castor test:schema`, which runs
  the migrations on a fresh SQLite database and compares its schema with the Doctrine mapping.
- A GitHub Actions workflow: security, tests on PHP 8.5 and 8.6 with the coverage threshold and the migrations against
  the Doctrine mapping, lints without a database; every action pinned to a commit, the checkout without credentials.
- The security files of `phil/dev-tools` in `.github/`: Dependabot with a cooldown of seven days for the root, each
  tool of `vendor-bin/` and the actions, the OpenSSF Scorecard and zizmor, their actions pinned to a commit.
- The documented steps that sign members in with `phil/identity-client-bundle`, and add more recipes of the PHIL UX kit.
