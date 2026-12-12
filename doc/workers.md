# Workers and time limits

WebSkeleton handles every message at once, in the request that sends it: both buses of `phil/ddd-bundle` are
synchronous, and [messenger.yaml](../config/packages/messenger.yaml) routes nothing to a transport. Under FrankenPHP in
worker mode (`castor up`), one PHP worker serves request after request: a call that waits holds its worker, and the
next requests queue up behind it. This page gives the time limit of each outbound call, how to move slow work to a
transport and a worker, the options of `messenger:consume`, and what `--concurrency` does.

## The time limits of the calls

A call to a server that stops answering waits for PHP's `default_socket_timeout`, 60 s by default, unless it has its
own limit.

| Call | Limit | Where |
|---|---|---|
| HTTP, every client | `timeout: 10`, the longest wait for the next bytes | `http_client.default_options` of [framework.yaml](../config/packages/framework.yaml) |
| HTTP, `example.client` | `timeout: 5`, behind its circuit `http.example` | the same file, and [phil_circuit_breaker.yaml](../config/packages/phil_circuit_breaker.yaml) |
| SMTP | `?timeout=10` in `MAILER_DSN`, in seconds, for the connection, the reads and the writes | `.env`, and Mailpit in [compose.override.yaml](../compose.override.yaml) |

`timeout` of the HTTP client limits each wait, not the whole call: a server that sends a byte every nine seconds
holds it as long as it likes. Give a third party a `max_duration` as well, next to its `timeout`, for the whole call.
The `timeout` of an SMTP DSN comes with Symfony 8.2; it takes decimals, `?timeout=2.5`.

The contact form sends its message in the request: with `?timeout=10`, an SMTP server that is down holds the page, and
the FrankenPHP worker, 10 s instead of 60.

## A transport and a worker

A message whose handler is slow, or calls a third party, goes to a transport, and a worker handles it outside the
request. The alerts of `phil/error-tracking-bundle` are the first candidate: an `AlertErrorGroup` message, sent on the
command bus by the page that failed.

```yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            sync: 'sync://'
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%'
                retry_strategy:
                    max_retries: 3
                    multiplier: 2
            failed: 'doctrine://default?queue_name=failed&auto_setup=0'
        routing:
            Phil\ErrorTrackingBundle\Application\Message\AlertErrorGroup: async
```

`MESSENGER_TRANSPORT_DSN` goes in `.env` with the transport, such as `doctrine://default?auto_setup=0`; the Doctrine
transport, which the `failed` one uses as well, needs `composer require symfony/doctrine-messenger`, and its table then
comes in the next migration, `bin/console doctrine:migrations:diff`. Redis and AMQP have their own packages. The template sets no transport until a
message needs one.

A message carries identifiers, never whole objects: the handler reads the rest when it runs, which may be minutes
later. The command bus runs each handler in a Doctrine transaction, in the worker as in the request.

The worker is a long process, which a supervisor (systemd, Supervisor) starts again each time it stops:

```bash
bin/console messenger:consume async --time-limit=3600 --memory-limit=128M
```

Slow work and urgent work go to separate transports, each with its own `messenger:consume`, so that an import of
ten minutes never delays an alert. A worker given several transports, `messenger:consume urgent async`, empties the
first before it reads the second; it still handles one message at a time.

After a deploy, `bin/console messenger:stop-workers` asks each worker to stop after the message in hand, and the
supervisor starts it again on the new code. The signal goes through `cache.app`, which every server must share.

## The options of `messenger:consume`

| Option | What it does | When |
|---|---|---|
| `--time-limit=3600` | Stops after this many seconds, once the message in hand is handled | Always, longer than the slowest handler: the restart frees the memory and loads the new code |
| `--memory-limit=128M` | Stops once the memory used goes beyond the limit | Always: a leak ends in a restart rather than a crash |
| `--limit=500` | Stops after this many messages | To restart often; never to measure, the restart is counted in |
| `--failure-limit=10` | Stops after this many failed messages | When a run of failures means that a dependency is down |
| `--sleep=1` | Seconds to wait when the transports are empty | Higher to ask the database less often |
| `--stop-when-empty` | Stops once the transports are empty | From cron, rather than a supervisor |
| `--concurrency=4` | Handles up to this many messages at once, each in a child process | Slow handlers only: see below |
| `--fetch-size=8` | Messages read per call to the transport, `--concurrency` by default | With `--concurrency`, to read ahead |

The deletions of accounts that are due run on the schedule of `phil/privacy-bundle`, with `symfony/scheduler`:
`bin/console messenger:consume scheduler_phil_privacy`, with the same `--time-limit` and `--memory-limit`.

## `--concurrency` and its probe

`--concurrency=N` (Symfony 8.2) needs `composer require amphp/parallel`, which the template leaves out. A parent
process reads the messages and hands them to at most N children; each child boots the whole application, so memory
grows with N.

The parent sorts the messages by key: bus, transport and class of the message. The first message of each key goes
alone, as a probe, to learn whether its handler works by batches. A key handled by batches is pinned to one child;
any other is spread over every child. While a key is probed, only its own messages wait.

- The result of the probes lives in the memory of the parent. Each restart probes every key again: `--time-limit`,
  `--memory-limit`, a deploy or a crash. A child replaced past `--memory-limit` is not probed again, but the parent
  also stops past the limit, and probes again once restarted.
- A long handler no longer freezes the parent: since Symfony 8.2.0 (symfony/symfony#68459), the parent skips a busy
  child, and a child that has not answered the previous flush, and flushes it once it is free. Only a worker that stops
  flushes every child at once, and waits for the busiest.
- The gain comes from slow handlers: calls to third parties, documents, imports. With very short handlers, the parent
  becomes the bottleneck. A class handled by batches gains nothing, since it stays on one child: run several workers
  instead. With several such classes, the gain is capped by their number.
- Its author measured 3.7 times as many messages at `--concurrency=4` and 7.5 times at 8, on 192 messages of 20 ms and
  24 cores (symfony/symfony#63650). On 8 cores, against Redis and PostgreSQL, four workers did better than
  `--concurrency=4`, and `--concurrency=8` barely better than 4: see
  [Several workers or `--concurrency`](messenger-production.md#several-workers-or---concurrency).

Give the slow messages their own transport and the urgent ones another, consumed by a second `messenger:consume`, and
keep `--time-limit` longer than the slowest handler, with or without `--concurrency`.

What each transport needs in production — `redeliver_timeout`, `--sleep` with PostgreSQL, `prefetch_count`, the name
of a Redis consumer — and the handlers that a message handled twice leaves right are in
[Messenger in production](messenger-production.md).

## Sources

- [Messenger: sync and queued message handling](https://symfony.com/doc/current/messenger.html), and its section on
  deploying the workers (symfony.com)
- [HTTP Client: timeouts](https://symfony.com/doc/current/http_client.html#dealing-with-network-timeouts) (symfony.com)
- Matt Mochalkin, [Messenger concurrency in Symfony 8.2: what the first message of every class costs
  you](https://dev.to/mattleads/messenger-concurrency-in-symfony-82-what-the-first-message-of-every-class-costs-you-3ne8)
  (dev.to, 2026-11-27)
