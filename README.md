# Platform

A small white-label multi-tenant platform. One Laravel application serves the central admin and every tenant. Each tenant gets its own MySQL database, its own domain, and its own branding. The tenant product in this repo is a contacts CRM: people, notes, tags, and a CSV import.

The central app lives on `platform.test`. Every other host is looked up as a tenant domain. Acme and Globex are the seeded demo tenants.

## Architecture

```
                         browser request
                               |
                     Host header selects the app
                               |
              +----------------+----------------+
              |                                 |
       platform.test                    any other host
       central app                      tenant app
              |                                 |
              |                    InitializeTenancyByDomain
              |                    looks the host up in domains
              |                                 |
              v                                 v
     database platform_central          one database per tenant
     central admins, tenants,           wl_acme, wl_globex, ...
     domains, branding, links,          users, sessions, contacts,
     impersonation log, tokens          notes, tags, imports
```

Branding rows and logo files live on the central side. The tenant database holds that tenant's users and CRM data. Creating a tenant creates its database and runs the tenant migrations. An unknown host returns 404.

## Stack

- PHP 8.4, Laravel 11, stancl/tenancy 3.8 (one database per tenant, prefix `wl_`)
- MySQL, Redis (cache and queue), database sessions
- Laravel Horizon for the queue workers
- Inertia and React (JavaScript), Tailwind, Vite
- PHPUnit, Laravel Pint

Central routes are named `central.*`. Tenant routes are named `tenant.*`. Authorization goes through policies.

## Features

### Central admin

A super admin or a support admin signs in on the central domain. Both can list tenants and open a tenant. A super admin can also create a tenant, rename it, suspend and reactivate it, delete it after typing its name, manage its domains, and edit its branding. Creation is a guided flow: details, domains, branding, the first admin, then review. The tenant id is the slug of the name (underscores, 1 to 50 characters) and is also the database name after the prefix.

### White-label

Each tenant has an app name, two colours, a support email, a logo, a favicon, and ordered sidebar and footer links. The tenant login page, the suspended page, and the signed-in layout use that branding. Logo and favicon URLs are served on the tenant's own host.

### Logins and roles

The central guard reads `central_admins`. The tenant guard reads `users` in the current tenant database. Central roles are `super_admin` and `support`. Tenant roles are `admin` and `user`. A tenant admin manages that tenant's users. The app keeps at least one admin, and an admin cannot reset their own password from the user admin screens (that goes through My account, which asks for the current password).

### Impersonation

A central admin can open a tenant as one of that tenant's users. A tenant admin can sign in as a user they outrank, which means a normal user and not another admin. A banner shows who is being impersonated, and Stop ends it. Both paths write an audit row. The audit log is a central screen and is visible to super admins only.

### Contacts CRM

Tenant users keep contacts with a phone, a company, notes, and tags. A contact is private to its owner unless it is shared. Admins see every contact in the tenant. The list searches and filters by tag. A CSV import runs on the queue. Deleting a user reassigns their contacts instead of dropping them.

## Requirements

- PHP 8.4 and Composer
- Node.js 22 or later, and npm (CI uses Node 22)
- MySQL on `127.0.0.1:3306`, user `root`, empty password, as in `.env.example`. CI uses the `mysql:8.0` image
- Redis on `127.0.0.1:6379`
- Laravel Herd, or any web server whose document root is `public/` and whose DNS answers `platform.test` and `*.platform.test`

Herd is what this repo is set up for. It resolves `*.test` to `127.0.0.1` and serves this directory on `platform.test`.

## Setup

Redis has to be running before `db:seed`. Branding writes go through the cache, and the cache store in `.env.example` is Redis. The queue worker is only needed once you import a CSV.

```bash
git clone <repo-url> platform
cd platform
composer install
npm install
cp .env.example .env
php artisan key:generate
```

`.env.example` points at a central database named `platform_central` and a tenant prefix `wl_`. Create that central database. Tenant databases are not created by hand: `db:seed` creates `wl_acme` and `wl_globex`.

```bash
mysql -u root -e "CREATE DATABASE platform_central CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate
php artisan db:seed
npm run build
```

If you change `DB_DATABASE` or `TENANT_DB_PREFIX` in `.env`, create the central database you named, and keep the prefix starting with `wl_`. The seeder drops and recreates only the `acme` and `globex` databases under that prefix.

Run the queue workers with Laravel Horizon in its own terminal:

```bash
php artisan horizon
```

`config/horizon.php` starts two supervisors. `provisioning` works only the `provisioning` queue, in its own pool, so a long CSV import never delays a new tenant. `default` works the `default` queue, where tenant jobs such as the import go. Locally each has one process. Both have a timeout of 300 seconds, the import job's limit, which stays below the queue's `retry_after` of 360. Provisioning times out at 120 seconds on the job itself. A job's own `$tries` overrides the supervisor's `tries`: the import job allows one try, and provisioning allows three.

Horizon and the queue use Redis database 0, which is the queue database in `.env.example`. Two checkouts pointed at the same Redis will take each other's jobs.

The dashboard is at http://platform.test/horizon. It is on the central host only: a tenant host such as `acme.platform.test/horizon` returns 404. Only a super admin can open it. A guest is sent to the central login, and a support admin gets 403. This is also true when `APP_ENV=local`, where Horizon would normally let anyone in.

The scheduler runs `horizon:snapshot` every five minutes for the dashboard's metrics graphs. Locally, run `php artisan schedule:work` in another terminal to get them. On a server, run `php artisan schedule:run` from cron every minute.

After each deploy, run `php artisan horizon:terminate`. Horizon finishes the jobs it is running and exits, and the process monitor (Supervisor, Forge, and so on) starts it again on the new code.

`composer run dev` starts four processes together: `php artisan serve` on port 8000, `php artisan horizon`, Laravel Pail, and `npm run dev`. Use that when nothing else is serving the app. With Herd, the site is already on `platform.test`, so run `php artisan horizon` and `npm run dev` instead. `php artisan serve` would be a second server, and the hosts below would not be it.

`npm run dev` is the asset server while you are changing the UI. Its CORS rule allows `*.test` origins, so tenant subdomains can load it. `npm run build` writes `public/build`, which Herd then serves on `*.platform.test`.

To rebuild the demo from scratch:

```bash
php artisan migrate:fresh --seed
```

That drops the central tables and, through the seeder, only the `acme` and `globex` tenant databases for the configured prefix.

## Opening the app

| Host | What it is |
| --- | --- |
| http://platform.test | Central admin. Sign-in is `/login`. |
| http://acme.platform.test | Acme, branded AcmeCRM. |
| http://globex.platform.test | Globex, branded GlobexHub. |
| http://not-a-tenant.platform.test | Unknown host. This app returns 404. |

Checked on the Herd site for this directory: those three app hosts return this Laravel app, and an unknown `*.platform.test` host returns this app's 404.

The demo also stores `app.acme.test` on Acme and `crm.globex.test` on Globex. Herd's DNS resolves those names, and nginx answers, but the page title is "Herd Studio". The request never reaches Laravel, because that hostname is not linked to this site. Add the hostname to this site in Herd before using it. That extra link was not added here, so a custom domain actually loading a tenant was not verified.

On a server that is not Herd, point `platform.test` and `*.platform.test` at `public/`. A custom domain works the same way once DNS sends it to this app: tenancy identifies the tenant from the `domains` table, not from the host being a subdomain of `platform.test`.

## Demo logins

Every password below is `password`. These accounts are for the local demo only. Do not reuse them anywhere else.

| Where | Email | Name | Role |
| --- | --- | --- | --- |
| http://platform.test | admin@platform.test | Platform Admin | Super admin |
| http://platform.test | support@platform.test | Platform Support | Support |
| http://acme.platform.test | admin@acme.test | Ada Okonkwo | Admin |
| http://acme.platform.test | ben@acme.test | Ben Alvarez | User |
| http://acme.platform.test | sam@shared.test | Sam Rivera | User |
| http://globex.platform.test | admin@globex.test | Omar Haddad | Admin |
| http://globex.platform.test | priya@globex.test | Priya Shah | User |
| http://globex.platform.test | sam@shared.test | Sam Okonkwo | User |

`sam@shared.test` is a different person in each tenant. The email matches. The account, the password check, and the session do not. Acme also has Chloe Berg (`chloe@acme.test`), Diego Chen (`diego@acme.test`), and Elena Duarte (`elena@acme.test`). Globex also has Quinn Adler (`quinn@globex.test`), Rosa Kim (`rosa@globex.test`), and Theo Berg (`theo@globex.test`). Same password.

Support can open tenants and impersonate. Support cannot create or change a tenant, and support cannot open the audit log.

## A five minute tour

Start Horizon first (`php artisan horizon`), or a new tenant stays on "Setting up…" and the import in the last step stays on "Waiting to start."

1. Open http://platform.test/login and sign in as `admin@platform.test` / `password`.
2. Open Tenants, then New tenant. Details: name `Northwind` (the id becomes `northwind`). Domains: a subdomain `northwind`, marked primary, which is `northwind.platform.test`. Branding: app name `Northwind`, two colours, a support email. First admin: a name and `ada@northwind.test`. No password is typed. Review, then Create tenant.
3. On the tenant page, once the tenant is active, open First admin credentials, press Reveal, and copy the generated password. Then open Branding. Change the app name to `Northwind Desk` and press Save branding.
4. Open http://northwind.platform.test/login. The page should show Northwind Desk. Sign in as `ada@northwind.test` with the revealed password. This person is the tenant owner. Open Users, create `Bea North` / `bea@northwind.test` / role User / password `password`. Log out. Sign in as `bea@northwind.test`. That is the user session.
5. In the central browser session (it is a different host, so it is still the super admin), open the Northwind tenant and press Log in as next to Bea North. Confirm. The tenant opens with the banner "You are impersonating Bea North". Press Stop.
6. Back on http://platform.test, open Audit log. The row names the tenant, Bea, and the super admin.
7. As Bea, on http://northwind.platform.test, open Contacts, then Import CSV. Upload a file like this:

```csv
name,email,phone,company,tags
Maya Chen,maya@northwind.test,+1 415 555 0101,Northwind,client
```

The import page moves from "Waiting to start." to a finished import, and Maya shows up under Contacts. The phone needs at least five digits.

## How it works

### Request flow

`CENTRAL_DOMAIN` (default `platform.test`) is the only central host. `routes/web.php` is limited to that host. Any other host falls through to `routes/tenant.php`.

`InitializeTenancyByDomain` loads the row in `domains`. The failure handler returns 404 rather than a tenancy exception. `PreventAccessFromCentralDomains` keeps tenant routes off the central host.

On a match, the bootstrappers run: the database connection switches to `wl_{tenant id}`, the cache manager is swapped for Stancl's tagged manager, the local disk root moves under that tenant's storage directory, and queued jobs are stamped with `tenant_id`. `EnsureTenantIsActive` re-reads the tenant and returns the suspended page with status 403. The domain resolver cache is off, so a suspension is not stuck behind a cached lookup. Tenancy is initialized before `StartSession`, so a tenant request uses the tenant database's `sessions` table.

### Two guards, two session stores

`config/auth.php` defines `central` (`CentralAdmin`, central database) and `tenant` (`User`, whichever database tenancy has selected). The default guard is `central`.

`UseTenantGuard` calls `Auth::shouldUse('tenant')` before the session starts on tenant routes. The session row's `user_id` is then the tenant user. Without that, login is only `guest:tenant`, and the row would be saved with an empty user id.

`SESSION_DOMAIN` is null, so the cookie (`platform_session`, from `APP_NAME`) is sent only to the host that set it. Acme's cookie is not sent to Globex or to `platform.test`. The same browser can be signed in as a central admin and as a tenant user at the same time, because those are different hosts and different `sessions` tables. Logging out of one host leaves the other signed in.

### Who can do what

Roles are columns (`central_admins.role`, `users.role`), not a separate permissions table. Policies are what allow or refuse a request.

Central (`TenantPolicy`, `ImpersonationLogPolicy`, `AuditEventPolicy`, and the `viewHorizon` gate in `HorizonServiceProvider`):

| Action | Super admin | Support |
| --- | --- | --- |
| List and view tenants | yes | yes |
| Impersonate a tenant user | yes | yes |
| Create, update, suspend, reactivate, delete, manage domains and branding | yes | no |
| Reveal or reset the first admin password | yes | no |
| Read the audit log, including credential access | yes | no |
| Open the Horizon dashboard | yes | no |

Tenant (`UserPolicy`, `ContactPolicy`, `NotePolicy`, `ContactImportPolicy`):

| Action | Admin | User |
| --- | --- | --- |
| Manage users, including delete and reset someone else's password | yes | no |
| Impersonate a user they strictly outrank | yes | no |
| List and create contacts | yes | yes |
| View a contact | every contact | own and shared |
| Update or delete a contact | any contact | contacts they own |
| Add a note | any contact they can view | own and shared |
| Change or delete a note | any note, including one whose author was deleted | notes they wrote |
| Import a CSV | yes | yes |
| See an import report | every import | their own |

An admin cannot delete themselves, reset their own password through the user admin screen, or impersonate another admin. A second impersonation cannot start while one is active. The first admin is the tenant owner. Nobody can delete the owner, change the owner's role or email, or reset the owner's password from the users screen. The owner changes that password on My account.

### First admin credentials

The wizard does not ask for a password. `CreateTenant` generates one (`Str::password(20)`). The demo seeder still passes `password`, so the logins above keep working, and the credentials card shows that demo password.

The plain password is stored once, encrypted with `APP_KEY`, on `tenant_admin_credentials` in the central database. The queued provisioning job receives only the tenant id. A super admin reveals it from the tenant page. That reveal is written to `audit_events` before the password is returned. Copying a hidden password uses the same reveal. Support can see the email and the login URL, and cannot reveal the password.

The copy is deleted the first time the owner changes their password on My account. The card then says the credentials are no longer available. A super admin can reset from that card: a new password is set on the owner, their other sessions are revoked, a new encrypted copy is stored, and the reset is audited. Rotating `APP_KEY` makes an existing copy unreadable, and the card shows the same "no longer available" message.

### Impersonation

Central impersonation uses stancl's `UserImpersonation`. The action checks the policy, refuses a suspended tenant, and checks the user exists in that tenant database. It then issues a single-use token. `UserImpersonation::$ttl` is set to 60 seconds. The URL is `https://{primary domain}/impersonate/{token}`. Opening that URL on a different tenant is rejected, and the token is still unused. Redeeming it signs in the tenant guard, deletes the token, and writes the impersonation onto the session.

A tenant admin impersonation does not use that token. It checks `UserPolicy::impersonate` (no nesting, not yourself, admin only, and only someone of lower rank), stores the same kind of session record, and signs in as the target.

If the audit insert fails, the action logs the target back out and forgets the session record. An impersonation with no row is cancelled.

`EnforceImpersonationLimit` ends a session older than `impersonation.max_minutes` (60). A missing or unreadable start time counts as expired. A central impersonation returns to the central tenant page. A tenant impersonation signs the original admin back in. `impersonation:close-stale` later closes a row the browser never came back to finish.

While the banner is up, password changes and email changes are refused with 403, including changes to someone else's account. Name and role changes stay allowed. Logout also ends the impersonation.

The audit log is append-only: the only route is the super-admin index. Support still gets a row when they impersonate. They cannot read the list.

### Branding cache

`CacheTenancyBootstrapper` replaces the cache manager with `Stancl\Tenancy\CacheManager` for the duration of a tenant. That subclass implements `__call`, which is what the `Cache` facade uses, and it tags every such call `tenant{id}`. A central admin saves branding with tenancy off. A facade `forget` in that state would miss the tagged key a later tenant request reads, and the old colours would stay cached.

`BrandingCache` is the only reader and writer of this entry. It is a singleton created with `cache()->store()`. `store()` is a real method, so the repository it returns is not tagged. The key is `branding:v1:{tenant id}`. The same untagged entry is used whether or not tenancy is on. It expires after one hour. Nothing here flushes the whole store, because a shared Redis holds other keys too.

The tenancy tests set `CACHE_STORE=array`. Laravel's array store supports tags (`ArrayStore` extends `TaggableStore`). Inside a tenant, Stancl's manager still calls `tags()`, and that call succeeds. It does not throw. The file and database drivers are the ones that throw `BadMethodCallException` ("This cache store does not support tagging."). This suite does not use them.

The array store still cannot show the tag isolation. Each bootstrap builds a new cache manager, and an array store only remembers values held by that object. Tagged writes vanish when tenancy ends, and they never share storage with the repository `BrandingCache` captured at boot. `RedisIsolationTest` points the cache at one Redis database so a tagged facade write and the untagged branding key can be read side by side. Acme's tagged key is invisible to Globex, and a facade write of `branding:v1:acme` does not replace the untagged entry.

### Queued CSV import

The upload is stored on the local disk while tenancy is initialized, so the file lands in that tenant's directory. `ImportContactsJob` is given the import id and nothing else. Serializing a model into the job would pin it to the connection that happened to be active at dispatch.

`QueueTenancyBootstrapper` puts `tenant_id` on the payload. The worker initializes that tenant before `handle()` and ends tenancy before the next job. The job's tag map is an instance property, so one worker process does not reuse another tenant's tag ids. The file is deleted when the import finishes. `tries` is 1 and `timeout` is 300.

The queue connection in `.env.example` is Redis. `DB_QUEUE_CONNECTION=mysql` is there for the day the driver is switched to `database`: the jobs table has to stay on the central connection, because the default connection points at the tenant database while tenancy is active. The tests that need a real queue switch to the database driver and call `queue:work --stop-when-empty` themselves. Provisioning listens on the `provisioning` queue. Each job's `$tries` overrides the Horizon supervisor's `tries`. In Horizon, an import is tagged `tenant:{id}`, and provisioning is tagged `provisioning` and `tenant:{id}`, so the dashboard can filter one tenant's jobs.

## Tests

Create the central test database once. The suite refuses to run against any other database name, and it refuses a tenant prefix other than `wl_test_`.

```bash
mysql -u root -e "CREATE DATABASE platform_central_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Fast suite, in-memory SQLite, array cache, array session, sync queue. It covers the central login and the central home redirect. It does not create tenant databases.

```bash
vendor/bin/phpunit
```

Tenancy suite, MySQL database `platform_central_test`, tenant prefix `wl_test_`, array cache, database sessions. It covers tenant provisioning, branding, users, contacts, imports, impersonation, the demo seeder, and the isolation tests. The Redis group skips unless `REDIS_TESTS=1`.

```bash
vendor/bin/phpunit --configuration=phpunit.tenancy.xml
```

Redis group. Needs the phpredis extension and a Redis server. The tests select database 15 and the prefix `wl_test_isolation_`, and they delete only keys with that prefix.

```bash
REDIS_TESTS=1 vendor/bin/phpunit --configuration=phpunit.tenancy.xml --group redis
```

Formatting:

```bash
vendor/bin/pint
```

The isolation requirements from the brief, and the tests that prove them:

| Requirement | Test class |
| --- | --- |
| Separate data. One tenant's rows, search, tag filter, and dashboard counts stay out of the other tenant. The same email is a different account. Central and tenant databases keep their own tables. | `Tests\Tenancy\Isolation\DataIsolationTest` |
| Separate sessions. A cookie from one host is a guest on the other, central and tenant cookies do not cross, an impersonated cookie does not cross, the session row lives in that tenant's table, logout of one host leaves the other signed in, and a failed login does not throttle the other tenant. | `Tests\Tenancy\Isolation\SessionIsolationTest`, `Tests\Tenancy\SessionIsolationTest` |
| Branding cache. Each host reads its own cache key, a central save refreshes only that tenant, and a logo is not served on the other host. On Redis, a tagged facade value does not cross tenants and does not replace the untagged branding entry. | `Tests\Tenancy\Isolation\BrandingCacheIsolationTest`, `Tests\Tenancy\Isolation\RedisIsolationTest` |
| CSV imports. An upload creates contacts only in that tenant and deletes the file, two jobs processed back to back stay in their own databases, a job started with no tenant initialized restores the right one, and import reports are not reachable across tenants. The queued payload carries `tenant_id`. The local disk writes into that tenant's directory. | `Tests\Tenancy\Isolation\CsvImportIsolationTest`, `Tests\Tenancy\Isolation\InfrastructureIsolationTest` |
| Impersonation links work only for the right tenant and the right user. A token is rejected on the other host, refused after 60 seconds, and follows its own tenant when the numeric user id matches. A tenant admin cannot impersonate another tenant, another admin, or a nested session. The audit row records the tenant and who impersonated whom. | `Tests\Tenancy\Isolation\ImpersonationIsolationTest` |

`Tests\Tenancy\Isolation\RouteAuditTest` fails the build if a new route is neither authenticated nor on the public allowlist. `InfrastructureIsolationTest` also asserts that a `Cache` facade write on the array store, inside a tenant, does not throw.

## Decisions and known limitations

Laravel 11's security support ended on 12 March 2026. This repo locks `laravel/framework` v11.57.2. Composer is told to ignore the advisory ids below (`config.policy.advisories.ignore-id` in `composer.json`) so it can still install that line. Five of them still include v11.57.2, and the fixes shipped on Laravel 12 or 13 only. The other four were fixed in earlier 11.x releases and are still listed. Staying on 11 is the stack for this project.

| Advisory | What it is | In range for v11.57.2 |
| --- | --- | --- |
| PKSA-yxbx-3c9s-cjt9 | Task output injection in `Concurrency::run()` (CVE-2026-128083). Fixed in 12.71.0 and 13.40.0. This app does not call `Concurrency`. | yes |
| PKSA-d5tc-s1qs-h781 | XSS on the debug error page (CVE-2026-102279). Fixed in 12.69.0. `.env.example` leaves `APP_DEBUG` on for local use. | yes |
| PKSA-m5cs-t1y6-qpcs | Temporary signed URL path confusion. Fixed in 12.61.1. | yes |
| PKSA-3r5d-mb8f-1qw9 | CRLF injection in the default email rule. Fixed in 12.60.0. | yes |
| PKSA-mdq4-51ck-6kdq | CRLF injection in the default email rule (CVE-2026-48019). The affected range includes all of 11.x. | yes |
| PKSA-b41t-wbzk-9q51 | TokenGuard authentication bypass (CVE-2026-114509). Fixed in 11.56.1. Sanctum is not installed. | no |
| PKSA-8qx3-n5y5-vvnd | File validation bypass (CVE-2025-27515). Fixed in 11.44.1. | no |
| PKSA-q46n-4fdk-zjr4 | Reflected XSS via a route parameter on the debug error page (CVE-2024-13919). Fixed in 11.36.0. | no |
| PKSA-qzrn-rnz3-85w1 | Reflected XSS via a request parameter on the debug error page (CVE-2024-13918). Fixed in 11.36.0. | no |

Other limits, on purpose or not yet built:

- Creating a user sets the password the admin typed. No invitation email is sent.
- Tags live in the tenant database and are unique by name inside that tenant. They are shared by every user there, not owned by one user.
- A private contact that exists in this tenant, but is not yours and is not shared, returns 403. An id that is not in this tenant returns 404.
- If the queue worker is killed before the job can fail, the import row can stay `pending` or `processing`. The page keeps polling. There is no sweeper for a stale import.
- The audit log is visible to super admins only. Support writes rows and cannot read them.
- Custom domains resolve in Herd's DNS and were not verified loading a tenant. See [Opening the app](#opening-the-app).

## Commits and pull requests

One feature per branch, branched from `main`, named `feat/<name>`. Commit small: one logical change. If the message needs "and", it is two commits.

`type(scope): description`

`type` is one of `feat`, `fix`, `chore`, `refactor`, `docs`, `test`, `perf`, `style`, `build`, `ci`. `scope` is short kebab-case. The description is short and lowercase. A body after a blank line can say why.

Do not commit `.env`, `vendor`, `node_modules`, or build output. Do not put an AI attribution in a commit or a pull request. Do not edit a migration that is already on `main`. Add a new migration.

Before a pull request: run both test suites and `vendor/bin/pint`. `git log main..HEAD` should show only your noreply author address, and the messages should contain no "Co-Authored-By" or "Generated with" line.

## What I learned

Multitenancy is when one app and codebase serves many tenants. Each tenants data is isolated and each one gets its own branding and domain. Central app is used by the central admins. The central db has the data of central admins and tenants. Each tenant has their own db. A tenant can also have more than one domain, but it needs to have one primary domain. There are many risks in impersonation, so it should be handled with caution, and the audit log tracks all the impersonation attempts that started, from start to end.
