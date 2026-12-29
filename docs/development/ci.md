# Continuous integration (CI)

The workflows live in `.github/workflows/`:

| File | What it does |
| --- | --- |
| `ci.yml` | checks, tests, the Docker image |
| `nightly.yml` | starts the full run of `develop` every night |
| `release.yml` | builds, signs and publishes the package of a release tag ([Signing releases](signing.md)) |
| `deploy-demo.yml` | brings a release to the [demo instances](#the-demo-instances) |
| `update-develop.yml` | brings `develop` up to a release |
| `clean-images.yml` | deletes container images nobody needs |
| `dependency-updates.yml` | tests, repairs and releases dependency updates every night ([Automatic dependency updates](dependency-automation.md)); it calls `dependency-cycle.yml`, `dependency-review.yml` and `dependency-repair.yml` |
| `dependency-quality.yml` | the mechanical part of a repair, on the pull request of the automation |
| `develop-package.yml` | builds the test package `dev-develop` |

`.github/dependabot.yml` proposes dependency updates once a week.

## How a change reaches a release

- **Maintainers** commit directly to `develop`. Every push gets the quick run, every night the full run.
- **Contributions** come as a pull request to `develop`.
- **A release** is a pull request `develop` → `main`. Its CI run is the test of the release. After the merge a
  maintainer tags the merge commit `vX.Y.Z`; the tag builds the package and the release image.

The details and the version numbers: [versioning.md](versioning.md).

## When the CI runs

| Event | What runs | Test matrix |
| --- | --- | --- |
| Pull request to `main` or `develop` | everything; image `:<branch>` | PHP 8.3 and 8.5, each with MariaDB 11 and MySQL 8.4 |
| Pull request that changes only documentation | the [fast path](#fast-path-only-documentation-changed) | – |
| Push to `develop` | the [quick run](#the-quick-run-and-the-nightly-run); image `:sha-…` | PHP 8.5 with MySQL 8.4 |
| Every night, on `develop` | everything and `npm audit`; image `:develop`, badges; an issue when a job fails | PHP 8.3–8.6 × both databases, and PHP 8.3 with MariaDB 10.11 |
| Push to `main` | image `:main` and `:sha-…`, container scan, badges – no tests | – |
| Push to `main` that changes only documentation | nothing | – |
| Tag `vX.Y.Z` | image `:X.Y.Z`, `:X.Y`, `:latest` (`:X` from 1.0), container scan; `release.yml`, then the demos and `develop` | – |
| Monday night, on `main` | everything and `npm audit`; a fresh image of `main`; an issue when a job fails | as every night |
| *Run workflow* by hand | everything and `npm audit`; on `develop` also the image `:develop` and the badges | PHP 8.3–8.6 × both databases |
| Push to another branch | nothing: open a pull request (a draft is enough) | – |

**`main` and tags run no tests.** The merge commit on `main` is what its pull request tested, so the push and the tag
only publish. This is safe only while nobody can push to `main` past a pull request – see
[Repository settings](#repository-settings).

**Cancelling.** A new commit cancels the run of the commit before on a pull request and on `develop`. Runs of `main`, of
a tag and the weekly run are never cancelled.

**PHP 8.6** is experimental: a failure there is shown but does not fail the run.

**Images.** The image of a pull request is `ghcr.io/kasmin-org/kasmin:<branch>` (`/` becomes `-`). A branch named like a
tag of the release images (`latest`, `main`, `1.2.0`, `sha-…`) gets `branch-` in front, so that it never overwrites
them. Pull requests from forks and from Dependabot build the image without publishing it. Images of pull requests are
not signed; all others are ([Signing releases](signing.md#docker-images-cosign)).

### The quick run and the nightly run

A push to `develop` runs only what finds most mistakes: the documentation check, code style and static analysis, one
test job (PHP 8.5, MySQL 8.4, tables with the prefix `kasmin_`) and the replay of two camp years. Next to them the image
of the commit is built and published as `:sha-…` only.

Everything else – the full matrix, webhoster limits, installer, upgrade, Semgrep, OWASP ZAP, container and GUI tests,
Trivy, `npm audit`, the badges – follows in the night. `nightly.yml` runs on `main` (a scheduled workflow always runs
on the default branch) and starts `ci.yml` on `develop` with the input `nightly`. It does nothing when the newest commit
of `develop` has already passed a full run. Only a full run sets the tag `:develop`. When a job fails, the nightly run
opens the issue *Nightly run of develop failed* (the weekly run: *Weekly check failed*) or comments on the open one.

To get the full run at once: *Actions → CI → Run workflow*, branch `develop`.

### Fast path: only documentation changed

The first job, *Only documentation changed?* (`changes`), lists the changed files of a pull request (or of a push to
`main`). When **every** file is documentation, the jobs that test or build the code are skipped and only the job
*Documentation* runs: one to two minutes instead of fifteen.

Documentation is:

- `docs/**/*.md` and the images in `docs/` (`.png`, `.jpg`, `.jpeg`, `.gif`, `.svg`, `.webp`);
- `*.md` at the root of the repository;
- `.github/ISSUE_TEMPLATE/**`, `.github/pull_request_template.md`, `.github/CODEOWNERS`.

Everything else gets the full run – also `LICENSE` and `VERSION` (tests and the release read them), `docs/.htaccess`
(part of the package), the workflows, `.markdownlint-cli2.jsonc` and `tests/ci/check-docs.php`. So does a pull request
that changes documentation and code, and every case in which the job cannot tell. Pushes to `develop`, tags, the
nightly, the weekly and a manual run never take the fast path.

Two things keep the required checks working in the fast path. Keep them when you change `ci.yml`:

- **No `paths-ignore`.** A workflow that does not start never reports its checks, and the pull request waits for ever.
  A job that its `if:` skips counts as passed.
- **The job `tests-docs-only`.** A skipped matrix job reports under one name with the matrix expressions left in it,
  not under the four names the rule set requires. `tests-docs-only` reports these four names instead; it passes when
  *Documentation* passed. Its matrix must stay the pull request matrix of the job `tests`. The matrix job *Upgrade* has
  no such stand-in: never make its checks required.

## Required checks

A pull request to `main` or `develop` merges only when these checks have passed. The names are the names of the jobs:
renaming a job, or changing the pull request matrix of the tests, means changing both rule sets at the same time.

- `Documentation (Markdown lint, links, languages)`
- `Code style, static analysis, audit`
- `Tests (PHP 8.3, mariadb:11)`, `Tests (PHP 8.3, mysql:8.4)`, `Tests (PHP 8.5, mariadb:11)`,
  `Tests (PHP 8.5, mysql:8.4)`
- `Replay of two camp years`
- `Webhoster limits (128 MB, 30 s)`
- `Installer (bootstrap script + web installer)`
- `Security scan (Semgrep)`
- `Docker image`
- `Container (variables, TLS, Let's Encrypt)`
- `GUI tests (phone and desktop)`

Never require a check that a pull request does not run (PHP 8.6, `npm audit`, *Upgrade*): it would wait for ever. The
job *Documentation* has no `needs`, no matrix and no condition that skips it in a pull request, so it reports in every
one; keep it that way.

## Reproducing a failure locally

All commands run from the root of the repository, with the development containers of [setup.md](setup.md) or a local
PHP.

| Job | Locally |
| --- | --- |
| Documentation | `npx markdownlint-cli2@0.24.1` and `php tests/ci/check-docs.php` |
| Code style, static analysis, audit | `composer validate --strict`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse --memory-limit=1G`, `vendor/bin/rector --dry-run`, `node --test tests/js/*.test.mjs`, `composer audit` |
| Tests | [below](#tests) |
| Replay of two camp years | `DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/phpunit --group replay` |
| Webhoster limits | [below](#webhoster-limits) |
| Security scan (Semgrep) | `docker run --rm -v "$PWD:/src" -w /src semgrep/semgrep semgrep scan --config p/php --config p/secrets --error --exclude vendor --exclude node_modules` |
| Dynamic security scan (OWASP ZAP) | `sh tests/zap/scan.sh http://127.0.0.1:8000 zap-report` against a demo instance ([setup.md](setup.md)) |
| Docker image, Container | `docker build -t kasmin:ci .` and `tests/docker/container.sh kasmin:ci` |
| GUI tests | `npm ci && npx playwright install chromium`, then `KASMIN_URL=http://127.0.0.1:8000 npx playwright test` against an instance with demo data |
| Installer, Upgrade | the steps of the job in `ci.yml` are plain shell commands; *Upgrade* uses `tests/upgrade-web.sh` and `tests/upgrade-check.php` |

The rules behind PHPStan, Rector and the baseline: [guidelines, section 3](guidelines.md#3-foundations-and-standards).

### Tests

```sh
# SQLite in memory, in parallel (fast, no database container needed)
docker compose -f compose.dev.yaml run --rm --no-deps -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app \
  php artisan test --parallel

# MariaDB of the development containers, in parallel: once, allow the test databases ...
docker compose -f compose.dev.yaml exec db mariadb -uroot -proot \
  -e "GRANT ALL PRIVILEGES ON \`kasmin\_test\_%\`.* TO 'kasmin'@'%'"
# ... then
docker compose -f compose.dev.yaml run --rm app php artisan test --parallel

# One test class or method (not in parallel: starting the processes costs more than it saves)
docker compose -f compose.dev.yaml run --rm app php artisan test --filter=InvoicesTest
```

- The CI tests on MariaDB and MySQL because they compare text and order JSON keys differently from SQLite. A test that
  passes on SQLite and fails in the CI usually depends on one of the two.
- The jobs with PHP 8.5 run with `DB_PREFIX=kasmin_`. To reproduce: add `-e DB_PREFIX=kasmin_` and a database of its own
  (`-e DB_DATABASE=kasmin_prefix`).
- Every parallel process has its own database (`kasmin_test_1`, `kasmin_test_2`, …), its own storage folder
  (`storage/framework/testing/parallel/<n>`) and its own cache. The CI uses 4 processes, one per core; more are not
  faster.
- `--recreate-databases` rebuilds the test databases, e.g. after switching to a branch with other migrations.
- Never start two runs without `--parallel` on the same database at the same time.
- A test must not write to a fixed path outside `storage_path()` or use a fixed network port: another process may use
  the same one. Use `tempnam()` and ask the system for a free port.
- A test that creates or drops tables itself calls `$this->freshDatabase()` before and after: the next class of the
  process goes on with that database.
- The databases of the CI live in memory without durability (`tests/ci/fast-database.php`). Never run that script
  against a database whose data you need.
- Every test job stores the time of each test for 14 days: `gh run download <run> -p 'junit-*'`. The job summary names
  the processor of the runner; the same job differs by up to 60 % between runners.

### Webhoster limits

The job proves that every heavy operation fits into a small hosting package: `memory_limit` 128 MB and 30 seconds per
request. Its suite `tests/Webhoster` has its own configuration `phpunit.webhoster.xml`; every measurement is shown in
the summary of the job.

```sh
# about 8 minutes, with a SQLite file
touch database/webhoster.sqlite
DB_DATABASE=$PWD/database/webhoster.sqlite php -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.webhoster.xml

# as in the CI, with MariaDB (a database of its own)
DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=kasmin_webhoster DB_USERNAME=kasmin DB_PASSWORD=kasmin DB_PREFIX=kasmin_ \
  php -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.webhoster.xml
```

- **OPcache must be on** (`opcache.enable_cli=1`), as at every hoster: otherwise the compiled code counts towards the
  128 MB, and the tests refuse to run.
- **Not in parallel, each test in a process of its own:** ParaTest would not pass the limit on, and a request at a
  hoster starts fresh as well.
- **The JIT is off** (`opcache.jit=off`) here and in the job *Installer*: with it PHP 8.3 crashes now and then
  ([php-src #26124](https://github.com/php/php-src/issues/26124)), and web hosters have it off.
- `WEBHOSTER_MEMORY_MB=1024` lifts the limit to see how much a failing operation needs.
  `WEBHOSTER_CAMP_SIZE=<n>` changes the number of participants
  ([Hosting](../installation/technical/requirements.md#how-many-participants-fit-into-128-mb)).
- *Test was run in child process and ended unexpectedly* without a PHP error means the process was killed. The step
  *Crashed processes* shows what the kernel logged.

## Cleaning up container images

Every run that publishes an image leaves one in `ghcr.io/kasmin-org/kasmin`. `clean-images.yml` deletes, every Sunday,
what nobody needs any more:

| Image | Stays |
| --- | --- |
| a release (`X.Y.Z`, `X.Y`, `X`, `latest`, a pre-release) | always |
| `main` and `develop`: the newest of each | always |
| a commit (`sha-…`) pushed to `main` | 180 days |
| any other commit (`sha-…`) | 30 days |
| a branch (`<branch>`) | while its pull request is open |
| anything younger than a day | a build may still be pushing it |

An image is an index that points to untagged parts; a signature is a tag `sha256-…` that points to the image. Parts,
signatures and attestations stay exactly as long as their image.

The logic is `tests/ci/clean-images.php` (tests: `tests/Unit/Ci/CleanImagesTest.php`). It **stops without deleting
anything** when an answer of GitHub is not what it expects – a page that cannot be read, tags in the registry that the
list of versions does not know, a manifest of a kept image that cannot be read. Run it again; when it stops again, read
the message before anything else.

A manual run (*Actions → Clean up container images → Run workflow*) only lists what it would delete. Clear *dry-run*
to delete. A run deletes at most `max_delete` versions (300 unless set, never more than 800: the token of a workflow
has 1,000 requests an hour); the rest waits for the next run. `keep_commits` is for tidying up once: with a number,
only that many of the newest commit images stay, and only while they are young enough.

Locally, the same list (a token with `read:packages`; without `--delete` nothing is deleted):

```sh
git rev-list --first-parent origin/main > /tmp/main-commits
GITHUB_TOKEN=… php tests/ci/clean-images.php --repository=kasmin-org/kasmin --main-commits=/tmp/main-commits
```

## The demo instances

demo-de.kasmin.org and demo-en.kasmin.org run on shared web hosting, like the installation of a club.

**After a release they update themselves.** `deploy-demo.yml` only asks them to (`POST /system/hooks/update`) and checks
that the new version runs. So every release tests the real way of an update. The workflow uploads nothing. When a demo
refuses or does not answer, the job fails and names the reason; the demo tries again by itself within a day.

**A new installation** is for a release that cannot take over the old database (as 0.66 did), or for a demo that no longer
works. Only a maintainer starts it, for one demo at a time:

1. Make a backup, then empty the web space and the database. The workflow never does that. The domain keeps pointing to the
   folder `public`.
2. *Actions → Deploy demo instances → Run workflow*, *method* `reinstall`, *demo* `de` or `en`.

What happens then (`tests/ci/demo/reinstall.sh`):

- The runner checks the signature of `kasmin-setup.php` of the latest release and looks at the web space by FTPS. When
  something is there, it stops before it uploads anything.
- It uploads the set-up script and a small start file (`tests/ci/demo/start.php`) with a random name and key. The start
  file lets the set-up script download the package on the server, check its signature and unpack it, in short requests.
  The database must be empty as well.
- The start file writes the settings of the demo from the secrets of its environment into `.env` and compares every file
  with the list of checksums of the package.
- The start file and its folder are removed, also after a failure and when the run is cancelled.
- The demo sets up its demo data, and the same checks run as after an update.

After a failure during the download the web space is still empty: start the workflow again. After a later one, empty the web
space and the database first; the job stops when it finds something.

## Repository settings

The workflows rely on these settings. A workflow cannot change them; a maintainer sets them once.

- **Rule set of `main`:** a pull request is required, with the [required checks](#required-checks) and *Require
  branches to be up to date before merging*. Whoever may bypass the rule set can push untested code to `main`: for
  emergencies only.
- **Rule set of `develop`:** the same required checks for pull requests. Maintainers push directly, as bypass actors.
- **Rule set for tags `v*`:** only maintainers create, move or delete release tags.
- **Actions → General:** *Allow GitHub Actions to create and approve pull requests* is on. *Update develop after a
  release* needs it when `develop` cannot be fast-forwarded. A pull request opened by a workflow starts no CI run:
  close and reopen it.
- **`develop` after a release:** a rule set does not accept the token of a workflow as a bypass actor, so the workflow
  cannot push to `develop`. The maintainer fast-forwards `develop` right after the tag; otherwise the workflow opens a
  pull request `main` → `develop`.
- **Package `kasmin` → Manage Actions access:** this repository has the role *Admin*. Without it the clean-up of the
  images may list but not delete.
- **Environments:** `release` allows only the tag pattern `v*` and has no required reviewers
  ([Signing releases](signing.md#one-time-set-up-maintainer)).

## Secrets and variables

Only the names; the values are in the secrets store of the maintainers.

| Where | Names | For |
| --- | --- | --- |
| environment `release` | `KASMIN_SIGNING_KEY`, `KASMIN_SIGNING_KEY_PASSWORD` | the signature of a release |
| environments `demo-de`, `demo-en` | `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `HOOK_TOKEN`, `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` | one demo instance each |

Everything else works with the `GITHUB_TOKEN` of the run. No job that runs code of a pull request sees a secret, and
only the job that signs an image may request an OIDC token.
