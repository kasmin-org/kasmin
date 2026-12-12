# Continuous integration (CI)

The CI lives in `.github/workflows/`: `ci.yml` (checks and tests), `nightly.yml` (starts the full run of `develop` every
night), `release.yml` (installable packages), `deploy-demo.yml` (brings a release to the demo instances and `develop` to
demo-dev) and `update-develop.yml` (brings `develop` up to a release);
`.github/dependabot.yml` proposes dependency updates. This page explains when which part runs, how the tests run in
parallel, how fast they are and how to run them the same way on your computer.

## When the CI runs

Every commit that reaches `main` is tested **in full** by its pull request. Until 1.0 the maintainers work directly on
`develop` and release through a pull request `develop` → `main` (see [versioning.md](versioning.md)); since the test
review of December 2026 a push to `develop` gets a **quick run** and `develop` gets the **full run every night**. The
workflows react like this:

| Event | `ci.yml` (CI) | Test matrix | `release.yml` (packages) | others |
| --- | --- | --- | --- | --- |
| Pull request to `main` or `develop` | all jobs; image `:<branch>` | pull request (4 jobs) | – | – |
| Pull request that changes only documentation ([fast path](#fast-path-only-documentation-changed)) | *Documentation* check; the other jobs skipped | – (passed by the check) | – | – |
| Push to `develop` | [quick run](#the-quick-run-of-develop-and-the-nightly-run): code style/static analysis/audit, tests, replay, documentation | 1 job: PHP 8.5, MySQL 8.4, prefix `kasmin_` | – | demo-dev, when the run passed |
| Nightly run (about 2:20 Vienna, on `develop`, `nightly.yml`) | all jobs + `npm audit`; image `:develop` + `:sha-…`, badges of `develop`; an issue if something fails | full + MariaDB 10.11 | – | – |
| Push to `main` (merge of a pull request) | Docker image `:main` + `:sha-…`, Trivy, badges | – | – | – |
| Push to `main` that changes only documentation | nothing (the image would not change) | – | – | – |
| Tag `vX.Y.Z` | Docker image `:X.Y.Z`, `:X.Y`, `latest`; Trivy | – | release `vX.Y.Z` with ZIP | demos, `develop` updated |
| Weekly run (Monday about 4:00 Vienna, on `main`) | all jobs + `npm audit`, an issue if something fails | full + MariaDB 10.11 | – | – |
| Manual run (*Run workflow*) | all jobs + `npm audit`; on `develop` also image and badges | full | – | – |
| Push to any other branch, pull request to another branch | nothing | – | nothing | – |

"Others" are *Deploy demo instances* (`deploy-demo.yml`) and *Update develop after a release*
(`update-develop.yml`); both start when *Release packages* has finished a tag, and *Deploy demo instances* also when the CI
of a push to `develop` has passed ([demo-dev](#demo-dev-the-newest-commit-of-develop)).

Every published Docker image (not those of pull requests) is signed with cosign in the job *Sign the Docker image* – the only
job with `id-token: write`, never for a pull request (98B) –, and every **stable** release of *Release packages* (package and
set-up script) with minisign in the environment *release*; pre-releases are published unsigned (97B), and since the test
review no branch gets a package (until then `develop` had the development release `dev-develop`). The job *Installer*
installs its own unsigned package with `--allow-unsigned` ([Signing releases](signing.md)).

```
  feature/x ──push──► (no CI run of its own)
      │
      └── pull request to main ──► CI: all jobs, small matrix ──► merge (last commit: VERSION, CHANGELOG date)
                                                                     │
                       main ──push──► CI: Docker image :main, Trivy, badges (coverage of the pull request)
                                                                     │
                                                     tag v0.47.0 ──push──► CI: release image (:0.47.0, :0.47, latest)
                                                                     └──► Release packages ──┬──► Deploy demo instances
                                                                                             └──► Update develop after a
                                                                                                  release: fast-forward
                                                                                                  develop (or a pull
                                                                                                  request main → develop)

  develop ──push──► CI: quick run (1 test job, code style, replay, documentation) ──passed──► Deploy demo instances:
     │                                                                                         package → demo-dev
     └── every night: nightly.yml ──► CI on develop (manual run, nightly=true): everything, full matrix, image :develop,
                                      badges; failed → issue "Nightly run of develop failed"

  contribution ── pull request to develop ──► CI: all jobs, pull request matrix ──► merge ──► develop ──push──► (as above)
```

**Why main and tags no longer run the tests.** Up to 0.46 a release ran the full CI seven times (feature pull request
to `develop`, push to `develop`, release pull request to `main`, push to `main`, tag, the pull request back to
`develop` and its push), each about 20 minutes. The merge commit on `main` contains exactly what its pull request
tested, so the push to `main` and the tag only publish: the Docker image, the container scan (it gives the number of the
security badge) and the badges. The coverage badge of `main` takes the coverage of the CI run of the pull request that
brought the commit. This holds only if every commit on `main` comes from a pull request whose CI passed – see
[Repository settings](#repository-settings) below.

**Which jobs skip.** The jobs of the quick run – code style and static analysis, tests, replay and the documentation check
– carry `if: github.event_name != 'push' || github.ref == 'refs/heads/develop'` (since the fast path together with
`needs.changes.outputs.docs_only != 'true'`): they run for pull requests, for every push to `develop`, nightly, weekly and
manually. The others – webhoster limits, installer, upgrade, Semgrep, OWASP ZAP, container and GUI tests – carry
`github.event_name != 'push'`: pull requests, nightly, weekly and manual runs. The Docker image and Trivy run for every
event except a push to `develop` unless only documentation changed; `npm audit` only nightly, weekly and manually.

**A branch without a pull request is not tested.** Open a pull request (a draft is enough) to get the CI. Pull requests
to other branches than `main` and `develop` get no CI.

**Cancelling.** A new commit on a pull request cancels the run of the commit before – only the newest commit counts.
The same holds for a push to `develop` and for the full runs of `develop` (nightly and manual; the badges and the image always
come from the newest commit). Runs of `main`, of a tag
and the weekly run are never cancelled: a second one waits until the first has finished.

**Packages.** `release.yml` builds the installable package only for tags (the release). Up to 0.46 every pushed branch
had its own `dev-<branch>` pre-release, until the test review of December 2026 `develop` the rolling development release
`dev-develop` (which the installer offered in *development mode*, `--branch=develop`); now `develop` goes to
[demo-dev](#demo-dev-the-newest-commit-of-develop) instead, and the set-up script shows its development mode only while
GitHub lists a development build. For a stable tag the step *Check the release tag* first
makes sure that the tagged commit is on `main` (so a pull request tested it), that `VERSION` is the version of the tag
and that `CHANGELOG.md` has its section; otherwise no package is built and neither the demos nor `develop` follow. The
Docker image of a feature branch
(`ghcr.io/kasmin-org/kasmin:<branch>`, `/` becomes `-`) comes from its pull request; pull requests from forks and from
Dependabot build the image without publishing it. A branch named like a tag of the images of `main`, `develop` and the
releases gets `branch-` in front (review after 0.65, since 0.65.1) – before, the pull request of a branch `latest` or `0.65.0`
overwrote that image with code no review had accepted (unsigned, so `cosign verify` refused it, but `docker pull` did not):

```text
branch                       image of its pull request
feature/0.66-package-14      :feature-0.66-package-14
latest, Main, develop        :branch-latest, :branch-Main, :branch-develop
0.65.0, 0.65, 1, 1.0.0-rc.1  :branch-0.65.0, :branch-0.65, :branch-1, :branch-1.0.0-rc.1
v1.2.0, sha-1c8bdb2          :branch-v1.2.0, :branch-sha-1c8bdb2
latest-fix, 1-fix            unchanged (no tag of a release image)
```

**`develop` after a release.** Until 1.0 `develop` carries the same `VERSION` as `main`. When *Release packages* has
built a stable tag, *Update develop after a release* fast-forwards `develop` to the tag if `develop` has no commits of
its own (a push with the `GITHUB_TOKEN`, which starts no other workflow – so neither a CI run nor demo-dev follows; the
next nightly run tests the commit). If `develop` has commits of its own, or the branch rules
refuse the push, it opens a pull request `main` → `develop` (or comments on the open one) for a maintainer. If
`develop` already contains the tag, nothing happens.

### The quick run of develop and the nightly run

Decided by the product owner in the test review (December 2026). Until 1.0 the maintainers commit directly to `develop` and
push after every package; the full run (about 15 minutes, 25 jobs) after every push mostly repeated what the next push tested
again, while the release pull request `develop` → `main` runs everything anyway. So:

| | push to `develop` (quick run) | nightly run of `develop` | pull request to `main` (release) |
| --- | --- | --- | --- |
| Documentation (Markdown lint, links, languages) | ✓ | ✓ | ✓ |
| Code style, static analysis, audit | ✓ | ✓ | ✓ |
| Tests | 1 job: PHP 8.5, MySQL 8.4, `DB_PREFIX=kasmin_` | 8.3–8.6 × MariaDB 11, MySQL 8.4 + PHP 8.3 with MariaDB 10.11 | 8.3, 8.5 × MariaDB 11, MySQL 8.4 |
| Replay of two camp years | ✓ | ✓ | ✓ |
| Webhoster limits, installer, upgrade, Semgrep, OWASP ZAP | – | ✓ | ✓ |
| Docker image, container, GUI tests, Trivy | – | ✓ (`:develop`, signed) | ✓ (`:<branch>`) |
| npm audit | – | ✓ | – |
| Badges of `develop` | – | ✓ | – |
| afterwards | demo-dev, when it passed | an issue when it failed | merge, tag |

**Why MySQL in the quick run.** MySQL is the slower and the stricter of the two databases (it builds the schema in 25–30
seconds, MariaDB in 6, and it differs from SQLite in the same ways as MariaDB: text without case, the order of JSON keys);
PHP 8.5 is the PHP of the Docker image; the prefix of the tables (96A) is tested in every quick run. The other combinations
follow the same night.

**How the nightly run starts.** A scheduled workflow always runs on the default branch (`main`). `nightly.yml` is scheduled
every night at 1:20 UTC (2:20 in Vienna in winter, 3:20 in summer) and starts `ci.yml` **on `develop`** as a manual run
(`gh workflow run ci.yml --ref develop -f nightly=true` – a `workflow_dispatch` is the one event the `GITHUB_TOKEN` may start
a workflow with). It does nothing when the newest commit of `develop` has passed a full run already (a nightly or a manual
one): a quiet night costs no runner. The input `nightly` makes two differences to a manual run: the oldest supported MariaDB
joins the matrix, and the job *Report a failed weekly or nightly run* opens the issue **Nightly run of develop failed** (or
comments on the open one) when a job failed – as the weekly run does with *Weekly check failed*. GitHub notifies whoever
watches the repository.

```text
  01:20 UTC  nightly.yml (on main) ── newest commit of develop passed a full run? ── yes ──► nothing
                                                                      │ no
                                                                      ▼
             ci.yml on develop, workflow_dispatch, nightly=true ──► everything ──► failed? ──► issue
```

**Until the next release.** `nightly.yml` takes effect once it is on `main`, i.e. with the release that brings it. Until
then a full run of `develop` is started by hand: *Actions* → *CI* → *Run workflow* → branch `develop`.

**The required checks of `main` stay complete.** The pull request to `main` runs exactly what it ran before, so all twelve
required checks of the rule set report there. A push to `develop` is no pull request: the rule set of `develop` does not ask
for checks on it.

### demo-dev: the newest commit of develop

`develop` is tried out on the instance **demo-dev** instead of a development release: when the CI of a push to `develop` in
this repository **passed**, *Deploy demo instances* (`deploy-demo.yml`) builds a package of that commit and uploads it there.
Its jobs:

1. **demo-dev set up?** (`dev-check`) – only for a `workflow_run` of *CI* with event `push` on `develop` from this
   repository and conclusion *success* (or a manual run with *target* `demo-dev`). Nothing more happens when the repository
   variable `DEMO_DEV_HOST` is missing (a notice says so) or when `develop` has moved on meanwhile (the CI of the newer commit
   deploys that one).
2. **Package of develop for demo-dev** (`dev-package`) – builds like the job *package* of `release.yml` (Composer without
   development packages, npm, assets, OpenAPI document), with the version `X.Y.Z+develop.<commit>` in `VERSION`, without an
   environment, a secret or write access. The package is an artifact of one day, never a release, and not signed.
3. **Deploy develop to demo-dev** (`dev-deploy`, environment `demo-dev`) – checks that every secret is there (a notice names
   the missing ones, nothing is uploaded), writes `.env`, uploads by FTPS as the fallback of the release demos (maintenance
   page first, program folders made equal to the package, `storage/` and `.env` kept), lets the instance set up its demo data
   when it is empty (`/system/hooks/demo`) and upgrade its database (`/system/hooks/upgrade`), and checks that the API document
   names the version of the commit, that the assets are there and that `/mcp` answers 401.

Like every `workflow_run` workflow it runs from the default branch (`main`): demo-dev follows `develop` once the release that
brings these jobs is on `main`. Until then a manual run on the branch `develop` (*Run workflow*, branch `develop`, *target*
`demo-dev`) deploys the newest commit of `develop`. The environment *demo-dev* must therefore allow deployments from `main`
and `develop` (*Deployment branches and tags*: no restriction, or these two).

What a maintainer sets up once (the hosting, the database and the DNS entry come first):

| Where | Name | Value |
| --- | --- | --- |
| repository variable (*Settings → Secrets and variables → Actions → Variables*) | `DEMO_DEV_HOST` | the host name, e.g. `demo-dev.kasmin.org` – without it nothing is deployed |
| repository variable (optional) | `DEMO_DEV_LOCALE` | `de` (default) or `en`: language of the instance and of its demo data |
| environment `demo-dev`, secrets | `APP_KEY` | `base64:…` (`php artisan key:generate --show`) |
| | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | the MySQL/MariaDB database of the instance (host `localhost`) |
| | `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD` | the mail account (SMTPS, port 465), as for demo-de and demo-en |
| | `HOOK_TOKEN` | a long random value (`openssl rand -hex 32`): the token of `/system/hooks/…` |
| | `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` | FTPS access to the folder of the instance (TLS required, certificate checked) |

The names are those of the environments `demo-de` and `demo-en`. HTTPS must work on the host (Let's Encrypt in the hosting
panel). The automatic update of demo-dev may stay on (the demo hook sets it to one day, as on every demo): the version
`X.Y.Z+develop.<commit>` counts as equal to the release `X.Y.Z`, so only a newer release replaces it – which is then the code
`develop` was fast-forwarded to, until the next push to `develop` brings demo-dev ahead again.

### Fast path: only documentation changed

A pull request that fixes a typo in the documentation does not need 15 minutes of tests. Since 0.47 the first job of
`ci.yml`, **Only documentation changed?** (`changes`), lists the changed files – for a pull request the difference
between its merge commit and the target branch (the first parent of the merge commit), for a push to `main` the
difference to the commit before the push – and sets `docs_only=true` when every file is documentation. Then:

- every job that tests or builds the code is **skipped** by its `if:`; a skipped job counts as passed for a required
  check;
- the job **Documentation (Markdown lint, links, languages)** checks the change (it runs in every run that verifies,
  also when code changed);
- the job `tests-docs-only` reports the four required test checks (below).

The run takes about **1–2 minutes** instead of 12–16.

```
  pull request, only docs ──► Only documentation changed? ── docs_only=true
                                   │
                                   ├──► Documentation (lint, links, languages)  ~1 min ──► Tests (PHP 8.3, mariadb:11) ✓
                                   │                                                 ──► Tests (PHP 8.3, mysql:8.4)  ✓
                                   │                                                 ──► Tests (PHP 8.5, mariadb:11) ✓
                                   │                                                 ──► Tests (PHP 8.5, mysql:8.4)  ✓
                                   └──► code style, replay, webhoster, installer, upgrade, Semgrep, ZAP, Docker image,
                                        container, GUI, Trivy: skipped
```

**Never the fast path:** pushes to `develop` (their quick run), tags (a release commit changes `VERSION` anyway), the
nightly, the weekly and a manual run – they always run what they run. When the job `changes` cannot decide (no merge commit, the commit before the
push cannot be fetched, a new branch, an empty change) or fails, the full run follows: the jobs carry `!cancelled()`, so
a missing answer means "test". Dependabot never changes documentation only.

**Why no `paths-ignore`.** A workflow that `paths-ignore` skips does not run at all, so its required checks are never
reported and the pull request waits for them for ever. A job that its `if:` skips is reported as *skipped*, which a rule
set accepts like *passed*.

#### What counts as documentation

`docs_only` is true only if **every** changed file matches one of these patterns (the `case` in the job `changes`):

| Pattern | Why it is documentation only |
| --- | --- |
| `docs/**/*.md` | The pages for administrators and developers. Kasmin reads none of them at runtime (the help links of the admin interface point to the website). Two tests of the suite read them – `DocsGermanTest` (same pages and sections in English and German) and `DocsTest` (every help page exists) – and the documentation check repeats both. |
| `docs/**/*.png`, `.jpg`, `.jpeg`, `.gif`, `.svg`, `.webp` | Images of the documentation; nothing else uses `docs/`. |
| `*.md` at the root (README, CHANGELOG, CONTRIBUTING, SECURITY, AGENTS, CLAUDE) | Text for people and AI assistants. No test reads them. The installation shows the section of its version from `CHANGELOG.md` on the update page; its form is checked by the Markdown lint, and *Release packages* checks the section of the version at the tag. |
| `.github/ISSUE_TEMPLATE/**`, `.github/pull_request_template.md`, `.github/CODEOWNERS` | Forms and templates for issues and pull requests, and who reviews: GitHub uses them, the code and its tests do not. |

**Not documentation**, even though some of it looks like text – a change here gets the full run:

| Path | Why |
| --- | --- |
| `docs/.htaccess` (anything in `docs/` that is not Markdown or an image) | Part of the package: it stops the web server from delivering `docs/` and is managed by Kasmin (`WebProtection`). |
| `LICENSE` | A test reads it (`ComposerMetadataTest`: the licence is AGPL); it ships in every package. |
| `VERSION` | Decides the version, the update checks and the tag; a release commit changes it, so the release pull request always gets the full run. |
| `.github/workflows/**`, `.github/dependabot.yml` | The CI itself and the updates of dependencies. |
| `.markdownlint-cli2.jsonc`, `tests/ci/check-docs.php` | The documentation check itself (and `tests/` in general). |
| `composer.*`, `package*.json`, `lang/`, `resources/`, `app/`, `config/`, `database/`, `routes/`, `tests/`, `public/`, `installer/`, `Dockerfile`, `docker/`, anything else | Code, translations, assets, configuration and the installer. |

A pull request that changes documentation and code gets the full run.

#### How the required checks report in the fast path

| Required check | Job | In the fast path |
| --- | --- | --- |
| Documentation (Markdown lint, links, languages) | `docs` | runs – passed or failed (since package 12c, 69A) |
| Code style, static analysis, audit | `quality` | skipped |
| Tests (PHP 8.3, mariadb:11) | `tests-docs-only` | passed if *Documentation* passed |
| Tests (PHP 8.3, mysql:8.4) | `tests-docs-only` | passed if *Documentation* passed |
| Tests (PHP 8.5, mariadb:11) | `tests-docs-only` | passed if *Documentation* passed |
| Tests (PHP 8.5, mysql:8.4) | `tests-docs-only` | passed if *Documentation* passed |
| Replay of two camp years | `replay` | skipped |
| Webhoster limits (128 MB, 30 s) | `webhoster` | skipped |
| Installer (bootstrap script + web installer) | `installer` | skipped (follows `quality`) |
| Security scan (Semgrep) | `semgrep` | skipped |
| Docker image | `docker` | skipped |
| Container (variables, TLS, Let's Encrypt) | `container` | skipped (follows `docker`) |
| GUI tests (phone and desktop) | `gui` | skipped (follows `docker`) |

**Why a second job for the tests.** A matrix job that its `if:` skips is not expanded: GitHub reports it once, under its
name with the matrix expressions left in (`Tests (PHP ${{ matrix.php }}, ${{ matrix.db }})`), not under the four names
the rule set requires – they would wait for ever. `tests-docs-only` has the same name and the same matrix as the pull
request matrix of `tests` and runs only in the fast path, so it reports exactly these four names; in a full run it is
the one that is skipped under the unexpanded name. It passes only if the documentation check passed – before package 12c
the only way a broken link blocked the merge; since then *Documentation* is a required check itself (below). **When the pull request matrix of `tests`
changes, the matrix of `tests-docs-only` and the required checks change with it.** The other matrix job, *Upgrade*, has
no stand-in: do not make its checks required.

**Why not from the job *Documentation* itself (checked in December 2026).** It would save the four short jobs, but GitHub offers
no way that works for every pull request:

- A required check is matched by the **name of a check run**, and every job – every entry of a matrix – reports exactly
  one check run under its one name. The job *Documentation* can therefore report its own name, never four.
- Making *Documentation* a matrix of four entries named `Tests (PHP …)` runs the Markdown lint and the link check four
  times, takes away the name *Documentation* and, in a full run, gives two check runs of the same name on one commit
  (the stand-in and the real test) – a rule set could then take the passed stand-in for the failed test. A matrix that
  exists only in the fast path is the job `tests-docs-only` again, only harder to read.
- The job could create the four check runs itself through the Checks API, but that needs the permission
  `checks: write`, which the token of a pull request **from a fork** never has: the checks of every contribution from a
  fork would wait for ever.

So `tests-docs-only` stays: four jobs of a few seconds that start after *Documentation* and report its result.

#### The documentation check

The job **Documentation (Markdown lint, links, languages)** works offline (no link to the internet is followed):

1. **Markdown lint** with [markdownlint-cli2](https://github.com/DavidAnson/markdownlint-cli2), configuration
   `.markdownlint-cli2.jsonc`: the files at the root, under `docs/` and under `.github/`. The rules that stay on catch
   what renders wrong – a German date after a list marker or at the start of a line (`1. 1. Juli`, which becomes a
   nested list), a placeholder in angle brackets that disappears as an HTML tag (`<event>`), missing blank lines around
   lists, headings and code blocks, inconsistent list numbers. Style-only rules are off (line length, code blocks
   without a language, table alignment, a second title, skipped heading levels, two blank lines, bare addresses), so
   the existing pages pass. The first run in 0.47 found 8 such places, which were corrected.
2. **Links and anchors** (`tests/ci/check-docs.php`): every relative link and image in these files – Markdown, reference
   definitions and HTML `src`/`href` – points to a file or folder of the repository, and a link to a heading
   (`hosting.md#the-cron-job-required`, `#…` in the same page) to a heading that exists there, by GitHub's rule for
   anchors (lower case, punctuation removed, spaces become hyphens, a repeated heading gets `-1`, `-2`, …). Links in code
   are ignored. In 0.47: 84 files, 811 relative links (about 480 with an anchor), no broken one.
3. **Languages:** every page of `docs/admin` has its German counterpart in `docs/de/admin` and the other way round, the
   German page starts with its title and has the same number of `## ` sections (the rule of `DocsGermanTest`). Other
   pages without a counterpart (`docs/development/ci.md`, `setup.md`, `versioning.md`) are only a **warning**: only the
   guidelines of the developer documentation exist in German.
4. **Help pages:** every page `app/Support/System/Docs.php` links to exists in both languages (the rule of `DocsTest`).

<a id="the-documentation-check-as-a-required-check"></a>
**The documentation check as a required check (package 12c, 69A).** Broken Markdown or a dead link blocks the merge of every pull
request – also one that changes code, where the stand-in `tests-docs-only` does not run. The rule sets of `main` and `develop`
list it under the exact name of its check run, **`Documentation (Markdown lint, links, languages)`** (a maintainer adds it in
*Settings → Rules*; a workflow cannot change a rule set). It works as a required check because the job is built so that it
reports in **every** pull request run:

| Condition | How the job `docs` meets it |
| --- | --- |
| one stable name | `name: Documentation (Markdown lint, links, languages)` – no matrix, no expression in the name. Renaming the job means changing both rule sets in the same pull request, otherwise every pull request waits for the old name |
| runs in every pull request | `if: github.event_name != 'push' \|\| github.ref == 'refs/heads/develop'` is true for every `pull_request` event; no `paths`/`paths-ignore` on the workflow, no `needs` – it does not wait for `changes`, so it runs in the fast path and in the full run, and even if `changes` fails |
| reports exactly once per commit | one job, one check run; a newer commit cancels the run of the one before (`concurrency`), and its own run reports again |
| not on a push to `main` or a tag | skipped there – which is fine: a rule set checks pull requests, and the commit on `main` is the one its pull request tested |

```text
pull request (code, docs or both) ──► job docs ──► check run "Documentation (Markdown lint, links, languages)"
                                                     passed → merge possible (with the other required checks)
                                                     failed → merge blocked: fix the Markdown or the link
```

Before a rule set requires it, check on a recent pull request that the check run appears under exactly this name
(*Checks* tab of the pull request).

Locally, from the root of the repository:

```sh
npx markdownlint-cli2@0.24.1
php tests/ci/check-docs.php      # or: docker compose -f compose.dev.yaml run --rm --no-deps app php tests/ci/check-docs.php
```

### Repository settings

The workflows can skip the tests of `main` and of tags only because the repository enforces the way through a pull
request. A maintainer sets once (*Settings* → *Rules* and *Settings* → *Actions* → *General*):

- **Rule set of `main`:** pull request required, and **required status checks**: the jobs that verify, by the names a
  pull request shows – *Code style, static analysis, audit*, `Tests (PHP 8.3, mariadb:11)`, `Tests (PHP 8.3, mysql:8.4)`,
  `Tests (PHP 8.5, mariadb:11)`, `Tests (PHP 8.5, mysql:8.4)`, *Replay of two camp years*, *Webhoster limits (128 MB,
  30 s)*, *Installer (bootstrap script + web installer)*, *Security scan (Semgrep)*, *Docker image*, *Container
  (variables, TLS, Let's Encrypt)*, *GUI tests (phone and desktop)*; never PHP 8.6, which pull requests do not run, and
  never the matrix of *Upgrade*, which the [fast path](#fast-path-only-documentation-changed) cannot report. A check
  that is not in a pull request run waits for ever (e.g. `npm audit`, weekly only). Since package 12c (decision 69A of
  the product owner) also **Documentation (Markdown lint, links, languages)** – see
  [The documentation check as a required check](#the-documentation-check-as-a-required-check). With *Require
  branches to be up to date before merging*, so that the pull request tested the merge result. Whoever may bypass the
  rule set can push to `main` directly – such a commit is not tested before its tag, so a bypass is for emergencies only.
- **Tags `v*`:** a tag rule set that lets only maintainers create, move or delete release tags.
- **Rule set of `develop`:** the same required checks for pull requests. A repository rule set does not accept the
  GitHub Actions app as a bypass actor (only actors of the repository or its organisation), so the `GITHUB_TOKEN` of
  *Update develop after a release* cannot push to `develop`: the maintainers' release step fast-forwards `develop` right
  after the tag (an organisation admin may bypass this rule set), and the workflow then finds nothing to do. Without that
  step, every release ends in a pull request `main` → `develop`.
- **Actions:** *Allow GitHub Actions to create and approve pull requests* on, so that *Update develop after a release*
  can open that pull request. A pull request opened with the `GITHUB_TOKEN` starts no CI run; close and reopen it to get
  one.

## Code style, static analysis and accessibility

The job **Code style, static analysis, audit** (`quality`) runs, in this order: `composer validate --strict`, Pint
(`vendor/bin/pint --test`), PHPStan (`vendor/bin/phpstan analyse --memory-limit=1G`: level 10 with Larastan, the strict
rules and the disallowed calls; the errors of the older code in `phpstan-baseline.neon`, which only shrinks), Rector as
a dry run (`vendor/bin/rector --dry-run`: fails when `rector.php` would still rewrite code) and `composer audit`. The
rules, the baseline and how it is reduced: [guidelines, section 3](guidelines.md#3-foundations-and-standards).
PHPStan needs about a minute and stays within 1 GB per process; Rector about two minutes (its cache lives in
`/tmp/rector` and is not kept between runs).

The job **GUI tests (phone and desktop)** (`gui`) runs `tests/e2e` with Playwright against the Docker image.
`accessibility.spec.ts` checks the pages with axe-core for WCAG 2.2 AA (tags `wcag2a`, `wcag2aa`, `wcag21a`,
`wcag21aa`, `wcag22aa`): the start page, login and code page, the sign-up, a public form (also with its error messages)
and the calendar; the portal of a demo legal guardian (overview, a child, profile, emergency contacts); and pages of
the admin interface (dashboard, people, new person, events, invoices, organisation settings). The job creates the login
links (`KASMIN_A11Y_PORTAL_*`, `KASMIN_A11Y_ADMIN_*`); without them the portal and admin parts are skipped. Every
violation is listed with its rule, element and HTML; known exceptions go into `EXCEPTIONS` in the spec, with a reason.

Locally, against a running instance (e.g. `php artisan serve` with demo data):

```sh
npm ci && npx playwright install chromium
KASMIN_URL=http://127.0.0.1:8000 npx playwright test tests/e2e/accessibility.spec.ts
```

## Test matrix

The unit and feature tests run against MariaDB and MySQL, because they compare text and JSON differently from SQLite
(lower and upper case, order of JSON keys). Pull requests get the oldest supported PHP version and the PHP version of
the Docker image (8.5); a push to `develop` one job; the nightly, the weekly and the manual run get every version,
including the experimental one:

```
                      MariaDB 11     MySQL 8.4
  push    PHP 8.5                    ✓ prefix       1 job: a push to develop (the quick run)

  pull    PHP 8.3     ✓ coverage     ✓              4 jobs: pull requests (to main and to develop)
  request PHP 8.5     ✓ prefix       ✓ prefix

  full    PHP 8.3     ✓ coverage     ✓              8 jobs: nightly, weekly and manual runs
          PHP 8.4     ✓              ✓
          PHP 8.5     ✓ prefix       ✓ prefix
          PHP 8.6     ✓              ✓

  nightly PHP 8.3     MariaDB 10.11                 1 more job: the oldest supported database (0.46.2)
  weekly
```

**With a prefix of the tables (0.66, 96A).** The jobs with PHP 8.5 – MariaDB and MySQL, and so the one test job of a push to
`develop` – run the whole suite with `DB_PREFIX=kasmin_` (up to the test review only *PHP 8.5, MariaDB 11*), the other jobs
without a prefix: every table name, raw SQL, index name, backup and restore is tested both ways on both databases without a
job of its own. The job *Installer* installs with the prefix the set-up script proposes
(`kasmin_`) and checks that the tables carry it. Locally: add `-e DB_PREFIX=kasmin_` to a MariaDB run (a database of its own
for it, e.g. `-e DB_DATABASE=kasmin_prefix` – `migrate:fresh` only empties a database whose table of the migrations it
sees). SQLite ignores the prefix ([Database](../admin/database.md)).

**Why PHP 8.5 and not 8.6 in a pull request (0.47).** Until 1.0 the pull request to `main` is the test of a release,
and the Docker image runs PHP 8.5: the release must pass the suite on the PHP it ships with, and on the oldest PHP a
web hoster may still run. PHP 8.6 is not yet supported by Kasmin (experimental); it runs in the full matrix only, so
that a problem shows up early without blocking a pull request. PHP 8.4 lies between two tested versions and runs in the
full matrix as well.

PHP 8.6 is *experimental*: a failure there is shown in the run but does not make it fail. The coverage (and the
coverage badge) comes from PHP 8.3 with MariaDB 11 (up to 0.46: PHP 8.5, only in full runs), so every pull request has
it; a push to `develop` measures none (its badge comes from the nightly run). The badges are written for `develop` and `main`
only. The other jobs – code style and static analysis, the replay
of two camp years, installer, upgrade, Semgrep, OWASP ZAP, Docker image, container, GUI tests (phone and desktop) and
Trivy – are the same for every event that verifies, except that a push to `develop` runs only the replay and code style and
static analysis of them ([quick run](#the-quick-run-of-develop-and-the-nightly-run)).

The Docker image no longer waits for the tests (0.47): it starts at once, and the GUI tests, the container test and
Trivy, which need the image, run while the tests are still running. A failing test still fails the run.

**The database of the other jobs.** Where a job runs a whole installation, it uses the database type of a real one:
*Webhoster limits* and *GUI tests* MariaDB 11 with the prefix `kasmin_`, *Installer* MariaDB 11 with the prefix the set-up
script proposes, *Dynamic security scan (OWASP ZAP)* MariaDB 11 (since 138B, December 2026; before a SQLite file), *Upgrade*
MariaDB 11 (the upgrade from the latest release also on SQLite). SQLite stays where it is the point or the speed counts: the job *Container*
(the default of the Docker image), one upgrade run, and the replay of two camp years (SQLite in memory, part of every quick
run of `develop`).

## Parallel tests

`php artisan test --parallel` runs the tests with [ParaTest](https://github.com/paratestphp/paratest) in several
processes at once, by default one per processor core (`--processes=<n>` sets the number). Each process takes whole
test classes; the result is the same as `php artisan test`: the same tests, the same number, the same list of
failures.

```
  php artisan test --parallel --processes=4
          │
          ├── process 1: AccountsTest, …   database kasmin_test_1   storage/framework/testing/parallel/1
          ├── process 2: InvoicesTest, …   database kasmin_test_2   storage/framework/testing/parallel/2
          ├── process 3: PortalTest, …     database kasmin_test_3   storage/framework/testing/parallel/3
          └── process 4: …                 database kasmin_test_4   storage/framework/testing/parallel/4
```

What keeps the processes apart:

- **Database.** On MariaDB/MySQL Laravel gives every process its own database: `<DB_DATABASE>_test_<n>`, with
  `DB_DATABASE=kasmin` that is `kasmin_test_1`, `kasmin_test_2`, … It creates them when they are missing and migrates
  them at the first test of the process. The database user therefore needs the right to create these databases (see
  below). With SQLite in memory (`DB_DATABASE=:memory:`) every process has its own database anyway.
- **Files.** `tests/TestCase.php` gives every process its own storage folder `storage/framework/testing/parallel/<n>`
  (emptied when the process starts): the lock of `kasmin:upgrade`, the files of an update, backups, files on the local
  disk, logs, sessions and compiled views of one process never meet those of another. `Storage::fake()` adds the process
  number anyway. Temporary files of the tests have random names (`tempnam`).
- **Cache.** The tests use the array cache (in memory of the process); Laravel also adds the process number to the
  cache prefix.
- **Time and random data** belong to the process (`travelTo`, `fake()->seed(...)` per test).

Laravel switches to the database of the process only for test classes with a database trait (`RefreshDatabase`,
`DatabaseMigrations`, …). The classes without one build or empty the database themselves – the installer tests
(`Schema::dropAllTables()`), `DatabaseRestoreTest` (`migrate:fresh`), `HookTest` – and would otherwise do it on the
shared database `kasmin` while other processes do the same. `tests/TestCase.php` gives them the database of their
process as well (and creates it when it is missing), so a process shares one database between its classes exactly as a
serial run does, and never with another process.

The replay of two camp years (group `replay`) is excluded in `phpunit.xml` and runs in its own CI job with
`vendor/bin/phpunit --group replay`, not in parallel.

## Webhoster limits (since 0.45)

Most installations run at a shared web hoster: `memory_limit` 128 MB and `max_execution_time` 30 s per request in the
smallest packages, cron jobs that call a web address. The job **Webhoster limits** proves that every heavy operation fits
into these limits. Its suite `tests/Webhoster` has its own configuration `phpunit.webhoster.xml`:

- `memory_limit` **128M** and `max_execution_time` **30**: `phpunit.xml` sets 2 GB for the other tests, and the workers
  of ParaTest do not see `php -d` – so this suite runs without `--parallel`, **each test in a process of its own**
  (`processIsolation`): a process that runs one heavy test after the other fragments its memory, and PHP counts the
  reserved blocks of 2 MB against the limit, not only the bytes in use – the fifth test failed at 128 MB with 55 MB in use.
  A request at the hoster starts fresh as well. The measurements go to a file, not to STDERR (which PHPUnit takes as an
  error of an isolated test).
- **OPcache** (`php -d opcache.enable_cli=1`): at every hoster the compiled code lies in the shared memory of OPcache and
  does not count towards `memory_limit`; without it, the code of Laravel and Filament alone takes about 70 MB of the 128
  in the test process. The tests refuse to run without it.
- **MariaDB 11 with the prefix `kasmin_`**, as at a web hoster and in a new installation (since the test review of December
  2026; up to then one SQLite file): its data on the disk of the runner with the usual durability, so the times include the
  commits; `DatabaseTruncation`, so that every block of a long task really commits as on the server. Every test builds the
  schema with the real migrations first (a process of its own has no snapshot), about 6 seconds each. Locally the
  configuration still defaults to a SQLite file (below).
- `KASMIN_MEMORY_RAISE=false`: Kasmin's own request for 256 MB for large PDFs (`Requirements::moreMemory()`) is refused,
  as at a hoster that fixes the limit of the package (IONOS, for example).

`WebhosterTestCase::measure()` runs one operation as one request (or one run of the cron job): `set_time_limit(30)` from
there, `memory_get_peak_usage()` from there, and asserts the peak memory of the whole process (framework and test data
included: stricter than a request) and the time. The data are made by factories before (time and memory of making them do
not count). Every measurement is written to `storage/logs/webhoster-limits.md` and shown in the summary of the job.

**A crash of PHP is retried once (N7).** A test process that ends without a result because PHP itself crashed – a
*segmentation fault* of `php` in the kernel log (`dmesg`), seen a few times on the runners and not caused by Kasmin – fails the
step only when it happens again: the step counts these lines of the kernel log before the suite, and if the suite fails
with more of them afterwards, it prints them as a warning and runs the whole suite once more. Any other failure (a test
above the limits, an error) fails at once; the step *Crashed processes* still shows the kernel log of a failed job.

| Test | Operations |
|---|---|
| `LettersAndLabelsTest` | letters PDF of 40 letters with their invoices (the synchronous maximum), 200 labels, labels of the letters; 120 letters in the background (0.46): every block of 40 in a request of its own, then with the time budget of a request, the download and the labels |
| `CampOf400PeopleTest` (up to the test review `CampOf400ChildrenTest`) | 400 participants (children of 250 families): attendance list and participant list as PDF, invoice run (250 drafts), *Issue and send* of all drafts, one run of the mail queue with the invoice PDFs; `WEBHOSTER_CAMP_SIZE=<n>` takes another number of participants – how many fit into 128 MB: [Hosting](../operations/hosting.md#how-many-participants-fit-into-128-mb) |
| `AccountingReportsTest` | 10,000 bookings: income and expenditure account, journal as JSON, XLSX and PDF (in parts), report pack, the reports page, the daily backup |
| `ImportOfTwoThousandPeopleTest` | dry run of 2,000 rows, the import in blocks over several requests (REST) with three groups with rules recalculated at the end of every request (0.50), the cron run after it |
| `FourThousandPeopleTest` | groups with rules (first run and hourly run; 200 and 4,000 changed people at the end of one request, with the hand-over to the cron job, 0.50), numbers for 4,000 people, backup |

Locally (about 8 minutes):

```sh
touch database/webhoster.sqlite
DB_DATABASE=$PWD/database/webhoster.sqlite php -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.webhoster.xml
```

As in the CI, with MariaDB (a database of its own; the variables from outside win over `phpunit.webhoster.xml`):

```sh
DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_DATABASE=kasmin_webhoster DB_USERNAME=kasmin DB_PASSWORD=kasmin DB_PREFIX=kasmin_ \
  php -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.webhoster.xml
```

`WEBHOSTER_MEMORY_MB=1024` lifts the limit of the process to see how much a failing operation needs (the assertions stay).

**A test that "ended unexpectedly".** PHPUnit reports *Test was run in child process and ended unexpectedly* when the process
of a test left neither a result nor an error message. A PHP error – also *Allowed memory size … exhausted* and *Maximum
execution time … exceeded* – is always shown with its message; without one, the process was killed by a signal (a crash of
PHP, the kernel). Up to December 2026 `CampOf400ChildrenTest` ended so twice in about 100 runs (PHP 8.3, SQLite file), each time
passing when run again. It is no memory or time problem: it needs at most 82 MB of the 128 and 10 of the 30 seconds in the CI,
and 11 runs in a row with exactly these limits passed locally. Since the test review the job runs on MariaDB and, when it
fails, shows the crashes the kernel logged (step *Crashed processes*, `dmesg`): a next case names the signal.

### Rights of the database user

The CI gives the user `kasmin` the right to create and use the databases of the processes before the tests:

```sql
GRANT ALL PRIVILEGES ON `kasmin\_test\_%`.* TO 'kasmin'@'%';
```

(`\_` is a real underscore; `%` stands for the process number.) On MySQL 8.4 this wildcard in a database name is
deprecated but works; it only concerns the test server of the CI.

### Measured

The whole suite on SQLite in memory, in the development container on a computer with 6 cores (other work running at
the same time, so the numbers are a guide):

| Call | Duration | Tests |
| --- | --- | --- |
| `php artisan test` | 17 min 19 s | 1010 |
| `php artisan test --parallel` (6 processes) | 6 min 17 s | 1010 |
| `php artisan test --parallel --processes=4` | 6 min 41 s | 1010 |

The gain is smaller than the number of processes because the computer was busy with other work at the same time (load
about 8 on 6 cores), every process migrates its own database first and a test class always stays in one process (the
slowest one, `PermissionsTest`, takes about 40 seconds). On an idle computer and on a runner of the CI (4 cores, one
job at a time) the gain is closer to the number of processes.

## Speed of the CI (0.47)

### The run of a pull request

Measured on GitHub before 0.47 (pull request to `develop`, small matrix, run of 2 December 2026):

```
  minute            0         5         10        15        20
                    ├─────────┼─────────┼─────────┼─────────┼──
  MySQL, PHP 8.6      ████████████████████████████████████        17.9 min (the suite alone 16.8)
  MySQL, PHP 8.3      ███████████████████████                     11.4 min
  MariaDB 11          ███████████████████                         7.9–8.9 min
  other jobs        █████████████████████████                     each under 5 min
  Docker image                                            ██      waited for the tests
  GUI, container,                                           ███   done at minute 21.7
  Trivy
```

**Before: 21.7 minutes** (the full matrix of a release pull request: 23.6 minutes). A release took seven such runs.

Since 0.47:

- The **Docker image** starts at once and needs about 1.5 minutes; GUI tests, container test and Trivy follow it and are
  done after about 4 minutes, while the tests still run. The run takes as long as its slowest test job (before: that job
  plus 3.8 minutes).
- The **test databases** run in memory and without durability (below), and three of the slowest tests do less work
  (below).
- **After** – measured on GitHub with the pull request of 0.47 (#175, 2 December 2026): **12.5 minutes** instead of 21.7.

```
  minute            0         5         10        15
                    ├─────────┼─────────┼─────────┼──
  MariaDB, PHP 8.3    █████████████████████████         12.4 min (with coverage)
  MySQL, PHP 8.5      ███████████████████               9.7 min
  MySQL, PHP 8.3      ███████████████████               9.4 min (before: 11.4)
  MariaDB, PHP 8.5    ████████████████                  8.0 min
  other jobs          █████████                         each under 5 min
  Docker image        ███                               1.6 min, from the start
  GUI tests             ███                             done at minute 3.4
```

  MySQL gained most from the database in memory (9.4–9.7 instead of 11.4–17.9 minutes); the slowest job is now the one
  that measures the coverage.

A release now needs one full run (its pull request); the push to `main` (image, Trivy, badges) and the tag (image) take a
few minutes each.

### Test databases in memory, without durability

A test database lives as long as its job, so it needs speed, not safety. Every MariaDB and MySQL service of the CI (job
*Tests*, installer, upgrade) has its data directory in memory, and `tests/ci/fast-database.php` switches off what makes
a server durable at every commit – GitHub service containers cannot get server options on their command line, so this
happens at runtime with `SET GLOBAL`:

| Setting | MariaDB 11 | MySQL 8.4 | MariaDB 10.11 (weekly) |
| --- | --- | --- | --- |
| data directory | `--tmpfs /var/lib/mysql` | same | same |
| `innodb_flush_log_at_trx_commit` | 0 | 0 | 0 |
| `sync_binlog` | 0 (no binary log anyway) | 0 (binary log on; off needs a restart) | 0 |
| `innodb_doublewrite` | `OFF` | `DETECT_ONLY` (`OFF` needs a restart) | stays on (read-only) |

Measured locally with the same settings (4 cores for PHP and the database together, like a runner; PHP 8.5; whole
suite with 4 processes):

| Database | data on disk, defaults | in memory, without durability |
| --- | --- | --- |
| MariaDB 11 | 13 min 45 s | 11 min 31 s (−16 %) |
| MySQL 8.4 | 28 min 43 s | 19 min 26 s (−32 %) |

On MySQL the database is not the only cost: MySQL needs **25–30 seconds** to build the schema of Kasmin (`migrate:fresh`),
in memory or on disk, with or without the settings above and even with the binary log and the doublewrite buffer switched
off at start – MariaDB needs 6. The suite builds the schema about 60 times (the first test of every process, every
installer, restore, upgrade and hook test, and the test after one of these), which is about half of the time of the
MySQL jobs.

### A snapshot of the schema per test process (0.51)

Since 0.51 a test process builds the schema with the real migrations only **once**. `tests/TestCase.php` replaces Laravel's
`migrate:fresh` in the tests with `tests/Support/SnapshotFreshCommand.php`: the first `migrate:fresh` of a process runs every
migration and then reads back what they built (`tests/Support/SchemaSnapshot.php`) – the statement of every table as the
database writes it (`SHOW CREATE TABLE` on MariaDB/MySQL with foreign keys, checks and the next `AUTO_INCREMENT`; the entries of
`sqlite_master` on SQLite) and every row (settings, roles, templates, the table `migrations`, `sqlite_sequence`). Every later
`migrate:fresh` of the same process with the same options drops all tables and replays the statements and rows, with the
checks of foreign keys switched off.

```
  process 1   first test with RefreshDatabase ── migrate:fresh ── real migrations (MySQL ~26 s) ── snapshot kept in memory
              InstallerTest ── installFromSchemaSnapshot() false ── installs with the real migrations ── drops all tables
              InstallMailTest ── installs: `migrate` on an empty database ── snapshot replayed (since 136A)
              next class with RefreshDatabase ── migrate:fresh ── snapshot replayed (MySQL ~2.6 s)
              DatabaseRestoreTest ── migrate:fresh before/after ── snapshot replayed
              WebUpgradeTest ── `migrate` on Kasmin's tables (an upgrade) ── real migrations
              MergeLoginsUpgradeTest ── useSchemaSnapshot() false ── real migrations
```

What keeps it exact:

- The **key** of a snapshot is the connection, the database, the prefix of the tables, the language of the application, the
  options of `migrate:fresh` and the name, size and time of every migration file: other options or other migrations build
  anew. The prefix is part of every statement of the snapshot; a few migrations write texts of an empty installation in the
  language of the application (since 136A). With `--seed`/`--seeder` the command works as before.
- **Real migrations stay where they are tested:** the upgrade tests run `migrate` on Kasmin's tables, which never uses the
  snapshot; `InstallerTest` (web and command line) installs with the real migrations in every test job; a class can switch
  the snapshot off (`useSchemaSnapshot()` returns false – the upgrade test of the merged logins does, it starts from the real
  build – which switches off the one of the installations as well).
- **Views, triggers and generated columns** are not copied: should a migration ever create one, no snapshot is taken and
  every build runs the migrations (slower, never wrong).
- `SchemaSnapshotTest` builds the schema for real, changes it, replays it and compares everything – the statement of every
  table and index and every row – on SQLite, MariaDB and MySQL. MySQL writes `COLLATE x` for a column created without a
  character set and `CHARACTER SET utf8mb4 COLLATE x` when its own statement is run again; the test treats both as equal (it
  is the same column).

Measured with the throwaway containers of the CI settings (data in a tmpfs, `fast-database.php`, PHP 8.5, 4 processes, PHP and
the database together on 4 cores of the same computer, other work running alongside, about ±5 %):

| Database | before (0.50) | with the snapshot | one build: migrations / replay |
| --- | ---: | ---: | ---: |
| MySQL 8.4 | 25 min 42 s | 23 min 1 s (−10 %) | ~26 s / ~2.6 s |
| MariaDB 11 | 11 min 33 s | 10 min 47 s (−7 %) | ~6 s / under 1 s |

The gain was smaller than the 60 builds above suggest: most of them were installations, which ran the real migrations until
136A (below), and every process still builds once. The snapshot replaced the builds of the classes after them (about 7 per
process) and of the restore tests.

### The installations replay the snapshot too (136A, December 2026)

The test review of December 2026 found that 56 tests building the schema for real took 42 % of the time of the MySQL job –
mostly the tests of the installers (mail server, choice of the accounting, templates, token, disclaimer, public address,
prefix, demo hook), each of which installs once or several times and so runs every migration (about 24 s on MySQL, 5 s on
MariaDB). They test what the installer does around the migrations, not the migrations. Decided by the product owner: they use
the snapshot as well, without losing what the suite proves.

`tests/TestCase.php` also replaces Laravel's `migrate` with `tests/Support/SnapshotMigrateCommand.php`. It replays the
snapshot only in exactly the situation of an installation:

- `migrate --force` on the default connection, without any other option (`--path`, `--step`, `--pretend`, `--seed`,
  `--schema-path`, `--database` … run the real migrations);
- the database answers and holds **none of Kasmin's tables** (with the prefix in use; tables of other applications may be
  there) – a `migrate` on Kasmin's tables is an upgrade and always runs the migrations;
- not within `migrate:fresh` (that command keeps the snapshot itself), and the test class does not switch it off.

A `migrate` on an empty database builds exactly what `migrate:fresh` builds, so both share one snapshot per process: whichever
comes first runs the real migrations and keeps it. The replay **drops nothing** (unlike `migrate:fresh`): tables of other
applications in the same database stay with their rows, which the prefix tests rely on.

```text
  installer test   ─► migrate --force ─► only --force? ─ no ─────────────────────────────► real migrations
                                              │ yes
                                              ▼
                               Kasmin's tables in the database? ─ yes (an upgrade) ───► real migrations
                                              │ no
                                              ▼
                               snapshot of this key in the process? ─ no ─► real migrations, snapshot kept
                                              │ yes
                                              ▼
                               create the tables, insert the rows (nothing dropped) ─► done
```

**What still proves the migrations:**

- `InstallerTest` (web installer and `kasmin:install`) returns false from `installFromSchemaSnapshot()`: every test job of
  every database installs with the real migrations at least twice, with and without the prefix.
- The first build of every test process is real, and so is the first one per prefix and language (the German installations
  of a process build once more).
- `SchemaSnapshotTest` compares a replayed installation with the real one (every table, index and row) and checks that the
  table of another application stays, on SQLite, MariaDB and MySQL.
- The upgrade tests, the migration tests (`--path`, older schemas) and the CI jobs *Installer* and *Upgrade* (real
  packages, a real database) never use it.

**What a replay does not repeat:** the side effects of running the migrations within the same PHP process – events, and
values a migration read into a static cache. One of them was found this way: the standard content took the language of the
installation only because the migrations had read the still empty setting `default_locale` into the cache of `Settings`;
`Defaults::install()` no longer relies on it. A test that needs such an effect switches the replay off with
`installFromSchemaSnapshot()`.

Measured in the CI, quick run of a push to `develop` (PHP 8.5, MySQL 8.4, `DB_PREFIX=kasmin_`, 4 processes):

| | before (run 47782695474) | with 136A (run 47791859551) |
| --- | ---: | ---: |
| Whole run | 12.3 min | **10.4 min** |
| Test job / step *Run tests* | 11.8 / 11.0 min | 10.2 / 9.3 min |
| Sum of the test times | 43.5 min | 36.8 min |
| of it: classes that install, migrate or restore | 16.9 min | 7.2 min |
| Tests of 15 s or more | 49 (16.9 min) | 16 (6.0 min) |

The sum of the test times shrinks by a sixth, the wall time less: four processes share the work, and the slowest one decides
(the first test of every process still builds for real). A typical installer test took 23–25 s and now takes 2–7 s (the
command line installer with three installations: 56 s → 9 s); the slowest tests left are the real builds above, the demo hook
(the German demo builds once more) and `RestMcpParityTest` (CPU). The test of the snapshot itself afterwards forgot only its
own snapshot instead of all, which saves two more builds per run. Runs on the same processor differ by about ±10 %.

### Parallel processes

`php artisan test --parallel --processes=N` with the test databases in memory, same computer and settings:

| Processes | MySQL 8.4 | MariaDB 11 |
| --- | --- | --- |
| **4** (one per core) | **19 min 26 s** | **11 min 31 s** |
| 6 | 23 min 9 s | 11 min 30 s |
| 8 | 22 min 21 s | 11 min 39 s |

More processes than cores do not help: PHP and the database share the four cores, and with more processes every test
waits longer for one of them (the sum of the times of all tests grows from 70 to 120 minutes on MySQL with 6 processes).
The CI therefore keeps **4 processes** (`TEST_PROCESSES` in `ci.yml`).

### The slowest tests

The 20 slowest tests of the suite on MySQL 8.4 (times of single tests in a run with 4 processes, before and after the
changes of 0.47; runs on the same computer differ by about ±10 %; SQLite: 2 processes; "–": only for MariaDB/MySQL):

| Test | MySQL before | MySQL after | SQLite | why it is slow |
| --- | ---: | ---: | ---: | --- |
| `HookTest` demo hook installs demo data once and only in demo enviro… | 100 s | 85 s | 26 s | two installations and two demos – **smaller demo** |
| `DatabaseRestoreTest` statements with line breaks quotes and semicolons are spl… | 70 s | 68 s | – | builds the schema three times (before, restore, after) |
| `DatabaseRestoreTest` files that are no complete backup change nothing | 63 s | 64 s | – | builds the schema three times (before, restore, after) |
| `DatabaseRestoreTest` a backup with a statement kasmin does not write changes n… | 54 s | 59 s | – | builds the schema three times (before, restore, after) |
| `DatabaseRestoreTest` an encrypted upload is restored and other roles are refused | 52 s | 54 s | – | builds the schema three times (before, restore, after) |
| `DatabaseRestoreTest` an administrator restores in the browser and has to log i… | 47 s | 52 s | – | builds the schema three times (before, restore, after) |
| `MergeLoginsUpgradeTest` an address that is already the confirmed login needs no c… | 42 s | 40 s | 5.6 s | migrates to an old version, then upgrades |
| `AccountingAdminTest` every page opens | 42 s | 41 s | 10 s | first test of its class after a schema rebuild; opens every page of the accounting |
| `MergeLoginsUpgradeTest` every reference moves to the person of the login | 41 s | 42 s | 5.5 s | migrates to an old version, then upgrades |
| `RestMcpParityTest` every tool decides alike via rest and mcp | 40 s | 47 s | 32 s | every MCP tool twice, via REST and MCP |
| `InstallTokenTest` without the token nothing is installed | 37 s | 42 s | 3.1 s | installs (schema) |
| `AdvanceCorrectionsTest` a return recorded by mistake is cancelled and the advance… | 37 s | 36 s | 0.8 s | first test of its class after a schema rebuild (otherwise about 1–2 s) |
| `InstallationTemplatesTest` the camp is what kasmin installed before | 37 s | 37 s | 3.7 s | installs (schema) |
| `AdvancesTest` the rest comes back in parts and the last part settles | 36 s | 35 s | 0.9 s | first test of its class after a schema rebuild (otherwise about 1–2 s) |
| `MergeLoginsUpgradeTest` an administrator logs in with the old tables upgrades and… | 36 s | 37 s | 5.1 s | migrates to an old version, then upgrades |
| `AccountBudgetsTest` the planned result is the sum of the account budgets and … | 36 s | 35 s | 5.6 s | first test of its class after a schema rebuild (otherwise about 1–2 s) |
| `DisclaimerAndInnoDbTest` the cli installer asks for the disclaimer | 36 s | 37 s | 3.1 s | installs (schema) |
| `DisclaimerAndInnoDbTest` the web installer shows the disclaimer and needs the conf… | 36 s | 42 s | 3.0 s | installs (schema) |
| `InstallerTest` cli installer installs kasmin | 36 s | 35 s | 3.3 s | installs (schema) |
| `InstallerTest` web installer installs kasmin | 36 s | 36 s | 3.6 s | installs (schema) |

The tests changed in 0.47 (the first test of a class still generates the OpenAPI document; the five tests ran in three
processes):

| Test | MySQL before | MySQL after | SQLite before |
| --- | ---: | ---: | ---: |
| `OpenApiAccountingTest` the new bodies and the 409 of the accounting are documented | 15 s | 18 s | 16 s |
| `OpenApiAccountingTest` the arguments of series deletion switching on and cancell… | 17 s | 0.1 s | 16 s |
| `OpenApiPeopleTest` the bodies of 0 34 are documented | 15 s | 17 s | 17 s |
| `OpenApiPeopleTest` the choices of the attendance list are documented | 16 s | 0.1 s | 16 s |
| `OpenApiTest` openapi document lists every api route with bearer security | 15 s | 17 s | 18 s |
| `HookTest` demo hook installs demo data once and only in demo enviro… | 100 s | 85 s | 26 s |
| `WebhosterLimitsTest` groups with rules are worked out in blocks of people | 15 s | 5.1 s | 8.5 s |

Most of them are slow because they build the whole schema (installer, restore, upgrade tests, and the first test of a
class after one of them) – see above; their data cannot be smaller. Three did more work than what they prove needs:

- `HookTest` (*demo hook*): the hook made the demo of the real instances twice, 30 families and 15 staff each. The test
  now checks that the hook asks for 30 and 15 and lets the demo make 3 families and 2 staff.
- The five tests of the OpenAPI document (`OpenApiTest`, `OpenApiPeopleTest`, `OpenApiAccountingTest`) each generated the
  document (about 15 seconds). It depends only on the code and the table structure, so it is generated once per process
  (`tests/Feature/Api/OpenApiDocument.php`).
- `WebhosterLimitsTest` (*groups in blocks*): its 1,203 people are inserted at once instead of one by one through the
  model (with an entry in the audit log each); the rule only reads the table `people`, the blocks are the same.

The suite of the webhoster limits (`tests/Webhoster`) stays as it is: its data make the limits real.

### Test review (December 2026): where the time of a test job goes

Measured with the JUnit files of the push run of 7 December 2026 (full matrix, run 47731427265): the time of every test,
summed per job (4 processes run at once, so the wall time of the step is about a quarter of the sum plus the tail of the
slowest process), and the processor of the runner the job got.

| Job | Runner | Step *Run tests* | Sum of the test times |
| --- | --- | ---: | ---: |
| PHP 8.4, MariaDB 11 | AMD EPYC 9V74 | 7.5 min | 29.6 min |
| PHP 8.5, MariaDB 11 | Intel Xeon Platinum 8573C | 8.3 min | 32.7 min |
| PHP 8.6, MariaDB 11 | AMD EPYC 7763 | 10.1 min | 39.8 min |
| PHP 8.3, MariaDB 11 (coverage) | AMD EPYC 7763 | 15.1 min | 58.8 min |
| PHP 8.6, MySQL 8.4 | AMD EPYC 9V74 | 11.5 min | 45.5 min |
| PHP 8.3, MySQL 8.4 | AMD EPYC 9V74 | 12.1 min | 47.6 min |
| PHP 8.4, MySQL 8.4 | Intel Xeon Platinum 8370C | 13.7 min | 54.2 min |
| PHP 8.5, MySQL 8.4 | Intel Xeon Platinum 8573C | 13.7 min | 54.4 min |

The same suite takes 6 to 16 minutes for these reasons:

1. **MySQL builds the schema slowly.** 56 tests run the real migrations (installer, upgrade, restore and hook tests, and the
   first test of every process): **22.8 of the 54.4 minutes** on MySQL, 5.0 on MariaDB – about 24 seconds per build on MySQL,
   5 on MariaDB. Of the migrations, *merge logins into people* (about 4 s) and *store times in UTC* (about 2 s) are the
   largest; released migrations stay as they are. Server options do not help: without the binary log, without doublewrite and
   with `innodb_flush_method=nosync` a build still took 24–25 s (measured locally, MySQL 8.4 in a tmpfs).
2. **The runner.** GitHub hands out different processors, and the same job differs by up to 60 %: in the full run after the
   test review *PHP 8.5, MySQL 8.4* took 15.7 minutes on an AMD EPYC 7763 and *PHP 8.3, MySQL 8.4* 9.7 minutes on an EPYC
   9V45; on MariaDB the EPYC 7763 is about 25 % slower than an EPYC 9V74. Since the test review every test job writes its
   processor into the summary.
3. **Coverage** (PHP 8.3, MariaDB 11) makes the tests about 1.5 times as slow (on the same processor: 58.8 instead of 39.8
   minutes).
4. **The redo log of MySQL** (100 MB) was full about 25 times per job ("Threads are unable to reserve space in redo log"),
   mostly while several processes built schemas. Since the test review it has 1 GB: the warnings are gone (0 in every MySQL
   job), the time on the same processor did not change measurably (EPYC 9V74: 11.5–12.1 minutes before, 12.2 after).

Not a reason: no test sleeps longer than 1.5 seconds (`EnvFileTest` on purpose), and no test waits for the network – every
test that takes more than a second takes at least 35 % longer in the slowest of the eight jobs than in the fastest, which a
wait would not. The webhoster suite (`tests/Webhoster`) runs in its own job and is not part of these numbers.

The 15 slowest tests of *PHP 8.5, MySQL 8.4* (the test job of a push to `develop`), in seconds:

| Test | MySQL 8.4 | MariaDB 11 | why |
| --- | ---: | ---: | --- |
| `InstallMailTest` the command line installer asks, tests and stores the mail server | 70 | 14 | three installations |
| `InstallTokenTest` the line of the token in the env file is removed after the installation | 48 | 10 | two installations |
| `InstallMailTest` without a mail server the done page says that the login mail does not … | 47 | 9 | two installations |
| `HookTest` demo hook installs demo data once and only in demo environments | 47 | 17 | installation and demo |
| `MergeLoginsUpgradeTest` (3 tests) | 25–28 | 6–7 | migrations up to an old version, then the upgrade |
| `AccountingAdminTest` every page opens | 28 | 9 | first test of its process: schema; every page of the accounting |
| `RestMcpParityTest` every tool decides alike via REST and MCP | 27 | 25 | every MCP tool twice (CPU, not the database) |
| `SchemaSnapshotTest` a replayed build is the real build | 26 | 5 | builds the schema for real (that is what it tests) |
| `TablePrefixInstallTest`, `TablePrefixTest` | 18–25 | 5 | installations with and without prefix |
| 40 more installer tests (`AccountingChoiceTest`, `InstallationTemplatesTest`, `DisclaimerAndInnoDbTest`, …) | 23–25 each | 4–5 each | one installation each |

Since 136A the installer tests replay the snapshot of the schema
([above](#the-installations-replay-the-snapshot-too-136a-december-2026)).

**After the split** (7 December 2026): the quick run of a push to `develop` took **13.6 minutes with 5 jobs** (run
47736144275; its test job 12.2 minutes on an EPYC 9V74), before **17 minutes with 25 jobs**; a full run of `develop` (run
47736145229) 17 minutes, all green. The job *Webhoster limits* takes 7 instead of 3 minutes on MariaDB (every test migrates a
database on disk); its operations stay within the limits (the slowest: *Issue and send* of 250 invoices 8 s, an import request
23 s, the participant list of 400 people 82 MB).

Fetch the JUnit files of a run (artifacts `junit-php<version>-<database>`, 14 days) with
`gh run download <run> -p 'junit-*'`; every `<testcase>` has its time in `time`.

## Running the tests locally

With the development containers of [setup.md](setup.md):

```sh
# SQLite in memory, in parallel (fast, no database container needed)
docker compose -f compose.dev.yaml run --rm --no-deps -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: app \
  php artisan test --parallel

# MariaDB of the development containers, in parallel: once, allow the test databases ...
docker compose -f compose.dev.yaml exec db mariadb -uroot -proot \
  -e "GRANT ALL PRIVILEGES ON \`kasmin\_test\_%\`.* TO 'kasmin'@'%'"
# ... then
docker compose -f compose.dev.yaml run --rm app php artisan test --parallel

# One test class or method (not in parallel: the overhead is not worth it)
docker compose -f compose.dev.yaml run --rm app php artisan test --filter=InvoicesTest
```

- `--processes=4` uses fewer cores, e.g. while something else runs.
- A database as fast as in the CI: a throwaway MariaDB/MySQL container with `--tmpfs /var/lib/mysql`, then
  `php tests/ci/fast-database.php <host> 3306 <root password>` once (never against a database whose data you need).
- `--recreate-databases` drops and creates the databases of the processes first – after switching between branches
  with different migrations, if a test database is in a strange state.
- `--drop-databases` removes them at the end.
- Without `--parallel` the tests run in one process on the database `DB_DATABASE` as before. Do not start two such runs
  on the same database at the same time.

## Limits

- A single process is not faster: running one class or a few tests in parallel only costs the start of the processes.
- With MariaDB/MySQL the processes need a database server that can take several connections at once; the database
  container of `compose.dev.yaml` and the services of the CI can.
- A new test must not write to a fixed path outside `storage_path()` (e.g. `/tmp/kasmin.txt`): use `tempnam()` or a
  random name. A test that needs a free network port must ask the system for one instead of using a fixed number.
