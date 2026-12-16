# Extension points

WebSkeleton is a template: a site starts from a copy and owns every file of it. This page lists what a site usually
adds or changes first, where it lives, and what the rest of the template expects of it.

## Contexts

| What | Where | What the template expects |
|---|---|---|
| A bounded context | `src/<Context>/{Domain,Application,Infrastructure}`, its name in `$contexts` of [`phil-dev.php`](../phil-dev.php) | Deptrac checks its layers and that it uses only itself and `src/Shared`; `bin/console make:ddd:*` writes it in this layout, see [Identifiers and the DDD Maker](ddd.md) |
| An identifier | `Domain/`, as [`AccountId`](../src/Account/Domain/AccountId.php), its DBAL type in `Infrastructure/Persistence/Doctrine/Type` | The type is registered under `doctrine.dbal.types`; a controller types its argument with the identifier class |
| An entity | `Infrastructure/Persistence/Doctrine/Entity/` of its context | Found by `auto_discover_entities`, with no mapping to write; `EntityDiscoveryTest` checks it |
| A command, a query and its handler | `Application/` of its context | Dispatched on the buses of `phil/ddd-bundle`; a message carries identifiers, never whole objects |

## Accounts

| What | Where | What the template expects |
|---|---|---|
| The member and its fields | [`User`](../src/Account/Infrastructure/Persistence/Doctrine/Entity/User.php), behind the [`Accounts`](../src/Account/Domain/Accounts.php) port | A field added needs a migration and a line in [`AccountPersonalData`](../src/Account/Infrastructure/Privacy/AccountPersonalData.php), the module of `phil/privacy-bundle` that exports and erases it |
| The roles | [`Role`](../src/Account/Domain/Role.php), `role_hierarchy` of [`security.yaml`](../config/packages/security.yaml) | `ROLE_ADMIN` above `ROLE_USER` |
| Who turns a feature flag on | [`AdministratorToggleAuthorizer`](../src/Account/Infrastructure/FeatureFlags/AdministratorToggleAuthorizer.php) and its neighbours | See [Feature flags and circuit breakers](feature-flags-and-circuit-breakers.md) |

## Pages and navigation

| What | Where | What the template expects |
|---|---|---|
| A page | an invokable controller in `Infrastructure/Http/Controller` of a context | Served under `/fr` and `/en`, found by `config/routes.yaml`; `RouteSmokeTest` requests it |
| An API endpoint | `Infrastructure/Http/Api` of a context | Served under `/api` |
| The main menu | [`MainMenuBuilder`](../src/Shared/Infrastructure/Menu/MainMenuBuilder.php) | `src/Shared` names the pages of a context by their route names, never by their classes |
| The administration | [`DashboardController`](../src/Shared/Infrastructure/Http/Admin/DashboardController.php), a CRUD controller in `Infrastructure/Http/Admin` of a context | Under `/admin`, for `ROLE_ADMIN` |
| The sitemap | [`LocalizedPagesUrlProvider`](../src/Shared/Infrastructure/Sitemap/LocalizedPagesUrlProvider.php), or another provider of `phil/sitemap-bundle` | Each page in both languages |
| The languages | `translations/`, `app.locales` | Each key in French and English, French by default |

## Bundles and the outside

| What | Where | What the template expects |
|---|---|---|
| A PHIL bundle | its `config/packages/phil_*.yaml` | Every bundle the template ships is configured there; the legal pages, the accessibility statement and the security headers are filled in before going live |
| A third party the site calls | `phil_circuit_breaker.yaml` | A circuit breaker around it, and the time limits of [Workers and time limits](workers.md) |
| A slow message | a Messenger transport and a worker | See [Workers and time limits](workers.md) |
| Accessibility checks in a workflow | see [Accessibility](accessibility.md) | Nothing of it is wired by default |
| Tailwind instead of phil-ux CSS | see [Tailwind instead of PHIL UX CSS](tailwind.md) | An optional step |

## Tasks and quality gates

| What | Where | What the template expects |
|---|---|---|
| A task | [`castor.php`](../castor.php) | Each task through Castor; `composer.json` holds no task script |
| An exception to a shared gate | [`phil-dev.php`](../phil-dev.php) | A context added to `$contexts`; a package used only by the configuration added to `unused.ignore` |
| A tooling file of the template | `.github/workflows`, `docker`, `vendor-bin`, the configurations of the gates | Kept as the template ships it; `castor template:drift` lists each change as a drift, so a change made on purpose is noted (README, "Upgrading from the template") |
