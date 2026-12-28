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
| Review | Claude reads the changed source of the packages | the same, without what the release has already |
| Green | merged, tagged as the next patch version, published | merged; `dev-develop` is built anew |

All pull requests of a night go into **one** release. Updates often need each other: one alone stays red because another one closes the
advisory. Nothing happens when there is nothing to update.

Dependabot's pull requests only tell the workflow which packages to update. Their files and texts are not used. Dependabot closes them
itself once the versions are in the branch.

**What waits for a maintainer:** major steps of a package named in `composer.json` or `package.json`, updates of GitHub Actions, a
conflict between `main` and `develop` in the code, changes in `.github/` on `main`, every minor version of Kasmin.

## Young versions wait

A version is used only three days after its publication: malicious versions are usually found within hours. Composer (`cooldown`
policy) and npm (`min-release-age`) enforce it with the publication time of the registry, also for packages that come along.

There is one exception. When a branch has a high or critical advisory, the packages that close an advisory may be younger. This includes
the less severe ones, because the CI is green only without any advisory.

## Repair

1. **Without judgement:** Pint, Rector and the PHPStan baseline (`mechanical.sh`). The baseline may follow a better analysis tool, but the
   number of errors must not grow, and new entries are accepted only when they say that a type is less exact than expected.
2. **Claude**, when something is left. It gets the excerpts of the logs and may edit files, nothing else.

## What protects the way to a release

| Rule | Where |
| --- | --- |
| The scripts come from `main`, never from the code that is updated. | every checkout with `path: automation` |
| Three kinds of jobs never mix: code of packages runs (no secret), Claude works (only its token), the GitHub App writes (runs no code). | `DependencyWorkflowTest` |
| Claude has no tool that runs a program or opens an address, and its job reaches only a few hosts. | `--restricted`, `--tools`, `harden-runner` |
| Every patch is checked like one of a stranger: allowed folders, size, no removed or skipped tests, no access keys. | `Guard.php` |
| A repair never touches workflows, installer, updater, signatures, logins, rights, routes, configuration or migrations. | `Guard.php` |
| The review can only stop. No verdict, or one it does not understand, counts as a stop. | `Verdict.php` |
| Before merging, the release job checks everything again: same commit, green CI, `main` unmoved, next patch version, allowed files. | `release.sh` |

**What remains:** a malicious version that is older than three days, passes all tests and looks harmless to the review would be released.
The review does not read everything either: compiled programs and built JavaScript are only searched for patterns, and of a very large
update it reads the riskiest files first. The pull request and the message list what was not read.

## Switching it on and off

| Repository variable `KASMIN_DEPENDENCY_AUTOMATION` | Effect of the nightly run |
| --- | --- |
| `on` | releases and merges |
| `off` | does nothing |
| anything else, or missing | **trial**: everything up to the finished pull requests (titled "Trial, do not merge"), nothing is merged |

By hand: *Actions → Dependency updates → Run workflow*. It is a trial unless *publish* is ticked. The pull requests of the automation
are closed and made anew in the next run.

## Setting it up

1. **GitHub App** of the organisation, installed only in this repository, without webhook. Repository permissions: *Contents* and *Pull
   requests*, both read and write. It is needed because a pull request made with the token of a workflow starts no CI.
2. **Environment `automation`**, deployment branch `main` only: secret `AUTOMATION_APP_PRIVATE_KEY` (the whole `.pem` file), variable
   `AUTOMATION_APP_ID`.
3. **Environment `claude`**, deployment branch `main` only: secret `CLAUDE_CODE_OAUTH_TOKEN`, made with `claude setup-token`. The runs
   count towards that subscription. The token is valid for a year; replace it every few months.
4. Rules of `main`: pull requests only, required checks, nobody may bypass them. Rules for tags `v*`: only the app and the maintainers may
   create one.
5. *Settings → Actions → General*: "Allow GitHub Actions to create and approve pull requests" is not needed for this.

The environments hold the secrets, so a workflow on another branch cannot read them. The callers still say `secrets: inherit`: without it
GitHub gives the jobs of a called workflow no secrets of an environment. There must be no other secret in the repository or organisation.

## Messages

GitHub notifies the maintainer through an assigned issue:

- **Released:** an issue that is closed at once, with the version, the advisories and the packages.
- **Something needs a person:** one issue, *Dependency updates need a maintainer*. It gets a comment only when the content changes and is
  closed by itself when the trouble is gone.

When Claude cannot be reached, for example because the usage limit is reached, nothing is released and the next night tries again.

## Changing the scripts

`tests/ci/dependencies/` holds the decisions in PHP classes and one shell script per step. `selftest.sh` plays the way from the
candidate to the release with an invented GitHub. The tests: `php artisan test tests/Unit/Ci`.
