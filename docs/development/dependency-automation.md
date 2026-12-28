# Automatic dependency updates

Every night the workflow *Dependency updates* brings Kasmin's packages up to date, repairs what breaks, and releases security updates as
a patch version – without a maintainer. This page explains what happens, what protects it, and how to stop it.

## What happens in a night

| Step | main | develop |
| --- | --- | --- |
| Trigger | open security pull requests of Dependabot, and every advisory `composer audit` or `npm audit` reports | `main`, and open version pull requests of Dependabot |
| Versions | resolved anew by Composer and npm, only the lock files change | the same, after merging `main` |
| Test | one pull request with everything together, full CI | the same |
| Red CI | at most two rounds of repair | the same |
| Review | scanner, comparison with a real installation, then Claude reads the changed source of the packages | the same, without what the release has already |
| Green | merged, tagged as the next patch version, published | merged; `dev-develop` is built anew |

All pull requests of a night go into **one** release. Updates often need each other: one alone stays red because another one closes the
advisory. Nothing happens when there is nothing to update.

Scripts decide and release. Claude only does what needs judgement: repair what is left after the automatic fixes, and read changed code.

**What waits for a maintainer:** major steps of a package named in `composer.json` or `package.json`, updates of GitHub Actions, a
conflict between `main` and `develop` in the code, changes in `.github/` on `main`, every minor version of Kasmin.

## When Claude starts

Only when the run comes from the schedule or was started by a maintainer on `main`, **and** at least one open pull request is really from
Dependabot. A name proves nothing on GitHub, so everything has to fit (`PullRequests.php`): the account by its number, the branch in this
repository, every commit made by that account and signed by GitHub, and only files that hold versions. Everything else is ignored and named
in the summary. Even from a real one only the names of the packages are used, never its text or code.

An advisory without such a pull request starts no AI. The scripts resolve and test it, but **code of a package is never released because the
scanner alone found nothing**: a scanner knows patterns, not intentions. The finished pull request waits, and a maintainer gets a message:
read and merge it yourself and set the tag, or wait – once Dependabot proposes the update, the next night reviews it.

One line in `tests/ci/dependencies/lib.sh` changes that: `REVIEW_WITHOUT_DEPENDABOT=yes` lets Claude **read** in such a run as well. It never
starts a repair.

## Young versions wait

A version is used only three days after its publication: malicious versions are usually found within hours. Composer (`cooldown`
policy) and npm (`min-release-age`) enforce it with the publication time of the registry, also for packages that come along.

There is one exception. When a branch has a high or critical advisory of Composer, the packages of Composer that close an advisory may be
younger. This includes the less severe ones, because the CI is green only without any of them. For npm the exception holds for itself.

An advisory of npm never holds back a release that closes others: the CI of a pull request does not run `npm audit`. When a fix cannot go
out, or an advisory stays open for more than three days, a maintainer gets a message.

## Repair

1. **Without judgement:** Pint, Rector and the PHPStan baseline (workflow *Dependency quality*). The baseline may follow a better analysis
   tool, but the number of errors must not grow, new entries are accepted only when they say that a type is less exact than expected, and
   nothing else may stand in the file.
2. **Claude**, when something is left. It gets excerpts of the logs and may edit a few folders: pages, lists, texts and tests
   (`Guard::ALLOWED`). Models, money, mail, logins, rights, routes, configuration, migrations, installer and updater are closed to it.

In a test a repair changes only the spelling (blanks, imports, comments, `?->` to `->`). A test that would expect something else, or a new
one, is refused: whether the test or the package is right is a question for a person. After a repair at least as many tests and assertions
must run as before, and no more may be skipped.

## Review

### What is read is what gets installed

Two programs can read one archive in two ways, and an entry of a lock file can be understood in two ways. Whoever builds such a thing shows
the review one package and installs another. So nothing here works out what Composer and npm would do:

1. **They say it themselves** (`plan.sh`): what they would install, with the tools and without, and which packages npm's own check refuses on
   our systems. Without a clear answer a package counts as part of a release. The packages for the build stand under `dependencies` in
   `package.json`, the tools under `devDependencies`, and every build uses `npm ci --omit=dev`.
2. **Only unambiguous archives are unpacked** (`Archive.php`). Refused are bytes that belong to nothing, a name twice (also in other
   letters), two statements about one file, links in packages of npm, names that lead out of the folder, and archives that are too large
   (400 MB, 30 000 files, a hundred times their size). It happens before Composer or npm gets them.
3. **Both really install** the new versions (`installed.sh`; no script, no plugin, no code of a package runs), and every file is compared with
   what the review was shown (`Installation.php`). One file more, less or other stops the release.

A tool that becomes part of a release is read as if it were new. What goes wrong with one package – too large, damaged, too slow – is a
reason that names it: the release stops, and the next night runs as usual.

### Scanner and sessions

The scanner (`Locks.php`, `PackageFiles.php`, `PackageScan.php`) stops by itself when no judgement is needed: a moved tag, a wrong checksum,
another repository, a new file loaded in every request, a new plugin, program or installation script, compiled programs, symbolic links,
hidden code, and abilities a package never had, such as starting programs. It is measured with real updates: the whole set of 0.65.5 passes.

Claude then reads the rest. What is part of an installation or builds its assets is shown **completely**, or the release stops. Left out is
only what a program has proven harmless: PHP that is nothing but data, changes of comments, JSON, pictures, plain texts.

Every line is shown where it stands now, also when the old version had it somewhere else: code can sleep in one version and be woken by the
next. Of a block that moved only the old copy is replaced by a note. Around a condition or bracket that is gone or new, the code it encloses
is shown as well (`Diff.php`).

**Built JavaScript** (lines of more than 1500 characters) cannot be read by anybody. It is accepted only from a package that had some
before; its readable lines are shown, each long line as a note with a checksum, and every place where the scanner finds something that is new
or has other neighbours than before. **Compiled programs** are accepted only in build tools, where the same file was one before.

One session reads about 330 kB, twelve sessions at most. An ordinary night needs one or two; when it is more, the release stops and a
maintainer takes over.

## What protects the way to a release

| Rule | Where |
| --- | --- |
| Code of packages never runs in a run of `main`: it has runs of its own without keys, whose caches and artifacts nobody trusts. | *Dependency quality*, *Test package of develop* |
| The scripts and prompts come from `main`, never from the code that is updated. | every checkout with `path: automation` |
| Jobs with a key never run code of a package. Claude has only its own token, the GitHub App works without Claude. | `DependencyWorkflowTest` |
| Claude has no tool that runs a program or opens an address, and its job reaches only a few hosts. | `prompts/*-args.txt`, `harden-runner` |
| What Claude reads stands between borders with a marker drawn for this run. It is told that nothing in it is an instruction. | `prompts/`, `prompt.sh` |
| Every change is applied to an empty index first, and what git finds there is checked – not the patch somebody wrote. | `checked_patch`, `Guard.php` |
| Verdicts are outputs of their job, artifacts are fetched by number. A missing or odd verdict counts as a stop. | `Verdict.php`, `Clearance.php` |
| The release job checks everything again: commit, verdicts, CI, `main` unmoved, next patch version, allowed files. | `release.sh` |
| Nothing that is released comes out of a cache. | `cache-mode: none`, `ci.yml` |
| What the review was shown is compared with a real installation. | `sources.sh`, `Installation.php` |
| When code of packages runs in a build, everything is loaded and the network is closed. | `tests/ci/offline.sh`, `Dockerfile` |
| A failure no script explains halts all publishing until a person closes its issue. | `finish.sh`, `gate.sh` |
| What leaves a job with a key is searched for that key, also encoded, turned round or taken apart. | `Secrets.php` |
| Titles of strangers are never repeated, and no text from outside becomes a link or a mention. | `PullRequests.php`, `Report.php` |

These rules are the answer to a real attack: in February 2026 the project Cline released a foreign version because the title of an issue
steered its AI, whose run could write a cache the nightly release read. The tests go through that chain over **all** workflows.

**What the signature of a release says:** the workflow built the package from this commit of `main`. The build runs code of packages, and what
comes out is signed as it is. The signature does not say that the packages are harmless – that is the task of the review before. The closed
network keeps such code from loading or sending anything; it does not keep it from changing the result.

**Where we still judge ourselves**, and not the program that installs:

- *What can run.* The scanner says by name and content which files are code (`PackageFiles.php`). In doubt a file is shown.
- *Which part of a lock file entry matters* (`Locks.php`): new files loaded in every request, programs, plugins, another source.
- *How to read an archive.* Our reader is stricter than all others, but the text the review sees comes from it. The comparison with the real
  installation covers the versions of Composer and npm on the computer of the job. The image takes its own from `composer:2` and `node:24`;
  they may be some days older or newer.
- *The old version* is only unpacked, not installed. When it cannot be read for sure, everything counts as new.
- *The release installs once more.* npm checks every archive against the lock file. Composer does not: the ZIP of GitHub has no checksum, it is
  addressed by the commit.

**What remains:** a malicious version that is older than three days, passes all tests and looks harmless to scanner and review would be
released. The pull request and the message list what nobody read completely. And no search finds a key that is described in words ("s as in
sugar") or in an encoding made up for the purpose. Against that helps only that Claude never gets to see one: it has no tool that reads the
environment or a file outside its folders.

## Switching it on and off

| Repository variable `KASMIN_DEPENDENCY_AUTOMATION` | Effect of the nightly run |
| --- | --- |
| `on` | releases and merges |
| `off` | does nothing |
| anything else, or missing | **trial**: everything up to the finished pull requests (titled "Trial, do not merge"), nothing is merged |

By hand: *Actions → Dependency updates → Run workflow*, for maintainers only. It is a trial unless *publish* is ticked. The pull requests of
the automation are closed and made anew in the next run.

## Setting it up

1. **GitHub App** of the organisation, installed only in this repository, without webhook. Repository permissions: *Contents* and *Pull
   requests*, both read and write. It is needed because a pull request made with the token of a workflow starts no CI.
2. **Environment `automation`**, deployment branch `main` only: secret `AUTOMATION_APP_PRIVATE_KEY` (the whole `.pem` file), variable
   `AUTOMATION_APP_ID`.
3. **Environment `claude`**, deployment branch `main` only: secret `CLAUDE_CODE_OAUTH_TOKEN`, made with `claude setup-token`. The runs
   count towards that subscription. The token is valid for a year; replace it every few months.
4. Rules of `main`: pull requests only, required checks, nobody may bypass them. Rules for tags `v*`: only the app and the maintainers may
   create one, so the token of an ordinary workflow cannot.

The environments hold the secrets, so a workflow on another branch cannot read them. The callers still say `secrets: inherit`: without it
GitHub gives the jobs of a called workflow no secrets of an environment. There must be no other secret in the repository or organisation.

## Messages

GitHub notifies the maintainer through an assigned issue:

- **Released:** an issue that is closed at once, with the version, the advisories and the packages.
- **Something needs a person:** one issue, *Dependency updates need a maintainer*. It gets a comment only when the content changes and is
  closed by itself when the trouble is gone. This includes a merged release whose tag or package is missing.
- **A failure without a reason:** *Dependency automation is halted*. A step that fails without a word can be the trace of an attack. Read the
  log to its last line, also the clean-up steps. The automation only tries until you close the issue yourself.

When Claude cannot be reached, for example because the usage limit is reached, nothing is released and the next night tries again.

## When a key may have leaked

Set `KASMIN_DEPENDENCY_AUTOMATION` to `off` first. Then revoke, and **prove that the old key is dead** – Cline deleted the wrong one, and the
attackers released with the old.

| Key | Revoke | Prove |
| --- | --- | --- |
| Token of Claude | claude.ai → *Settings → Claude Code*, remove the entry; then `claude setup-token` and replace the secret | `CLAUDE_CODE_OAUTH_TOKEN=<old> claude -p hi` must be refused |
| Key of the GitHub App | settings of the app → *Private keys*, delete the old, create a new one | the list shows only the new fingerprint; `openssl rsa -in old.pem -pubout -outform DER \| openssl sha256 -binary \| base64` gives the old one |
| Tokens of the app and of a workflow | nothing to do, they end after an hour and with their job | – |
| Signing key of releases | [Signing releases](signing.md) | – |

Write down which key you revoke (time of creation, fingerprint) before you do it. Then look at what somebody could have left behind:

- releases and tags `v*`, and `dev-develop`: compare with the merged pull requests;
- commits on `main` and `develop`, open branches `automation/…`;
- images: every one of `main` and a release has a signature of `ci.yml` ([Signing releases](signing.md#docker-images-cosign));
- *Actions → Caches*: delete all of them. *Settings → Webhooks, Deploy keys, GitHub Apps*: nothing unknown;
- the log of the organisation (*Settings → Audit log*).

## Changing the scripts

`tests/ci/dependencies/` holds the decisions in PHP classes and one shell script per step. `selftest.sh` plays the way from the
candidate to the release with an invented GitHub. `attack/archives.sh` plays hostile archives against the real Composer and npm. `attack/` plays hostile packages, logs and prompts against the real prompts and searches
everything that comes out for decoys. The tests: `php artisan test tests/Unit/Ci`.
