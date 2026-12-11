# Messenger in production

[messenger.yaml](../config/packages/messenger.yaml) routes nothing to a transport: every message is handled in the
request that sends it. Once a message goes to a transport, as [Workers and time limits](workers.md) shows, the choice of
the transport changes what a slow handler, a killed worker and a busy queue do. This page gives what each transport
needs in production, an example of `messenger.yaml` for each, and what the handlers must hold whatever the transport.

## What every transport does

Messenger delivers a message at least once, never exactly once. A worker killed while it handles a message — a deploy,
`--memory-limit` reached by another process, an out-of-memory kill, a host that stops — never acknowledges it, and the
transport hands it to another worker. The handler then runs a second time for the same message.

- **Each handler is idempotent.** Handled twice, a message leaves the same result as once: a row created under an
  identifier drawn from the message, a status checked before the work, a delivery claimed by an atomic update before it
  is sent. A handler that cannot check first — an email, a call to a third party — keeps a mark of what it did, or
  passes a stable key to the third party, such as the `webhook-id` of Standard Webhooks.
- **A duplicate that may run in parallel takes a lock.** On RabbitMQ, a worker whose connection drops — a missed
  heartbeat, a network cut — has its message put back at once, and another worker runs it while the first may still be
  at it; on Doctrine and Redis, the same happens to a handler longer than `redeliver_timeout`. A check followed by a
  write then lets both through. Take a lock of `symfony/lock` named after the record, without waiting
  (`acquire(false)`), and let the worker that does not get it drop the message.
- **The lock store is shared.** `LOCK_DSN=flock` in `.env` locks a file on one host: with workers on several hosts, give
  the Lock component a store they all reach, Redis or the database, such as `LOCK_DSN=redis://localhost:6379` or
  `LOCK_DSN=postgresql+advisory://app:secret@localhost:5432/app`.

## Doctrine

The Doctrine transport (`composer require symfony/doctrine-messenger`) reads a message with `SELECT … FOR UPDATE SKIP
LOCKED`, marks it with `delivered_at`, and deletes it once handled. A message marked longer ago than
`redeliver_timeout`, 3,600 seconds by default, counts as lost and is handed to another worker.

- **`redeliver_timeout` above the longest handler.** Below, a slow handler — an import of a large file, a campaign
  queued to a whole list — is handed to a second worker while the first still runs it. Measure the slowest handler of
  each transport and keep a margin. For a handler whose length varies widely, `messenger:consume --keepalive=60`
  refreshes `delivered_at` of the message in hand every 60 seconds, so that `redeliver_timeout` can stay short and a
  killed worker's message comes back sooner; the transport refuses a `--keepalive` interval longer than
  `redeliver_timeout`.
- **PostgreSQL: `--sleep=0.1` with `use_notify`.** On PostgreSQL, the transport waits for a `NOTIFY` (`use_notify`, on
  by default) up to `get_notify_timeout`, 60 seconds. With the default `--sleep=1`, a notification sent while the worker
  sleeps is lost, and the message waits for the next notification or the end of the timeout: give the consumer
  `--sleep=0.1`.
- **Many messages at once go by batches.** Beyond a few hundred messages a second, a `dispatch()` per message costs an
  `INSERT` each: Messenger's `BatchDispatcher` sends a batch in one request.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            sync: 'sync://'
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%' # doctrine://default?auto_setup=0
                options:
                    queue_name: async
                    redeliver_timeout: 3600 # above the longest handler of this queue
                retry_strategy:
                    max_retries: 3
                    multiplier: 2
            failed: 'doctrine://default?queue_name=failed&auto_setup=0'
```

```bash
bin/console messenger:consume async --sleep=0.1 --time-limit=3600 --memory-limit=128M
```

## Redis

The Redis transport (`composer require symfony/redis-messenger`) reads a stream through a consumer group: `XREADGROUP`,
then `XACK` and `XDEL` once handled. A message read by a consumer that never acknowledged it is claimed by another after
`redeliver_timeout`, 3,600 seconds by default, checked every `claim_interval`, 60,000 ms.

- **`redeliver_timeout` above the longest handler**, for the same reason as Doctrine.
- **A stable consumer name.** Each worker reads under the name of `consumer`. A worker that restarts under its own name
  reads first the messages it had not acknowledged; under a new name, those messages wait for `redeliver_timeout`, and
  the old names pile up in the group. Give each process of the supervisor a name of its own that survives restarts,
  drawn from its program and process number, never from a random value or the PID.
- **`--sleep` is the latency of an empty queue.** The worker waits `--sleep`, one second by default, each time the
  stream is empty: 0.3 to 0.7 seconds of latency on average, as measured by the source below. `--sleep=0.1` shortens it.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%' # redis://localhost:6379/messages
                options:
                    stream: messages
                    group: workers
                    consumer: '%env(MESSENGER_CONSUMER_NAME)%'
                    redeliver_timeout: 3600 # above the longest handler of this stream
                    claim_interval: 60000
```

```ini
; /etc/supervisor/conf.d/messenger.conf
[program:messenger-async]
command=php /srv/app/bin/console messenger:consume async --sleep=0.1 --time-limit=3600 --memory-limit=128M
numprocs=2
process_name=%(program_name)s_%(process_num)02d
environment=MESSENGER_CONSUMER_NAME="%(program_name)s_%(process_num)02d"
autorestart=true
```

## RabbitMQ

The AMQP transport (`composer require symfony/amqp-messenger`) puts a message back in the queue at once when the
connection of its worker closes, marked `redelivered`: no timeout to set, but when the connection dropped and the worker
lives on, the duplicate runs while the first worker is still at it. That is where the lock of the first section matters
most.

- **`prefetch_count` rather than `basic.get`.** By default the worker asks for each message, one round trip each.
  Symfony 8.2 brings back `prefetch_count` with a real consumer (symfony/symfony#65924): the broker pushes up to that
  many messages ahead, and the latency of the queue falls to almost nothing. Keep it small, 1 to 10, for slow handlers:
  the messages pushed to a worker wait for it, even while another is free.
- **No `confirm_timeout` on Symfony 8.2.0.** In 8.2.0, a message published from a worker with `confirm_timeout` set
  fails (symfony/symfony#68668). Leave the option out until the fix of the first maintenance release is installed, and
  check its changelog before turning the option on.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%' # amqp://guest:guest@localhost:5672/%2f/messages
                options:
                    prefetch_count: 10
                    exchange:
                        name: messages
                    queues:
                        messages: ~
                    # confirm_timeout: not on Symfony 8.2.0, symfony/symfony#68668
```

## The PHIL bundles

The bundles that send messages set no transport: the application routes them. What each already guards, and what it
needs from the application:

| Bundle | What it guards | What the application gives |
|---|---|---|
| `phil/newsletter-bundle` | A campaign queues each delivery once, under an identifier drawn from the campaign and the subscriber; a delivery is claimed before it is sent; the audience webhooks keep one `webhook-id` per event; the bounce mailbox and the confirmation of a subscription are read and sent under a lock | `lock.factory` on a shared store, a `redeliver_timeout` above the queueing of the largest campaign |
| `phil/notifications-bundle` | A digest marks its notifications before it sends them; with `delivery.dedupe`, a delivery is reserved before it is sent | `delivery.dedupe` enabled, on a shared store, as soon as a worker handles the notifications |
| `phil/import-wizard` | `Importer::commit()` refuses a plan that changed since the preview, not a plan already written | The handler of its import message: a lock named after the import, a mark of the imports done, and a transport of its own, with a `redeliver_timeout` above the longest import |

The schedules of these bundles are stateful and, when `lock.factory` exists, locked by Symfony Scheduler: several
workers of one schedule send each recurring message once.

## Sources

- Matt Mochalkin, [Redis Streams, RabbitMQ or PostgreSQL: what the transport changes for a Symfony 8.2
  Messenger](https://dev.to/mattleads/redis-streams-rabbitmq-or-postgresql-what-the-transport-changes-for-a-symfony-82-messenger-44il)
  (dev.to, 2026-12-07); its measures are the author's, on one machine
- [Messenger: transport configuration and deploying to production](https://symfony.com/doc/current/messenger.html)
  (symfony.com)
- [The Lock component](https://symfony.com/doc/current/components/lock.html) (symfony.com)
