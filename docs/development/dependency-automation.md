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
| Review | the old and the new installation are compared, Claude reads every difference | the same, without what the release has already |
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

An advisory without such a pull request starts no AI. The scripts resolve and test it, but **nothing that changes in a release goes on unread**.
The finished pull request waits, and a maintainer gets a message: read and merge it yourself and set the tag, or wait – once Dependabot
proposes the update, the next night reviews it. Only an update of tools goes on by itself: the release stays the same to the last byte.

## Young versions wait

A version is used only three days after its publication: malicious versions are usually found within hours. Composer (`cooldown`
policy) and npm (`min-release-age`) enforce it, also for packages that come along. What Kasmin has already does not wait again, and no update is
ever a step back to an older version.

There is one exception. When a branch has a high or critical advisory of Composer, the packages of Composer that close an advisory may be
younger. This includes the less severe ones, because the CI is green only without any of them. For npm the exception holds for itself.

An advisory of npm never holds back a release that closes others: the CI of a pull request does not run `npm audit`. When a fix cannot go
out, or an advisory stays open for more than three days, a maintainer gets a message.

## Repair

1. **Without judgement:** Pint, Rector, `?->` where PHPStan says that the value is never null, and the PHPStan baseline (workflow *Dependency
   quality*). The baseline may follow a better analysis tool, but the number of errors must not grow, new entries are accepted only when they
   say that a type is less exact than expected, and nothing else may stand in the file.
2. **Claude**, when something is left. It gets excerpts of the logs and may edit a few folders: pages, lists and texts (`Guard::ALLOWED`).
   Models, money, mail, logins, rights, routes, configuration, migrations, installer and updater are closed to it. It creates no file, and its
   change is only taken when it ends with an answer in the right form: half a repair is none.

**A repaired update of `main` waits for a person** at first, also when everything is green (`REPAIRED_MAIN_WAITS` in `lib.sh`): the review is its
only reader. Set it to `no` once enough repairs were read and right.

**The tests are closed for Claude.** Whether a test or a package is right is a question for a person. The programs of step 1 may change in a test
only how PHP is written, not what it says: `Guard::sameCode` compares the tokens of PHP, and only blanks, comments, a last comma, the order of
imports and `?->` to `->` may differ. After a repair at least as many tests and assertions must run as before, and no more may be skipped;
when the numbers are missing, a person has to look.
What else a repair means is judged by the review, which reads it first.

## Review

**Two real installations are compared, and nothing is worked out.** Composer and npm install the lock files of the old and of the new state,
with the same script as every release (`tests/ci/load.sh`). Then every file and every link is compared: path, content, mode, target
(`Trees.php`). What is not in the new installation does not exist, what was not in the old one is new. For `develop` a third installation, that of
`main`, takes away what a release has at the same place already.

**Every difference is shown completely, or the update waits for a person.** There is no kind of file that counts as harmless: licences, manuals,
translations, JSON, files that are gone or have another name stand there like code. What cannot be seen gets a name (`<U+202E>`), and long lines
are broken where a statement ends (`Text.php`). A picture or a font is shown with its size, checksum and readable parts.

| Waits for a person | Why |
| --- | --- |
| compiled code, an archive, any other file that is neither a text nor a complete picture or font | nobody can read it |
| a picture or font that PHP or Node would run, a new content that looks like the old one | nobody does that by accident |
| an optional package npm has left out although it is for this system | the next computer would install it |
| more than twelve sessions can read (3.6 MB) | half read is not read |
| a tag that was moved, another repository, no checksum, another package under the name | two installations cannot show it (`Locks::origins`) |
| hidden code, or an ability the package never had | the scanner (`PackageScan.php`) |

The scanner only adds reasons to stop and hints for the reader. It never says that something is harmless.

**Tools for checks and tests** (`require-dev`, `devDependencies`) never get into a release. They are shown last, in at most two more sessions;
what does not fit, and what is compiled, is named in the pull request. That means: a malicious tool could make a red CI green. It could not
bring anything into a release that was not read, and its own patches are checked like those of a stranger.

A person finds all changes as one text, `changes.txt`, in the artifact *sources-main* (or *sources-develop*) of the run.

**How much is read.** Measured with the updates of December 2026:

| Update | Changes in a release | Sessions | Result |
| --- | --- | --- | --- |
| 0.65.5 → 0.65.6, two packages | 0.1 MB | 1 | goes on |
| 0.65.3 → 0.65.4, a security night | 0.5 MB | 2 | goes on |
| 0.65.2 → 0.65.3, a week of Laravel | 2.2 MB | 10 | goes on |
| 0.65.4 → 0.65.5, eleven days with Filament and Vite | 12.7 MB | – | waits: too much, compiled code |

## What protects the way to a release

| Rule | Where |
| --- | --- |
| Code of packages never runs in a run of `main`: it has runs of its own without keys, whose caches and artifacts nobody trusts. | *Dependency quality*, *Test package of develop* |
| The scripts and prompts come from `main`, never from the code that is updated. | every checkout of the workflows |
| Jobs with a key never run code of a package. Claude has only its own token, the GitHub App works without Claude. | `DependencyWorkflowTest` |
| Claude has no tool that runs a program or opens an address, and its job reaches only a few hosts. | `prompts/*-args.txt`, `harden-runner` |
| What Claude reads stands between borders with a marker drawn for this run. It is told that nothing in it is an instruction. | `prompts/`, `prompt.sh` |
| Every change is applied to an empty index first, and what git finds there is checked – not the patch somebody wrote. | `checked_patch`, `Guard.php` |
| Verdicts are outputs of their job, artifacts are fetched by number. A missing or odd verdict counts as a stop. | `Verdict.php`, `Clearance.php` |
| The release job checks again: commit, verdicts, CI of our own branch in this repository, `main` unmoved, next patch version. | `release.sh` |
| Nothing that is released comes out of a cache. | `cache-mode: none`, `ci.yml` |
| The review reads the difference of two real installations, made by the same script as a release. | `review.sh`, `load.sh` |
| Every build compares its own installation with the one that was read. | `installation.sh` |
| Installing and building can write only into their own folders; when code of packages runs, there is no network either. | `tests/ci/closed.sh`, `Dockerfile` |
| Whatever goes wrong in one of our scripts – an error, a warning of PHP, no memory, a full disk, the time – becomes a sentence with the name of the step. | `frame` in `lib.sh` |
| A failure no script explains, and something like a key in an answer of Claude, halt all publishing until a person closes the issue. | `finish.sh`, `gate.sh` |
| What leaves a job with a key is searched for that key, also encoded, turned round or taken apart. | `Secrets.php` |
| Titles of strangers are never repeated, and no text from outside becomes a link or a mention. | `PullRequests.php`, `Report.php` |

These rules are the answer to a real attack: in February 2026 the project Cline released a foreign version because the title of an issue
steered its AI, whose run could write a cache the nightly release read. The tests go through that chain over **all** workflows.

**What the signature of a release says:** the workflow built the package from this commit of `main`. The build runs code of packages, and what
comes out is signed as it is. The signature does not say that the packages are harmless – that is the task of the review before. Such code cannot
load or send anything and cannot change the computer around it; it can change the result.

**What is pinned.** The release job writes a checksum of the installation that was read into the message of the merge commit
(`Reviewed-installation: …`). Every build from it – the release, the image also in its weekly rebuild, `dev-develop` – computes the checksum of its
own installation and stops when it is another one (`tests/ci/installation.sh`): because GitHub made a ZIP anew with other content, because an
optional package was left out or added, or because another version of Composer or npm unpacks something in another way. Left out are three lists
Composer makes of the whole project. When somebody changes the lock files by hand, there is no such line, and nothing is compared; the image then
still depends on the versions behind `composer:2` and `node:24`.

**Code that sleeps.** Shown is what changes, with ten lines around it, three when there is much. Code that was in Kasmin before the automation
began, or that a person let through, is not read again when a later version wakes it up.

**What remains:** a malicious version that is older than three days, passes all tests and looks harmless to scanner and review would be
released. The pull request and the message list what nobody read completely. And no search finds a key that is described in words ("s as in
sugar"), in Base32 or in an encoding made up for the purpose. Against that helps only that Claude gets to see none: it starts with an empty home
folder and nothing of the environment but its own token, and it has no tool that reads the environment or a file outside its folders. That is a
promise of Claude Code, not of the operating system.

## Switching it on and off

| Repository variable `KASMIN_DEPENDENCY_AUTOMATION` | What happens |
| --- | --- |
| missing, or `manual` | nothing by itself. *Actions → Dependency updates → Run workflow* is a trial, with *publish* ticked it is real |
| `trial` | every night a trial |
| `on` | every night, releases and merges |
| `off` | nothing, not even by hand |

A **trial** does everything up to the finished pull requests ("Trial, do not merge") and merges nothing. It is public, runs the CI, writes issues
and uses the subscription of Claude. The pull requests of a run are closed by the next one; after the last trial close them by hand.

Two more switches stand in `tests/ci/dependencies/lib.sh`: `REPAIRED_MAIN_WAITS` (above) and `DEVELOP_MAY_STAY_UNREAD`, normally `no`. With `yes`
`develop` takes green updates although something could not be read. Compiled files and the largest packages stay unread and are written into
`tests/ci/unread.json`, the rest is read. No release is built while `main` has an entry in that file: read the package from the first to the last
version, then take the entry out.

## Setting it up

1. **GitHub App** of the organisation, installed only in this repository, without webhook. Repository permissions: *Contents* and *Pull
   requests*, both read and write. It is needed because a pull request made with the token of a workflow starts no CI.
2. **Environment `automation`**, deployment branch `main` only: secret `AUTOMATION_APP_PRIVATE_KEY` (the whole `.pem` file), variable
   `AUTOMATION_APP_ID`.
3. **Environment `claude`**, deployment branch `main` only: secret `CLAUDE_CODE_OAUTH_TOKEN`, made with `claude setup-token`. The runs
   count towards that subscription. The token is valid for a year; replace it every few months.
4. **Rules of `main` and `develop`:** pull requests only, required checks, no required approval (the app cannot approve its own), merge commits
   allowed, no required signatures. Rules for tags `v*`: only the app and the maintainers may create one.
5. **Actions → General:** approval for all external contributors. **Members** of the organisation: only people who may start a release.
6. Optional: variable `KASMIN_MAINTAINER`, the account the issues are assigned to.

The environments hold the secrets, so a workflow on another branch cannot read them. The callers hand on the two names, never "all secrets".

**The first time.** The automation never brings changes in `.github/` from `main` to `develop`, so merge `main` into `develop` by hand once.
Expect conflicts in `dependabot.yml`, `ci.yml`, `release.yml`, `CHANGELOG.md`, `Dockerfile`, `composer.lock` and the pages about CI and signing.
In `release.yml` keep the triggers of `develop`: if both sides started for a push to `develop`, two workflows would publish `dev-develop`. In
`package.json` keep vite and its plugins under `dependencies`: until then everything counts as part of the build. Resolve the lock files with
`composer update --lock` and `npm install --package-lock-only`, never by hand.

After a release *Update develop after a release* moves `develop` forward when it has nothing of its own; with `on` it leaves the merge to the
automation. *Deploy demo instances* follows every release, also an automatic one.

## Messages

GitHub notifies the maintainer through an assigned issue. *Dependency updates need a maintainer* has always the text of the last night, gets a
comment when something is different, and is closed by itself. *Kasmin X.Y.Z is released* is closed at once. *Dependency automation is halted* is
closed only by you.

| Message | Meaning | What to do |
| --- | --- | --- |
| something needs an explanation | the scanner or a session found something, or a text tried to instruct Claude | read the named place in `changes.txt`; harmless: merge and tag yourself, otherwise report the package. The same update is not read again |
| somebody has to read the packages | too much, compiled, no pull request of Dependabot, no answer of Claude, or a repaired update | read it, or wait for the next night when the reason says so |
| needs a decision | a conflict with `develop`, no fitting versions, an advisory without a fix | as the reason says; `config.audit.ignore` for an advisory that does not concern Kasmin |
| it could not be finished | a script says why: an outage, red checks, a refused repair | nothing for an outage. Red: repair the pull request, or wait for a newer version |
| the last release is not finished | `VERSION` on `main` has no tag, or no package | set the tag on the merge commit, or run *Release packages* for it again |
| dev-develop was not built | the workflow *Test package of develop* failed | read its log; the next night tries again |
| automation is halted: a failure without a reason | a step ended without a word, perhaps the trace of an attack | read the log to its last line, also the clean-up steps; close the issue |
| automation is halted: something like an access key | an answer of Claude was withheld | the next section, then close the issue |

A run you end by hand halts nothing. **Silence is no proof of health:** GitHub switches scheduled workflows off after 60 days without activity in
the repository, and a run that does not start sends nothing. Look at *Actions* now and then.

Inside of a run: *Which versions* resolves, *Pull request* opens it, *CI* waits, *Repair 1* and *2* repair, *What changes* installs and compares,
*Review 1 … 12* read, *Result* puts it together; then *Release*, *Merge into develop*, *Test package of develop* and *Report*.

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

`tests/ci/dependencies/` holds the decisions in PHP classes and one shell script per step. Claude Code is started by `session.sh` in the version of
`claude.version`, with a checksum – no action does it, so nothing else is loaded beside the key and the attack tests start the very same. Renew
both lines there every few months from `https://downloads.claude.ai/claude-code-releases/<version>/manifest.json` and run the attack tests. `selftest.sh` plays the way from the
candidate to the release with an invented GitHub. `attack/trees.sh` installs hostile packages with the real Composer and npm and checks that all
of it is shown. `attack/` plays hostile packages, logs and prompts against the real prompts and searches
everything that comes out for decoys; run it after every change of a prompt. The tests: `php artisan test tests/Unit/Ci`.
