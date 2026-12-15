# Contributing to Kasmin

Thank you for helping! Kasmin is free software under the AGPL-3.0.

Please read the [development guidelines](docs/development/guidelines.md) (German:
[docs/de/development/guidelines.md](docs/de/development/guidelines.md)) first: principles, standards, code structure,
database, security, tests, branches and releases.
For changes to the user interface, also follow the [user interface guidelines](docs/development/ui-guidelines.md)
(German: [docs/de/development/ui-guidelines.md](docs/de/development/ui-guidelines.md)) and their checklist.

## Language

Issues and pull requests are welcome in **German or English**.

## AI-assisted contributions

Issues and pull requests written with the help of AI are **welcome and allowed**. Please disclose it: a commit an AI
helped write names it in a `Co-Authored-By` trailer, and the pull request description names the tool used. They are
reviewed exactly like any other contribution, and you remain responsible for what you submit. Kasmin itself is
developed with heavy use of AI (see the README).

## How we review

- Every pull request is **read and reviewed before any of its code is run**. For first-time and external
  contributors, CI workflows start only after a maintainer has approved them.
- Changes to `.github/workflows/`, `Dockerfile`, `composer.json`/`composer.lock`, `package*.json`, install scripts
  or the installer get an extra security review.
- Security problems: please do **not** open a public issue – see [SECURITY.md](SECURITY.md).

## Branches and pull requests

- Branch from `develop`: `feature/<topic>` or `issue-<number>-<topic>`. Pull requests go to `develop`.
- Until 1.0 the maintainers release from `main` (their own pull requests go to `main` and are tagged after the merge);
  a maintainer brings accepted contributions from `develop` into the next release, and `develop` is updated after every
  release. From 1.0 every change goes through `develop` and its development releases before a release to `main`. Details:
  [docs/development/versioning.md](docs/development/versioning.md).
- Give the pull request a clear title and describe **what** changes, **why**, and **how you tested** it; add
  screenshots (phone and desktop) for UI changes and link the issue.
- Update the documentation in `docs/`, the `CHANGELOG.md` (section "Unreleased") and translations (German and
  English) in the same pull request.
- The CI runs for the pull request, not for pushes to your branch: open a pull request (a draft is enough) to get it.
  Pull requests are tested with PHP 8.3 and 8.5 (the oldest supported version and the one of the Docker image; MariaDB
  and MySQL); `develop` and the weekly run test every supported version and the experimental PHP 8.6
  ([docs/development/ci.md](docs/development/ci.md)).
- A pull request that changes only documentation (Markdown under `docs/` and at the root, images of the docs, issue and
  pull request templates) skips the tests and gets a documentation check of about a minute instead: Markdown lint,
  relative links and anchors, the German counterpart of every page in `docs/admin`. Run it before pushing:
  `npx markdownlint-cli2@0.24.1` and `php tests/ci/check-docs.php`
  ([fast path](docs/development/ci.md#fast-path-only-documentation-changed)).

## Product rules

- Kasmin is generic: no organisation-specific names, prices or texts in code or docs – use configuration and demo
  data.
- Use "legal guardians" (German: "Erziehungsberechtigte"), never "parents"; prefer gender-neutral wording.
- Every page must work on phones and desktops.

## Development setup

See [docs/development/setup.md](docs/development/setup.md). Before pushing, run the tests, the code style check and
static analysis as described there.

## Versioning

Kasmin follows Semantic Versioning, see [docs/development/versioning.md](docs/development/versioning.md).
