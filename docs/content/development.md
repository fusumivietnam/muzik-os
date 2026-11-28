# Development

## Deferred documentation portal

Deferred; do not run as part of R0. When separately approved, from the repository root: `cd docs`, `npm install`, `node scripts/snapshot.mjs`, `npm run build`. Initial lockfile generation and build verification are pending. The snapshot contains public issue titles, numbers, states and links only. No secrets are embedded. The placeholder URL must be replaced before any approved deployment. No separate deployment workflow is authorized.

## Application foundation

Pinned official starter revision: [50a9f6c1011183b6a005eda47625f910ea99fb80](https://github.com/laravel/react-starter-kit/tree/50a9f6c1011183b6a005eda47625f910ea99fb80). 179 text files were verified at import; the project retains its README and single CI workflow. Binary icons are omitted and the upstream SVG is retained. PHP 8.5 and Node 24 are verified in application CI, not production.

Use PostgreSQL 18 with separate local development and disposable test databases (muzik and muzik_test). Set local credentials in an untracked .env; never use production credentials for tests. Public registration is disabled using Fortify. No default real account provisioning or seeding is authorized.

Once genuine lockfiles exist, use composer install and npm ci, configure .env, generate an application key, migrate the local database and run npm run build. Run composer ci:check against a disposable test database. These commands are documented, not executed evidence.

## GitHub-native delivery

Issue acceptance and PR evidence are canonical; Projects and Milestones are optional native views, not duplicate status stores. The single CI workflow keeps locked installs, PostgreSQL test isolation, targeted tests and full regression. Download caches are keyed by lockfiles; never cache credentials, environment files, vendor or node_modules. CI summary reports actual step outcomes and checked-out SHA. Composer/npm audits are advisory during initial evaluation; inspect failures to distinguish advisories from service errors. Do not auto-upgrade dependencies or expose sensitive vulnerability details.

Owner-only setup (not configured by this PR): main ruleset requiring pull requests and CI check, blocking force pushes and deletion; verify solo-maintainer review policy before requiring another approver. Enable supported Dependabot alerts, secret scanning and push protection through Security settings; confirm no paid feature activation. Projects: one board with Backlog, Ready, In progress, In review, Done and native automation; Done only after verified main CI and issue closure. Milestones track accepted product gates. Connector cannot administer these settings or verify all security alerts. No automatic merge/deploy. Releases and Playwright artifacts remain deferred.
