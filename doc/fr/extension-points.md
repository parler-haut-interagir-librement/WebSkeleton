<!-- phil-dev source-sha256=30dc02a702fc7818f54a292773b7f39ddd569b64a5c7b6db81b339203f51d065 -->
# Points d'extension

WebSkeleton est un gabarit : un site part d'une copie et en possède chaque fichier. Cette page dit ce qu'un site ajoute
ou change d'abord, où cela se trouve, et ce que le reste du gabarit en attend.

## Contextes

| Quoi | Où | Ce qu'attend le gabarit |
|---|---|---|
| Un contexte délimité | `src/<Context>/{Domain,Application,Infrastructure}`, son nom dans `$contexts` de [`phil-dev.php`](../../phil-dev.php) | Deptrac vérifie ses couches et qu'il n'emploie que lui-même et `src/Shared` ; `bin/console make:ddd:*` l'écrit dans cette organisation, voir [Identifiants et DDD Maker](ddd.md) |
| Un identifiant | `Domain/`, comme [`AccountId`](../../src/Account/Domain/AccountId.php), son type DBAL dans `Infrastructure/Persistence/Doctrine/Type` | Le type est enregistré sous `doctrine.dbal.types` ; un contrôleur type son argument avec la classe de l'identifiant |
| Une entité | `Infrastructure/Persistence/Doctrine/Entity/` de son contexte | Trouvée par `auto_discover_entities`, sans mapping à écrire ; `EntityDiscoveryTest` le vérifie |
| Une commande, une requête et son gestionnaire | `Application/` de son contexte | Distribuées sur les bus de `phil/ddd-bundle` ; un message porte des identifiants, jamais des objets entiers |

## Comptes

| Quoi | Où | Ce qu'attend le gabarit |
|---|---|---|
| Le membre et ses champs | [`User`](../../src/Account/Infrastructure/Persistence/Doctrine/Entity/User.php), derrière le port [`Accounts`](../../src/Account/Domain/Accounts.php) | Un champ ajouté demande une migration et une ligne dans [`AccountPersonalData`](../../src/Account/Infrastructure/Privacy/AccountPersonalData.php), le module de `phil/privacy-bundle` qui l'exporte et l'efface |
| Les rôles | [`Role`](../../src/Account/Domain/Role.php), `role_hierarchy` de [`security.yaml`](../../config/packages/security.yaml) | `ROLE_ADMIN` au-dessus de `ROLE_USER` |
| Qui allume un indicateur de fonctionnalité | [`AdministratorToggleAuthorizer`](../../src/Account/Infrastructure/FeatureFlags/AdministratorToggleAuthorizer.php) et ses voisins | Voir [Indicateurs de fonctionnalité et disjoncteurs](feature-flags-and-circuit-breakers.md) |

## Pages et navigation

| Quoi | Où | Ce qu'attend le gabarit |
|---|---|---|
| Une page | un contrôleur invocable dans `Infrastructure/Http/Controller` d'un contexte | Servie sous `/fr` et `/en`, trouvée par `config/routes.yaml` ; `RouteSmokeTest` la demande |
| Un point d'accès de l'API | `Infrastructure/Http/Api` d'un contexte | Servi sous `/api` |
| Le menu principal | [`MainMenuBuilder`](../../src/Shared/Infrastructure/Menu/MainMenuBuilder.php) | `src/Shared` nomme les pages d'un contexte par leur nom de route, jamais par leur classe |
| L'administration | [`DashboardController`](../../src/Shared/Infrastructure/Http/Admin/DashboardController.php), un contrôleur CRUD dans `Infrastructure/Http/Admin` d'un contexte | Sous `/admin`, pour `ROLE_ADMIN` |
| Le plan du site | [`LocalizedPagesUrlProvider`](../../src/Shared/Infrastructure/Sitemap/LocalizedPagesUrlProvider.php), ou un autre fournisseur de `phil/sitemap-bundle` | Chaque page dans les deux langues |
| Les langues | `translations/`, `app.locales` | Chaque clé en français et en anglais, le français par défaut |

## Bundles et extérieur

| Quoi | Où | Ce qu'attend le gabarit |
|---|---|---|
| Un bundle PHIL | son `config/packages/phil_*.yaml` | Chaque bundle que livre le gabarit s'y configure ; les mentions légales, la déclaration d'accessibilité et les en-têtes de sécurité se remplissent avant la mise en ligne |
| Un tiers que le site appelle | `phil_circuit_breaker.yaml` | Un disjoncteur autour de lui, et les délais de [Workers et délais](workers.md) |
| Un message lent | un transport Messenger et un worker | Voir [Workers et délais](workers.md) |
| Des vérifications d'accessibilité dans un workflow | voir [Accessibilité](accessibility.md) | Rien n'en est branché par défaut |
| Tailwind au lieu de phil-ux | voir [Tailwind à la place de PHIL UX CSS](tailwind.md) | Une étape facultative |

## Tâches et portes de qualité

| Quoi | Où | Ce qu'attend le gabarit |
|---|---|---|
| Une tâche | [`castor.php`](../../castor.php) | Chaque tâche passe par Castor ; `composer.json` ne porte aucun script de tâche |
| Une exception à une porte commune | [`phil-dev.php`](../../phil-dev.php) | Un contexte ajouté à `$contexts` ; un paquet employé seulement par la configuration ajouté à `unused.ignore` |
| Un fichier d'outillage du gabarit | `.github/workflows`, `docker`, `vendor-bin`, les configurations des portes | Gardé tel que le gabarit le livre ; `castor template:drift` signale chaque changement comme un écart, donc un changement voulu est noté (README, « Mise à niveau depuis le gabarit ») |
