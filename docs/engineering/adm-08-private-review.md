# ADM-08 — Private local review

Status: owner approved private synthetic-only preview on 2026-12-03. This is an operator runbook, not evidence of a running preview or human acceptance. Refs #11 / #12 and the [approved acceptance specification](../content/catalog-administration-schema.md).

## Isolation prerequisites

Use a dedicated disposable checkout of the exact reviewed PR head and a new empty PostgreSQL 18 database named `muzik_adm08`, with a locally provisioned database account restricted to that database. Do not use the application VPS, production database, shared staging data, tunnels, public ingress, GitHub Pages or public workflow artifacts. Use the PHP 8.5 / Node 24 candidate runtime already exercised by CI. No new dependencies or hosting services are required by this runbook. The operator must have an authorized local runtime and browser.

## Bring-up (operator only)

After checking out the approved SHA into a separate directory:

```sh
git rev-parse HEAD
composer install --no-interaction --prefer-dist
npm ci
```

In that checkout only, copy `.env.example` to a new `.env`. Set APP_ENV=local, APP_DEBUG=false, APP_URL=http://127.0.0.1:8000, DB_CONNECTION=pgsql, DB_HOST=127.0.0.1, DB_DATABASE=muzik_adm08 and the dedicated local DB credentials. Never commit or transmit the environment file or credentials. Verify the database is new, empty and isolated before migrating. Do not use migrate:fresh, db:wipe or default db:seed.

```sh
php artisan key:generate
php artisan migrate
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Visit http://127.0.0.1:8000 only on the review machine. If SSR or asset delivery is unavailable, record the actual diagnostic rather than changing dependencies. Stop the local server when review ends.

## Synthetic review fixture setup

Use a separate terminal in the same checkout. In `php artisan tinker`, first check `app()->environment('local')` and `config('database.connections.pgsql.database') === 'muzik_adm08'`; both must be true. Confirm the empty catalog and users before proceeding. These examples are only for disposable review accounts, never actual role provisioning. The existing UserFactory provides verified synthetic users; override its default password with a reviewer-chosen local-only password entered privately, never a committed credential. For each of owner, editor, reviewer and publisher create a distinct fixture using `App\\Models\\User::factory()->create([...])` with name marked SYNTHETIC, email under example.invalid, catalog_role matching the fixture and password chosen locally. No sign-up route or authorization bypass is needed.

Use the owner/editor UI to create synthetic same-name Artists, long Vietnamese names, Releases and Recordings, ordered billing and repeated Recording track placements. Use a separate synthetic Source fixture via the existing Source factory if evidence review is required; record only synthetic rights in this disposable database using the existing PublicationService recordRights command and explicit synthetic reference/reason. Do not attach real URLs, recordings, documents or rights decisions. Use normal review/publication actions in the internal UI, not direct mutation of revision tables. Preserve an empty record for empty-state review. No default seed changes.

## Review and evidence

Follow the ADM-08 checklist on PR #12. Record exact checkout SHA, browser/version, viewport 1440/390/320 CSS px, theme, role, scenario, expected versus observed result and defect references. Exercise keyboard focus/order, long labels, stable ID selection, empty/validation states, role-denied actions, stale conflict recovery and publish/withdraw confirmation. Keep screenshots local/private; no tokens, cookies, passwords, private information or public uploads. Do not generate or replace Playwright baselines until owner acceptance. A local review is not deployment or permission to merge.

If runtime access is unavailable, mark ADM-08 blocked. Do not substitute CI success, a mockup, or publicly downloadable screenshots for private integrated human review.
