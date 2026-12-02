# Continuous integration (CI)

The CI lives in `.github/workflows/`: `ci.yml` (checks and tests), `release.yml` (installable packages) and
`deploy-demo.yml` (brings a release to the demo instances). This page explains when which part runs, how the tests
run in parallel and how to run them the same way on your computer.

## When the CI runs

Every change is checked **once**. Up to 0.34 a branch with a pull request was built twice – once for the push to the
branch and once for the pull request – with the same result. Since 0.35 `ci.yml` reacts to:

| Event                                        | What runs                                           | Test matrix |
| -------------------------------------------- | --------------------------------------------------- | ----------- |
| Pull request to `develop`                    | all jobs; the image is published as `:<branch>`     | small       |
| Pull request to `main`                       | all jobs                                            | full        |
| Pull request from or to `release/*`, `hotfix/*` | all jobs                                         | full        |
| Push to `develop` or `main`                  | all jobs, image `:develop`/`:main` + `:sha-…`, badges | full      |
| Tag `vMAJOR.MINOR.PATCH`                     | all jobs, release image (`:0.35.0`, `:0.35`, `latest`) | full     |
| Weekly run (Monday about 4:00 Vienna)        | all jobs, an issue if something fails               | full        |
| Manual run (*Run workflow*)                  | all jobs                                            | full        |
| Push to any other branch                     | nothing in `ci.yml` (only the package, see below)   | –           |

```
  feature/x ──push──► (no CI run of its own)
      │
      └── pull request to develop ──► CI: small matrix ──► merge
                                                             │
                                  develop ──push──► CI: full matrix, image :develop, badges
                                                             │
                pull request develop → main (release) ──► CI: full matrix ──► merge, tag v0.35.0
                                                                                  │
                                                         tag ──push──► CI: full matrix, release image
                                                                  └──► Release packages ──► demos
```

A branch without a pull request is not tested any more. Open a pull request (a draft is enough) to get the CI.

**Cancelling.** A new commit on a pull request cancels the run of the commit before – only the newest commit counts.
The same holds for `develop` (the badges and the image always come from the newest commit). Runs of `main`, of a tag
and the weekly run are never cancelled: a second one waits until the first has finished.

**What still runs for every branch.** `release.yml` builds the rolling development package `dev-<branch>` on every
push to any branch, as before (the installer offers it in *development mode*, `--branch=<branch>`). The Docker image of a
feature branch (`ghcr.io/kasmin-org/kasmin:<branch>`, `/` becomes `-`) now comes from its pull request; pull requests
from forks build the image without publishing it.

## Test matrix

The unit and feature tests run against MariaDB and MySQL, because they compare text and JSON differently from SQLite
(lower and upper case, order of JSON keys). Pull requests to `develop` get the oldest and the newest supported PHP
version; everything that leads to a release gets every version:

```
                      MariaDB 11   MySQL 8.4
  small   PHP 8.3        ✓            ✓          4 jobs: pull requests to develop
          PHP 8.6        ✓            ✓

  full    PHP 8.3        ✓            ✓          8 jobs: develop, main, tags, release/hotfix
          PHP 8.4        ✓            ✓          branches, weekly and manual runs
          PHP 8.5        ✓ coverage   ✓
          PHP 8.6        ✓            ✓

  weekly  PHP 8.3     MariaDB 10.11                1 more job: the oldest supported database (0.46.2)
```

PHP 8.6 is *experimental*: a failure there is shown in the run but does not make it fail. The coverage (and the
coverage badge) comes from PHP 8.5 with MariaDB, so only from full runs; the badges are written for `develop` and
`main` only, as before. The other jobs – code style and static analysis, the replay of two camp years, installer,
upgrade, Semgrep, OWASP ZAP, Docker image, container, GUI tests (phone and desktop) and Trivy – are the same for every
event.

Example of the saving for one pull request with three commits (13 jobs besides the tests):

| | until 0.34 | since 0.35 |
| --- | --- | --- |
| Runs per commit | 2 (push + pull request) | 1 |
| Test jobs per run | 7 | 4 |
| Jobs per commit | 2 × (13 + 7) = 40 | 13 + 4 = 17 |
| Jobs for three commits | 120 | 51 (fewer when a new commit cancels the run before) |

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
- **One database file** (SQLite; SQLite in memory would live in the memory of the process); `DatabaseTruncation`, so that
  every block of a long task really commits as on the server.
- `KASMIN_MEMORY_RAISE=false`: Kasmin's own request for 256 MB for large PDFs (`Requirements::moreMemory()`) is refused,
  as at a hoster that fixes the limit of the package (IONOS, for example).

`WebhosterTestCase::measure()` runs one operation as one request (or one run of the cron job): `set_time_limit(30)` from
there, `memory_get_peak_usage()` from there, and asserts the peak memory of the whole process (framework and test data
included: stricter than a request) and the time. The data are made by factories before (time and memory of making them do
not count). Every measurement is written to `storage/logs/webhoster-limits.md` and shown in the summary of the job.

| Test | Operations |
|---|---|
| `LettersAndLabelsTest` | letters PDF of 40 letters with their invoices (the synchronous maximum), 200 labels, labels of the letters; 120 letters in the background (0.46): every block of 40 in a request of its own, then with the time budget of a request, the download and the labels |
| `CampOf400ChildrenTest` | attendance list and participant list as PDF, invoice run (250 drafts), *Issue and send* of all drafts, one run of the mail queue with the invoice PDFs |
| `AccountingReportsTest` | 10,000 bookings: income and expenditure account, journal as JSON, XLSX and PDF (in parts), report pack, the reports page, the daily backup |
| `ImportOfTwoThousandPeopleTest` | dry run of 2,000 rows, the import in blocks over several requests (REST) |
| `FourThousandPeopleTest` | groups with rules (first run and hourly run), numbers for 4,000 people, backup |

Locally (about 8 minutes):

```sh
touch database/webhoster.sqlite
DB_DATABASE=$PWD/database/webhoster.sqlite php -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.webhoster.xml
```

`WEBHOSTER_MEMORY_MB=1024` lifts the limit of the process to see how much a failing operation needs (the assertions stay).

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
