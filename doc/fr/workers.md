<!-- phil-dev source-sha256=a7654da0c85fe411efc22caf400c5a228d63d1671c8df0e2b872b00b97af5e50 -->
# Workers et délais

WebSkeleton traite chaque message tout de suite, dans la requête qui l'envoie : les deux bus de `phil/ddd-bundle` sont
synchrones, et [messenger.yaml](../../config/packages/messenger.yaml) ne route rien vers un transport. Sous FrankenPHP
en mode worker (`castor up`), un worker PHP sert requête après requête : un appel qui attend tient son worker, et les
requêtes suivantes font la queue derrière lui. Cette page donne le délai de chaque appel sortant, la façon de passer un
travail lent à un transport et à un worker, les options de `messenger:consume` et ce que fait `--concurrency`.

## Les délais des appels

Un appel à un serveur qui ne répond plus attend le `default_socket_timeout` de PHP, 60 s par défaut, s'il n'a pas son
propre délai.

| Appel | Délai | Où |
|---|---|---|
| HTTP, chaque client | `timeout: 10`, la plus longue attente des octets suivants | `http_client.default_options` de [framework.yaml](../../config/packages/framework.yaml) |
| HTTP, `example.client` | `timeout: 5`, derrière son circuit `http.example` | le même fichier, et [phil_circuit_breaker.yaml](../../config/packages/phil_circuit_breaker.yaml) |
| SMTP | `?timeout=10` dans `MAILER_DSN`, en secondes, pour la connexion, les lectures et les écritures | `.env`, et Mailpit dans [compose.override.yaml](../../compose.override.yaml) |

Le `timeout` du client HTTP borne chaque attente, pas l'appel entier : un serveur qui envoie un octet toutes les neuf
secondes le tient aussi longtemps qu'il veut. Donnez aussi à un tiers un `max_duration`, à côté de son `timeout`, pour
l'appel entier. Le `timeout` d'un DSN SMTP vient avec Symfony 8.2 ; il accepte les décimales, `?timeout=2.5`.

Le formulaire de contact envoie son message dans la requête : avec `?timeout=10`, un serveur SMTP en panne tient la
page, et le worker de FrankenPHP, 10 s au lieu de 60.

## Un transport et un worker

Un message dont le gestionnaire est lent, ou appelle un tiers, va à un transport, et un worker le traite hors de la
requête. Les alertes de `phil/error-tracking-bundle` sont le premier candidat : un message `AlertErrorGroup`, envoyé
sur le bus de commandes par la page qui a échoué.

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

`MESSENGER_TRANSPORT_DSN` va dans `.env` avec le transport, comme `doctrine://default?auto_setup=0` ; le transport
Doctrine, que celui de `failed` emploie aussi, demande `composer require symfony/doctrine-messenger`, et sa table vient
alors dans la prochaine migration, `bin/console doctrine:migrations:diff`. Redis et AMQP ont leurs propres paquets. Le
gabarit ne règle aucun transport tant qu'aucun message n'en a besoin.

Un message porte des identifiants, jamais des objets entiers : le gestionnaire lit le reste quand il s'exécute, parfois
des minutes plus tard. Le bus de commandes exécute chaque gestionnaire dans une transaction Doctrine, dans le worker
comme dans la requête.

Le worker est un processus long, qu'un superviseur (systemd, Supervisor) relance chaque fois qu'il s'arrête :

```bash
bin/console messenger:consume async --time-limit=3600 --memory-limit=128M
```

Le travail lent et le travail urgent vont à des transports distincts, chacun avec son propre `messenger:consume`, pour
qu'un import de dix minutes ne retarde jamais une alerte. Un worker à qui l'on donne plusieurs transports,
`messenger:consume urgent async`, vide le premier avant de lire le second ; il traite toujours un message à la fois.

Après un déploiement, `bin/console messenger:stop-workers` demande à chaque worker de s'arrêter après le message en
cours, et le superviseur le relance sur le nouveau code. Le signal passe par `cache.app`, que tous les serveurs doivent
partager.

## Les options de `messenger:consume`

| Option | Ce qu'elle fait | Quand |
|---|---|---|
| `--time-limit=3600` | S'arrête après ce nombre de secondes, une fois le message en cours traité | Toujours, plus long que le gestionnaire le plus lent : la relance libère la mémoire et charge le nouveau code |
| `--memory-limit=128M` | S'arrête dès que la mémoire employée dépasse la limite | Toujours : une fuite finit en relance plutôt qu'en plantage |
| `--limit=500` | S'arrête après ce nombre de messages | Pour relancer souvent ; jamais pour mesurer, la relance est comptée dedans |
| `--failure-limit=10` | S'arrête après ce nombre de messages en échec | Quand une suite d'échecs veut dire qu'une dépendance est en panne |
| `--sleep=1` | Secondes d'attente quand les transports sont vides | Plus haut pour interroger la base moins souvent |
| `--stop-when-empty` | S'arrête dès que les transports sont vides | Par cron, plutôt que par un superviseur |
| `--concurrency=4` | Traite jusqu'à ce nombre de messages à la fois, chacun dans un processus enfant | Gestionnaires lents seulement : voir plus bas |
| `--fetch-size=8` | Messages lus par appel au transport, `--concurrency` par défaut | Avec `--concurrency`, pour lire d'avance |

Les suppressions de comptes échues tournent sur l'horaire de `phil/privacy-bundle`, avec `symfony/scheduler` :
`bin/console messenger:consume scheduler_phil_privacy`, avec les mêmes `--time-limit` et `--memory-limit`.

## `--concurrency` et sa sonde

`--concurrency=N` (Symfony 8.2) demande `composer require amphp/parallel`, que le gabarit n'inclut pas. Un processus
parent lit les messages et les confie à au plus N enfants ; chaque enfant démarre l'application entière, donc la
mémoire croît avec N.

Le parent range les messages par clé : bus, transport et classe du message. Le premier message de chaque clé passe
seul, comme sonde, pour savoir si son gestionnaire travaille par lots. Une clé traitée par lots est épinglée à un seul
enfant ; toute autre est répartie sur tous les enfants. Pendant la sonde d'une clé, seuls ses propres messages
attendent.

- Le résultat des sondes vit dans la mémoire du parent. Chaque relance sonde de nouveau chaque clé : `--time-limit`,
  `--memory-limit`, un déploiement ou un plantage. Un enfant remplacé au-delà de `--memory-limit` n'est pas sondé de
  nouveau, mais le parent s'arrête aussi au-delà de la limite, et sonde de nouveau une fois relancé.
- Un gestionnaire long ne gèle plus le parent : depuis Symfony 8.2.0 (symfony/symfony#68459), le parent saute un
  enfant occupé, et un enfant qui n'a pas répondu au vidage précédent, et le vide dès qu'il est libre. Seul un worker
  qui s'arrête vide tous les enfants d'un coup, et attend le plus occupé.
- Le gain vient des gestionnaires lents : appels à des tiers, documents, imports. Avec des gestionnaires très courts,
  le parent devient le goulot. Une classe traitée par lots ne gagne rien, puisqu'elle reste sur un seul enfant :
  lancez plutôt plusieurs workers. Avec plusieurs classes de ce genre, le gain est plafonné à leur nombre.
- Son auteur a mesuré 3,7 fois plus de messages à `--concurrency=4` et 7,5 fois à 8, sur 192 messages de 20 ms et
  24 cœurs (symfony/symfony#63650). Sur 8 cœurs, avec Redis et PostgreSQL, quatre workers ont fait mieux que
  `--concurrency=4`, et `--concurrency=8` à peine mieux que 4 : voir
  [Plusieurs workers ou `--concurrency`](messenger-production.md#plusieurs-workers-ou---concurrency).

Donnez aux messages lents leur propre transport et aux urgents un autre, consommé par un second `messenger:consume`, et
gardez `--time-limit` plus long que le gestionnaire le plus lent, avec ou sans `--concurrency`.

Ce dont chaque transport a besoin en production — `redeliver_timeout`, `--sleep` avec PostgreSQL, `prefetch_count`, le
nom d'un consommateur Redis — et les gestionnaires qu'un message traité deux fois laisse justes sont dans
[Messenger en production](messenger-production.md).

## Sources

- [Messenger: sync and queued message handling](https://symfony.com/doc/current/messenger.html), et sa section sur le
  déploiement des workers (symfony.com)
- [HTTP Client: timeouts](https://symfony.com/doc/current/http_client.html#dealing-with-network-timeouts) (symfony.com)
- Matt Mochalkin, [Messenger concurrency in Symfony 8.2: what the first message of every class costs
  you](https://dev.to/mattleads/messenger-concurrency-in-symfony-82-what-the-first-message-of-every-class-costs-you-3ne8)
  (dev.to, 2026-11-27)
