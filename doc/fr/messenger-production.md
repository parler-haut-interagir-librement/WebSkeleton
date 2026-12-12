<!-- phil-dev source-sha256=b6e46d56519d68995fcb55186033b4f387d8d9c66aeccec176d60a068b29f30c -->
# Messenger en production

[messenger.yaml](../../config/packages/messenger.yaml) ne route rien vers un transport : chaque message est traité dans
la requête qui l'envoie. Dès qu'un message passe par un transport, comme le montre [Workers et délais](workers.md), le
choix du transport change ce que font un gestionnaire lent, un worker tué et une file chargée. Cette page donne ce dont
chaque transport a besoin en production, un exemple de `messenger.yaml` pour chacun, et ce que les gestionnaires doivent
tenir quel que soit le transport.

## Ce que fait chaque transport

Messenger livre un message au moins une fois, jamais exactement une fois. Un worker tué pendant qu'il traite un message
— un déploiement, `--memory-limit` atteint par un autre processus, un arrêt faute de mémoire, un hôte qui s'arrête — ne
l'acquitte jamais, et le transport le passe à un autre worker. Le gestionnaire tourne alors une seconde fois pour le
même message.

- **Chaque gestionnaire est idempotent.** Traité deux fois, un message laisse le même résultat qu'une seule : une ligne
  créée sous un identifiant tiré du message, un état vérifié avant le travail, un envoi réservé par une mise à jour
  atomique avant d'être fait. Un gestionnaire qui ne peut pas vérifier d'abord — un courriel, un appel à un tiers —
  garde une trace de ce qu'il a fait, ou passe au tiers une clé stable, comme le `webhook-id` de Standard Webhooks.
- **Un doublon qui peut tourner en parallèle prend un verrou.** Sur RabbitMQ, un worker dont la connexion tombe — un
  battement de cœur manqué, une coupure du réseau — voit son message remis en file tout de suite, et un autre worker le
  traite pendant que le premier y est peut-être encore ; sur Doctrine et Redis, il en va de même d'un gestionnaire plus
  long que `redeliver_timeout`. Une vérification suivie d'une écriture laisse alors passer les deux. Prenez un verrou de
  `symfony/lock` nommé d'après l'enregistrement, sans attente (`acquire(false)`), et laissez le worker qui ne l'obtient
  pas abandonner le message.
- **Le stockage des verrous est partagé.** `LOCK_DSN=flock` dans `.env` verrouille un fichier sur un seul hôte : avec
  des workers sur plusieurs hôtes, donnez au composant Lock un stockage qu'ils atteignent tous, Redis ou la base de
  données, comme `LOCK_DSN=redis://localhost:6379` ou `LOCK_DSN=postgresql+advisory://app:secret@localhost:5432/app`.

## Doctrine

Le transport Doctrine (`composer require symfony/doctrine-messenger`) lit un message par `SELECT … FOR UPDATE SKIP
LOCKED`, le marque par `delivered_at`, et le supprime une fois traité. Un message marqué depuis plus longtemps que
`redeliver_timeout`, 3 600 secondes par défaut, compte pour perdu et passe à un autre worker.

- **`redeliver_timeout` au-dessus du plus long gestionnaire.** En dessous, un gestionnaire lent — l'importation d'un
  gros fichier, une campagne mise en file pour toute une liste — passe à un second worker pendant que le premier le
  traite encore. Mesurez le gestionnaire le plus lent de chaque transport et gardez une marge. Pour un gestionnaire dont
  la durée varie beaucoup, `messenger:consume --keepalive=60` rafraîchit `delivered_at` du message en cours toutes les
  60 secondes, pour que `redeliver_timeout` reste court et que le message d'un worker tué revienne plus tôt ; le
  transport refuse un intervalle de `--keepalive` plus long que `redeliver_timeout`.
- **PostgreSQL : `--sleep=0.1` avec `use_notify`.** Sur PostgreSQL, le transport attend un `NOTIFY` (`use_notify`,
  activé par défaut) jusqu'à `get_notify_timeout`, 60 secondes. Avec le `--sleep=1` par défaut, une notification envoyée
  pendant que le worker dort est perdue, et le message attend la notification suivante ou la fin du délai : donnez au
  consommateur `--sleep=0.1`.
- **Beaucoup de messages à la fois partent par lots.** Au-delà de quelques centaines de messages par seconde, un
  `dispatch()` par message coûte un `INSERT` chacun : le `BatchDispatcher` de Messenger envoie un lot en une requête.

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

Le transport Redis (`composer require symfony/redis-messenger`) lit un flux par un groupe de consommateurs :
`XREADGROUP`, puis `XACK` et `XDEL` une fois le message traité. Un message lu par un consommateur qui ne l'a jamais
acquitté est réclamé par un autre après `redeliver_timeout`, 3 600 secondes par défaut, vérifié toutes les
`claim_interval`, 60 000 ms.

- **`redeliver_timeout` au-dessus du plus long gestionnaire**, pour la même raison que Doctrine.
- **Un nom de consommateur stable.** Chaque worker lit sous le nom de `consumer`. Un worker qui redémarre sous son
  propre nom lit d'abord les messages qu'il n'avait pas acquittés ; sous un nouveau nom, ces messages attendent
  `redeliver_timeout`, et les anciens noms s'accumulent dans le groupe. Donnez à chaque processus du superviseur un nom
  à lui qui survit aux redémarrages, tiré de son programme et de son numéro de processus, jamais d'une valeur au hasard
  ni du PID.
- **`--sleep` est la latence d'une file vide.** Le worker attend `--sleep`, une seconde par défaut, chaque fois que le
  flux est vide : de 0,3 à 0,7 seconde de latence en moyenne, selon les mesures de la source ci-dessous. `--sleep=0.1`
  la raccourcit.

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

Le transport AMQP (`composer require symfony/amqp-messenger`) remet un message dans la file tout de suite quand la
connexion de son worker se ferme, marqué `redelivered` : aucun délai à fixer, mais quand la connexion est tombée et que
le worker continue, le doublon tourne pendant que le premier worker y est encore. C'est là que le verrou de la première
section compte le plus.

- **`prefetch_count` plutôt que `basic.get`.** Par défaut, le worker demande chaque message, un aller-retour chacun.
  Symfony 8.2 ramène `prefetch_count` avec un vrai consommateur (symfony/symfony#65924) : le courtier pousse d'avance
  jusqu'à ce nombre de messages, et la latence de la file tombe presque à rien. Gardez-le petit, de 1 à 10, pour des
  gestionnaires lents : les messages poussés vers un worker l'attendent, même quand un autre est libre.
- **`confirm_timeout` depuis Symfony 8.2.1.** En 8.2.0, avec `prefetch_count`, un message publié depuis un worker avec
  `confirm_timeout` échouait avec « unexpected method received » (symfony/symfony#68668) : la livraison suivante du
  courtier était lue à la place de la confirmation. Symfony 8.2.1 (2026-12-10) publie sur une connexion à part pendant
  que le transport consomme (symfony/symfony#68689), et le verrou du gabarit tient la 8.2.1 : avec
  `symfony/amqp-messenger` 8.2.1 ou plus récent, activez l'option pour attendre la confirmation du courtier pour chaque
  message publié.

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
                    confirm_timeout: 5 # seconds; Symfony 8.2.1 or later, symfony/symfony#68689
```

## Plusieurs workers ou `--concurrency`

Mesuré pour cette page le 2026-12-11 : 400 messages dont le gestionnaire attend 20 ms, comme le ferait un appel à un
tiers, puis 80 messages de 200 ms ; Redis 7 et PostgreSQL 17 sous Docker, PHP 8.5.13, Messenger 8.2.1 et
`amphp/parallel` 2.4.0, sur un Apple M1 Pro de 8 cœurs. Les workers étaient démarrés et inactifs avant la mise en file
des messages ; chaque temps est la médiane de trois passes, du premier message mis en file au dernier traité.

| Transport, gestionnaire | 1 worker | 4 workers | `--concurrency=4` | 8 workers | `--concurrency=8` |
|---|---|---|---|---|---|
| Redis, 20 ms | 11,0 s | 2,9 s (3,8×) | 4,0 s (2,7×) | 1,7 s (6,6×) | 3,7 s (3,0×) |
| PostgreSQL (Doctrine), 20 ms | 12,9 s | 3,6 s (3,6×) | 4,5 s (2,9×) | 1,9 s (6,7×) | 4,2 s (3,0×) |
| Redis, 200 ms | 17,0 s | 4,6 s (3,7×) | 5,6 s (3,0×) | 2,4 s (6,9×) | 4,6 s (3,7×) |

Plusieurs workers croissent presque avec leur nombre, jusqu'aux cœurs ; un seul worker avec `--concurrency` gagne
moins, et à peine plus à 8 qu'à 4 : son parent lit chaque message et le confie à un enfant, après une sonde de chaque
classe. Lancez plusieurs workers — `numprocs` de Supervisor, répliques du conteneur — pour le débit ; gardez
`--concurrency` pour des gestionnaires lents là où un seul processus doit tenir la file, et mesurez-le sur les
gestionnaires de l'application. Avec Redis, chaque worker a besoin de son propre nom de consommateur.

## Les paquets PHIL

Les paquets qui envoient des messages ne fixent aucun transport : l'application les route. Ce que chacun garde déjà, et
ce qu'il attend de l'application :

| Paquet | Ce qu'il garde | Ce que l'application donne |
|---|---|---|
| `phil/newsletter-bundle` | Une campagne met chaque envoi en file une seule fois, sous un identifiant tiré de la campagne et de l'abonné, et une nouvelle tentative remet en file ceux qu'un lot refusé a laissés ; un envoi est réservé avant d'être fait ; les webhooks d'audience gardent un `webhook-id` par événement ; la boîte des rebonds et la confirmation d'un abonnement sont lues et envoyées sous un verrou, et l'abonnement garde le moment du départ de sa confirmation | `lock.factory` sur un stockage partagé, un `redeliver_timeout` au-dessus de la mise en file de la plus grosse campagne |
| `phil/notifications-bundle` | Un résumé marque ses notifications avant de les envoyer ; avec `delivery.dedupe`, un envoi et la publication sur les canaux de diffusion sont réservés avant d'être faits, chacun sous une clé qui lui est propre ; les messages par destinataire partent par lots | `delivery.dedupe` activé, sur un stockage partagé, dès qu'un worker traite les notifications |
| `phil/import-wizard` | `Importer::commit()` refuse un plan qui a changé depuis l'aperçu, pas un plan déjà écrit | Le gestionnaire de son message d'importation : un verrou nommé d'après l'importation, une marque des importations faites, et un transport à lui, avec un `redeliver_timeout` au-dessus de la plus longue importation |

Les planifications de ces paquets ont un état et, quand `lock.factory` existe, un verrou posé par Symfony Scheduler :
plusieurs workers d'une même planification envoient chaque message récurrent une seule fois.

## Sources

- Matt Mochalkin, [Redis Streams, RabbitMQ or PostgreSQL: what the transport changes for a Symfony 8.2
  Messenger](https://dev.to/mattleads/redis-streams-rabbitmq-or-postgresql-what-the-transport-changes-for-a-symfony-82-messenger-44il)
  (dev.to, 2026-12-07) ; ses mesures sont celles de l'auteur, sur une seule machine
- [Messenger: transport configuration and deploying to production](https://symfony.com/doc/current/messenger.html)
  (symfony.com)
- [The Lock component](https://symfony.com/doc/current/components/lock.html) (symfony.com)
