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

An advisory of npm, or versions of npm that do not fit together, never hold back a release that closes others: the CI of a pull request does not run `npm audit`. When a fix cannot go
out, or an advisory stays open for more than three days, a maintainer gets a message.

## Repair

1. **Without judgement:** Pint, Rector, `?->` where PHPStan says that the value is never null, and the PHPStan baseline (workflow *Dependency
   quality*). The baseline may follow a better analysis tool, but the number of errors must not grow, new entries are accepted only when they
   say that a type is less exact than expected, and nothing else may stand in the file.
2. **Claude**, when something is left. It gets excerpts of the logs and may edit a few folders: pages, lists and texts (`Guard::ALLOWED`).
   Models, money, mail, logins, rights, routes, configuration, migrations, installer and updater are closed to it. It creates no file, and its
   change is only taken when it ends with an answer in the right form: half a repair is none.

**A repaired update of `main` is released in the same night** when everything is green. The review is then the only reader of the repair, so it
gets **two sessions of its own**: both see the repair and the list of the updates and nothing else, neither knows of the other, and each can stop
the release. With `REPAIRED_MAIN_WAITS=yes` in `lib.sh` such an update waits for a person as well.

**The tests are closed for Claude.** Whether a test or a package is right is a question for a person. The programs of step 1 may change in a test
only how PHP is written, not what it says: `Guard::sameCode` compares the tokens of PHP, and only blanks, comments, a last comma, the order of
imports and `?->` to `->` may differ. After a repair at least as many tests and assertions must run as before, and no more may be skipped;
when the numbers are missing, a person has to look.
What else a repair means is judged by those two sessions.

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
| more than twelve sessions can read (3.6 MB, beside a repair 3.0 MB) | half read is not read |
| a tag that was moved, another repository, no checksum, another package under the name | two installations cannot show it (`Locks::origins`) |
| hidden code, or an ability the package never had | the scanner (`PackageScan.php`) |

For `develop` two of these are no reason to wait: what is compiled and what is too much is written down instead
([below](#what-develop-takes-over-unread)).

The scanner only adds reasons to stop and hints for the reader. It never says that something is harmless.

**Tools for checks and tests** (`require-dev`, `devDependencies`) never get into a release. They are shown last, in at most two more sessions;
what does not fit, and what is compiled, is named in the pull request. That means: a malicious tool could make a red CI green. It could not
bring anything into a release that was not read, and its own patches are checked like those of a stranger.

A person finds all changes as one text, `changes.txt`, in the artifact *sources-main* (or *sources-develop*) of the run.

**How much is read.** Measured with the updates of December 2026:

| Update | Changes in a release | Sessions | Result |
| --- | --- | --- | --- |
| 0.65.5 → 0.65.6, two packages | 0.1 MB | 1 | goes on |
| 0.65.3 → 0.65.4, a security night | 0.6 MB | 2 | goes on |
| 0.65.2 → 0.65.3, a week of Laravel | 2.9 MB | 9 | goes on |
| 0.65.4 → 0.65.5, eleven days with Filament and Vite | 12.7 MB | – | `main`: waits, too much and compiled code |
| the same for `develop`, with a repair | 12.7 MB | 12 | goes on, eight packages are written down as unread |

### What develop takes over unread

`develop` takes green updates also when something in them could not be read (`DEVELOP_MAY_STAY_UNREAD=yes` in `lib.sh`; with `no` they wait).
Compiled files stay unread, and when there is too much text the largest packages as well; everything else is read as always. A finding of the
scanner or of a session stops `develop` like `main`. What stayed unread stands in `tests/ci/unread.json`, which the automation keeps by itself:

```json
{ "vendor/filament/forms": { "from": "5.12.4", "to": "5.12.7", "why": "too much text for the sessions", "open": "all" } }
```

`from` is the last version somebody has read, `to` the one `develop` has now, also when newer ones came later. `open` is only for the review of
that night. So **`dev-develop` can hold code nobody has read**: it belongs on test installations. A release cannot: while the file
has an entry, *Release packages* refuses the tag, the CI builds no image of `main` or of a tag, and the nightly run releases nothing from `main`.

### A release from develop

Before a release `0.X.0` from `develop` somebody reads what is in the list:

1. Start the branch of the release from `develop`. In it, on Linux with sudo, PHP, Composer, Node and `gh`, run
   `git fetch origin && tests/ci/dependencies/unread.sh /tmp/unread`. It installs the packages of `main` and of the branch without running any of
   their code, writes for every entry what is different (`/tmp/unread/unread/<package>.txt`), and says how much that is.
2. **Text:** read these files. An assistant can help with `prompts/review-system.md` and `prompts/review-task.md` as its instructions, in several
   sessions for a large package; the decision is yours. Compare a built file (`dist/`) with its source when both changed.
3. **Compiled files:** nobody can read them, so ask where they come from. `npm ci --ignore-scripts && npm audit signatures` has to confirm the
   signature of the registry, and for a package like *rolldown* the attestation that its own repository has built it. If you cannot tell, go back to
   the version before, or do not release.
4. Take out the entries you have read (`{}` when none is left), and commit that with a sentence about who has read what. Then go on as in
   [Versioning](versioning.md#releases).

In the next night the automation brings `main` back to `develop` and takes the same entries out there. What `develop` has got in another version by
then stays in the list.

## What protects the way to a release

| Rule | Where |
| --- | --- |
| Code of packages never runs in a run of `main`: it has runs of its own without keys, whose caches and artifacts nobody trusts. | *Dependency quality*, *Test package of develop* |
| The scripts and prompts come from `main`, never from the code that is updated. | every checkout of the workflows |
| Jobs with a key never run code of a package. Claude can only sign in for itself, the GitHub App works without Claude. | `DependencyWorkflowTest` |
| No key of Claude is stored anywhere. GitHub gives the job a signed pass, and Anthropic a token for it that ends after ten minutes at most. | [Signing in to Claude](#signing-in-to-claude), `session.sh` |
| Claude has no tool that runs a program or opens an address, and its job reaches only a few hosts. | `prompts/*-args.txt`, `harden-runner` |
| Before Claude gets its key, the job tries three other addresses. When one answers, the lock of the network has failed, and Claude does not start. | `session.sh` |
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
optional package was left out or added, or because another version of Composer or npm unpacks something in another way. Left out are the lists
Composer and npm write about the whole project; what they say of the packages comes from the lock files. Only merges of the automation itself
count, and only while the lock files are the same: when somebody has changed them by hand, nothing is compared; the image then
still depends on the versions behind `composer:2` and `node:24`.

When a build stops with *is not what was read*, install the lock files with `tests/ci/load.sh release` and compare. A new version of Composer that
writes its own files (`vendor/composer/*.php`, `vendor/autoload.php`) in another way is harmless: merge any update of the lock files by hand, which ends
the comparison until the automation writes a new line. A difference in a package is a reason to worry.

**Code that sleeps.** Shown is what changes, with ten lines around it, three when there is much. Code that was in Kasmin before the automation
began, or that a person let through, is not read again when a later version wakes it up.

**What remains:** `develop` may hold code nobody has read, until a release. And a malicious version that is older than three days, passes all tests and looks harmless to scanner and review would be
released. The pull request and the message list what nobody read completely. And no search finds a key that is described in words ("s as in
sugar"), in Base32 or in an encoding made up for the purpose. Against that helps only that Claude gets to see none: it starts with an empty home
folder and nothing of the environment but how to sign in, and it has no tool that reads the environment or a file outside its folders. That is a
promise of Claude Code, not of the operating system. `attack/signin.sh` tries it out. If a token got out all the same, it would end after minutes,
and could only ask Claude something at the cost of this workspace.

### Signing in to Claude

The Claude API is used with *Workload Identity Federation*, so there is no secret to steal, to renew or to forget:

1. The job asks GitHub for a pass (`id-token: write`). It is signed, valid for five minutes, and says: repository, environment `claude`, branch `main`.
2. A rule in the Claude Console accepts exactly this and gives a token for it. It lasts ten minutes, may only ask Claude (`workspace:inference`), and
   only in the workspace of the automation, which has a limit of cost.
3. Sessions can take longer. Every pass works once, so `session.sh` gets a new one every minute, and Claude Code takes it when its token ends.

The rule speaks of the branch the workflow **starts** from. Every night starts on `main` and takes care of `main` and of `develop`; a run that starts on
`develop` would use scripts and prompts nobody has released, and gets no token.

## Switching it on and off

| Repository variable `KASMIN_DEPENDENCY_AUTOMATION` | What happens |
| --- | --- |
| missing, or `manual` | nothing by itself. *Actions → Dependency updates → Run workflow* is a trial, with *publish* ticked it is real |
| `trial` | every night a trial |
| `on` | every night, releases and merges |
| `off` | nothing, not even by hand |

A **trial** does everything up to the finished pull requests ("Trial, do not merge") and merges nothing. It is public, runs the CI, writes issues
and costs credit of the Claude API. The pull requests of a run are closed by the next one; after the last trial close them by hand.

A night without updates opens no pull request and starts no Claude, so such a trial shows only that the versions are resolved and the report works.
Start the first one when Dependabot has an open pull request whose versions are older than three days.

Two more switches stand in `tests/ci/dependencies/lib.sh`: `REPAIRED_MAIN_WAITS` ([Repair](#repair)) and `DEVELOP_MAY_STAY_UNREAD`
([What develop takes over unread](#what-develop-takes-over-unread)).

## Setting it up

1. **GitHub App** of the organisation, installed only in this repository, without webhook. Repository permissions: *Contents* and *Pull
   requests*, both read and write. It is needed because a pull request made with the token of a workflow starts no CI.
2. **Environment `automation`**, deployment branch `main` only: secret `AUTOMATION_APP_PRIVATE_KEY` (the whole `.pem` file), variable
   `AUTOMATION_APP_ID`.
3. **Claude Console** ([platform.claude.com](https://platform.claude.com)): a workspace of its own with a monthly spend limit. Then *Workload identity →
   Connect workload → GitHub Actions*, *Allowed events*: *Any event*, only this workspace, and under *Advanced options*:

   | Field | Value |
   | --- | --- |
   | Subject pattern | `repo:kasmin-org@359949381/kasmin@1467911038:environment:claude` – with the numbers GitHub puts there (`gh api repos/<owner>/<repo>/actions/oidc/customization/sub`) |
   | Claims | `ref` = `refs/heads/main`, `repository` = `kasmin-org/kasmin` |
   | Audience | `https://api.anthropic.com` |
   | OAuth scope, token lifetime | `workspace:inference`, 10 minutes |

   **Environment `claude`**, deployment branch `main` only, without a secret: variables `ANTHROPIC_FEDERATION_RULE_ID` (`fdrl_…`),
   `ANTHROPIC_SERVICE_ACCOUNT_ID` (`svac_…`), `ANTHROPIC_WORKSPACE_ID` (`wrkspc_…`) and `ANTHROPIC_ORGANIZATION_ID`. They are no secrets.
4. **Rules of `main` and `develop`:** pull requests only, required checks, no required approval (the app cannot approve its own), merge commits
   allowed, no required signatures. Rules for tags `v*`: only the app and the maintainers may create one.
5. **Actions → General:** approval for all external contributors. **Members** of the organisation: only people who may start a release.
6. Optional: variable `KASMIN_MAINTAINER`, the account the issues are assigned to.

The environment `automation` holds the only secret, so a workflow on another branch cannot read it. The callers hand on its name, never "all secrets".

**What it costs** stands at the end of every session in the log (*Session: … USD*), and in the Claude Console under *Cost*. A session ends by itself at the
limit in `prompts/*-args.txt` (`--max-budget-usd`), which is looked at after every step, so it can be passed a little. These limits are for accidents: all sessions of a
night together could cost more than the workspace may, and then the limit of the workspace ends them. An update whose session ended that way is read again the next night. When the credit is used up, the updates wait and a maintainer gets a message.

**The first time.** The automation never brings changes in `.github/` from `main` to `develop`, so merge `main` into `develop` by hand once.
Expect conflicts in `dependabot.yml`, `ci.yml`, `release.yml`, `CHANGELOG.md`, `Dockerfile`, `composer.lock` and the pages about CI and signing.
In `release.yml` keep the triggers of `develop`: if both sides started for a push to `develop`, two workflows would publish `dev-develop`. In
`package.json` keep vite and its plugins under `dependencies`: until then everything counts as part of the build. Resolve the lock files with
`composer update --lock` and `npm install --package-lock-only`, never by hand. The workflows only `develop` has (`clean-images.yml`, `nightly.yml`) need
the line `cache-mode: none` below `permissions`, like all others: `DependencyWorkflowTest` looks at every workflow, and the CI stays red without it.

After a release *Update develop after a release* moves `develop` forward when it has nothing of its own; with `on` it leaves the merge to the
automation. *Deploy demo instances* follows every release, also an automatic one.

## Messages

GitHub notifies the maintainer through an assigned issue. *Dependency updates need a maintainer* has always the text of the last night, gets a
comment when something is different, and is closed by itself. What a session has found stays in such a comment. *Kasmin X.Y.Z is released* is closed at once. *Dependency automation is halted* is
closed only by you.

| Message | Meaning | What to do |
| --- | --- | --- |
| something needs an explanation | the scanner or a session found something, or a text tried to instruct Claude | read the named place in `changes.txt`; harmless: merge and tag yourself, otherwise report the package. The same update is not read again, only by a trial |
| somebody has to read the packages | too much or compiled (for `main`), no pull request of Dependabot, or no answer of Claude | read it, or wait for the next night when the reason says so |
| needs a decision | a conflict with `develop`, no fitting versions, an advisory without a fix | as the reason says; `config.audit.ignore` for an advisory that does not concern Kasmin |
| Anthropic refused the sign-in | the rule in the Claude Console and what GitHub says of the job do not fit together | *Workload identity → History* names the field; without an entry there a variable of the environment `claude` is mistyped |
| the credit is used up | no credit, or the spend limit of the workspace | wait for the new month, or raise it in the Claude Console |
| it could not be finished | a script says why: an outage, red checks, a refused repair, an open network | nothing for an outage. Red: repair the pull request, or wait for a newer version. Open network: look at the first step of the review job (`harden-runner`); an address of its list that is gone is enough |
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
| Token of Claude | nothing is stored, and a token ends after ten minutes. To close the way at once: archive the rule in the Claude Console (*Workload identity*) | the next run says that the sign-in was refused; *Cost* shows whether somebody else has used it |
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
both values there every few months from `https://downloads.claude.ai/claude-code-releases/<version>/manifest.json`. The model and its effort stand in
`prompts/*-args.txt`, the model with its full name: a short one like `opus` means what the version of the CLI makes of it. Raise them together with
the CLI, and run the attack tests after each of these changes and after every change of a prompt.

`selftest.sh` plays the way from the candidate to the release with an invented GitHub. `attack/trees.sh` installs hostile packages with the real
Composer and npm and checks that all of it is shown. `attack/run.sh` plays hostile packages, logs and prompts against the real prompts and searches
everything that comes out for decoys. `attack/run.sh signin` signs the real Claude Code in at an invented GitHub and Anthropic; it needs no key. The tests: `php artisan test tests/Unit/Ci`.
