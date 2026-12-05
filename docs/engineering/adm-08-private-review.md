# ADM-08 — Private local review

Status: owner approved private synthetic-only preview on 2026-12-03. This is an operator runbook, not evidence of a running preview or human acceptance. Refs #11 / #12 and the [approved acceptance specification](../content/catalog-administration-schema.md).

## Codespaces (approved 2026-12-03)

Use the repository's `r1/11-catalog-administration` branch, not main. Before creating a Codespace, verify personal included compute/storage quota and billing controls in GitHub Settings; only proceed if overage spending is blocked. Choose the smallest offered machine (2 cores where available), no prebuilds, and short idle timeout. Do not create more than one review Codespace. Stop when idle; storage still counts while stopped. Do not delete an existing Codespace or its data without owner approval.

The committed `.devcontainer` configuration starts a dedicated PHP/Node app container and PostgreSQL 18 service with a private Compose network and no published database port. Database trust authentication is for the isolated synthetic-only network, not a production configuration. No secrets are committed. Setup is explicit, not a post-create deployment.

In the Codespace terminal, check the checkout SHA and execute:

```sh
git rev-parse HEAD
bash .devcontainer/bootstrap.sh
```

Bootstrap refuses existing .env/config cache or nonempty review database, installs locked dependencies, migrates, builds and invokes only the guarded ADM-08 seeder. Four random local-only synthetic login passwords are generated in `/tmp/muzik-adm08-credentials` (mode 0600); inspect privately in the terminal and never paste them into chat, GitHub, screenshots or logs. Do not rerun bootstrap on a populated environment. If setup fails midway, report the stage and diagnostic; do not reset or wipe the database.

In the Ports tab verify port 8000 is Private (GitHub authentication required), never Public or Organization. Start the app only after this check:

```sh
php artisan serve --host=0.0.0.0 --port=8000 --no-reload
```

For approved auto-start, first confirm port 8000 is Private in the Ports panel, then run `bash .devcontainer/start-preview.sh --enable` once. This saves a Codespace-specific opt-in in ignored `storage/adm08-autostart.key`. The same command starts the existing initialized app if needed. The devcontainer postStartCommand and postAttachCommand invoke the same bounded, locked startup script; the attach hook is a fallback when the listener is not running on IDE reconnect. Each writes its latest safe diagnostic to lifecycle-start.log or lifecycle-attach.log in the private Codespace-specific backup directory. These hooks do not supervise or continually restart a process. Laravel 13 ServeCommand filters environment variables when .env reload is enabled; use --no-reload in Codespaces to preserve the guarded review origin variables in the HTTP child. Startup verifies both /up and the unauthenticated canonical HTTPS login redirect. Restart the server explicitly after changing .env. The startup script checks the opt-in, effective local configuration, existing synthetic accounts and built assets before starting; it never migrates, seeds, installs, builds, polls continuously or changes port visibility. If the existing port is busy it leaves the process alone. Verify visibility on every review; the script cannot independently inspect GitHub port visibility. Do not change it to Public or Organization. To disable future auto-start, remove only the local opt-in marker; stop the Codespace to stop its running processes. After pulling the devcontainer change, rebuild normally once to activate the lifecycle hook; do not use Full Rebuild or rerun bootstrap. If a rebuild loses existing initialization, auto-start skips rather than resetting anything.

The bind is inside the isolated container; there is no host-port mapping. Open the private forwarded HTTPS URL from the Ports tab. If the local endpoint returns 200 but the forwarded browser URL returns 502, verify HTTP protocol and Private visibility, then remove and re-add only port 8000 and verify Private again. This operator workaround was observed to recover forwarding; it is not an application fix. The app forces the exact configured Codespaces HTTPS origin only in the guarded local review container; it does not trust arbitrary forwarded headers or change production URL handling. Verify unauthenticated /admin/catalog redirects to the private HTTPS /login URL, then verify login and asset loading in the actual runtime. If any port is public, stop the server immediately. Stop the server and Codespace after review. No CI deployment or external tunnel.

## Explicit persistence and recovery (approved 2026-12-05)

The existing Compose volume is unchanged to avoid abandoning recoverable data. Codespaces preserves /workspaces across rebuilds; Docker volumes are not a sufficient backup (Full Rebuild can clear them). The operator-only database-review.sh stores logical archives outside the repository in a Codespace-specific directory under /workspaces, mode 0700; no upload or Git commit. Storage counts against included quota. Preserve archives; stop if quota is insufficient. No automatic backup schedule or keep-alive.

The client must match PostgreSQL major 18. The image installs postgresql-client-18 from the official PostgreSQL signed APT repository. In an existing Bookworm review container with an older client, run `bash .devcontainer/upgrade-review-client.sh` explicitly before backup; this changes only client packages, not the database or its volume. Do not rebuild to upgrade before a verified backup.

Before rebuild and after meaningful review mutations, run:

```sh
bash .devcontainer/database-review.sh status
bash .devcontainer/database-review.sh backup
```

If schema is missing, do not rebuild again. Check existing Docker volumes read-only from an already authorized Docker host if available (docker volume ls / docker volume inspect); do not expose or mount the Docker socket, prune, remove, or attach an unknown volume to a running database. If an old volume exists, investigate recovery before initialization. If host access is unavailable, record the limitation; do not claim the old volume is gone. Check for a persistent archive with status. Restore only into an empty database using database-review.sh restore. If no recoverable archive/volume is available and the owner confirms that investigation is exhausted, run database-review.sh initialize-empty explicitly. This preserves .env and APP_KEY and runs only the existing migrations and guarded synthetic seeder. Nonempty schemas are refused. Never run either action from postStartCommand. Partial initialization failure requires diagnosis, not reset.

Inspect credentials privately. A restored database retains its previous password hashes; a backup does not contain plaintext passwords. If the credential file is missing and the four exact synthetic accounts remain, explicitly run `bash .devcontainer/recover-review-credentials.sh --reset-lost-synthetic-passwords` from the dedicated Codespace. It refuses existing credentials files, unexpected accounts, roles, unverified email or enabled two-factor secrets; changes only synthetic passwords and writes a new private mode-0600 file under /tmp. It never creates users or changes roles. Sign out stale browser sessions and verify login, then take a new backup. If recovery fails, preserve partial evidence and do not retry blindly. The /tmp credential file is not persistent; retain passwords privately outside GitHub/chat if needed. Do not publish backup files, cookie headers or credentials.

The app image sets C.UTF-8 and trusts only /workspaces/muzik-os in system Git configuration. Existing containers can use git config --global --add safe.directory /workspaces/muzik-os until a later safe rebuild. Do not rebuild merely to apply locale/Git fixes before recovery and backup.

## Local alternative: isolation prerequisites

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

## Accepted implementation and pending visual baseline

Owner-confirmed ADM-08 human checklist: [UX and responsive review](https://github.com/fusumivietnam/muzik-os/pull/12#issuecomment-7421790583), [accessibility and error handling](https://github.com/fusumivietnam/muzik-os/pull/12#issuecomment-7421832250). Accepted implementation SHA: `05d65e08612c5c54e40a0163033378fd2841eeb2`; [CI](https://github.com/fusumivietnam/muzik-os/actions/runs/47402325124). These are operator-reported observations, not automated screenshot comparisons.

Baseline capture remains pending: the repository has no Playwright dependency/configuration or browser runner. Do not install or download additional tooling without the applicable approval. On an authorized deterministic browser runtime, use the accepted implementation with isolated synthetic fixtures, fixed browser version/platform/fonts, 1440/390/320 CSS px, light/dark and explicit system preference, and stable non-sensitive fixture state. Capture index and all three entity detail types, contextual sheets, duplicate/long names, empty states and focus/error scenarios; keep credentials, session data and private URLs out of snapshots. Review differences manually before accepting any new baseline. Do not generate placeholders or bless changes merely to pass tests. Keep the accepted SHA separate from later test/documentation commits.

For the remaining lifecycle check, take a verified backup first, stop/start the existing Codespace (not rebuild), then inspect status and the latest start/attach logs and probe /up and the canonical guest redirect without manually launching the server first. Verify port visibility remains Private. Archive readability is not restore verification; rehearse restore only in a separately authorized empty isolated database, never by clearing the current review database. No second Codespace, extra quota, data deletion or deployment is implied.

### Approved CI browser baseline implementation

Playwright 1.65.2 and its locked Chromium are owner-approved development-only tooling. The initial capture runs on ubuntu-26.04 (the observed successful browser runner), using the existing read-only CI workflow and synthetic CI-only accounts, never the private Codespace database. The initial capture verifies the accepted application tree at 05d65e0 before taking screenshots. The candidate contains only synthetic PNGs from authenticated catalog screens, not login screenshots, storage state, traces, HTML reports or credentials. Retention: three days. Review and commit the exact initial candidate before switching CI to `--update-snapshots=none`; remove the capture-only logic at that point. No automatic baseline updates. Strict pixel comparison (zero pixel differences) is the initial policy; investigate environment/font drift instead of relaxing it silently. Runner image revisions can still change within the fixed OS label.
