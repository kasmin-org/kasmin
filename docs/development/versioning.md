# Versioning

Kasmin follows [Semantic Versioning 2.0.0](https://semver.org): `MAJOR.MINOR.PATCH`.

- **MAJOR** – incompatible changes: removed or changed REST/MCP API behaviour, changed template language syntax,
  configuration that has to be migrated by hand, dropped upgrade path, raised minimum PHP version outside the
  normal support policy.
- **MINOR** – new features that are backwards compatible, including new database migrations (upgrades are
  automatic), new settings with defaults, new API endpoints, adding support for a new PHP version.
- **PATCH** – bug fixes and security fixes without new features.

Before 1.0.0 (`0.y.z`), MINOR releases may contain breaking changes; they are listed in the changelog.

## Releases

- Releases are tagged on `main` as `vMAJOR.MINOR.PATCH`. Every release has release notes taken from
  [CHANGELOG.md](../../CHANGELOG.md) ([Keep a Changelog](https://keepachangelog.com) format).
- Each tag produces a Docker image (`MAJOR.MINOR.PATCH`, `MAJOR.MINOR`, `latest` for the newest release, and `MAJOR`
  from 1.0 – a tag `0` would mean nothing before 1.0) and an installable ZIP with checksum. The ZIP and the set-up script
  of a stable release are signed with minisign, the image with cosign ([Signing releases](signing.md)).
- Every push to `develop` produces the installable **development release** `dev-develop` (a pre-release that is
  replaced on every push; the installer offers it in *development mode*). No other branch gets a package. Development
  releases and pre-releases are **not signed** (since 0.65): the set-up script installs them only with `--allow-unsigned`.
- The documentation in `docs/` belongs to the release it was tagged with.
- Small releases with one topic: every new feature is a MINOR release, fixes are PATCH releases.

## Branches and the way to a release

Kasmin has two branches that live for ever: `main` (the releases) and `develop` (contributions, later the development
releases). How a change reaches a release depends on the phase of the project.

### Until 1.0: the maintainers release from `main`

```
  main ──┬───────────────────────────●──────────── tag v0.47.0 ──► packages, Docker image, demos
         │                           ▲ merge (CI of the pull request was the test)
         └── feature/0.47-topic ─ … ─● last commit "Release 0.47.0": VERSION, CHANGELOG date
                                      pull request to main: CI (all jobs, small matrix)

  develop ◄── fast-forward to v0.47.0 (automatic, "Update develop after a release")
     ▲
     └── pull requests of contributors (CI, small matrix); a maintainer brings them to main
```

1. A maintainer branches `feature/<topic>` (or `hotfix/<version>`) from `main` and opens a pull request to `main`.
   The CI of the pull request is the test of the release. When the release brings `develop` along, first read the
   packages `develop` has taken over unread and take them out of `tests/ci/unread.json`
   ([A release from develop](dependency-automation.md#a-release-from-develop)): *Release packages* refuses the tag while
   the file has an entry.
2. The last commit on the branch, before the merge, sets `VERSION` (e.g. `0.47.0`) and the date of the release in
   `CHANGELOG.md` (`## [0.47.0] - 2027-01-15`, the entries of `[Unreleased]` move there). So the merge commit on `main`
   carries both. Because it changes `VERSION`, the release pull request always gets the full CI run, never the fast
   path for changes of documentation only ([ci.md](ci.md#fast-path-only-documentation-changed)).
3. After the merge the maintainer tags the merge commit: `git tag v0.47.0 && git push origin v0.47.0`. *Release
   packages* refuses a stable tag that is not on `main` or whose `VERSION` or changelog section does not match it (the
   tag then builds no package; delete it, fix the cause and tag again).
4. The tag builds the package and the Docker image; the demos follow the release.
5. **`develop` follows by itself:** if `develop` has no commits of its own (it is an ancestor of the tag), it is
   fast-forwarded to the tag; otherwise the workflow opens a pull request `main` → `develop` for a maintainer. `develop`
   therefore carries the same `VERSION` as `main` in this phase (no `-dev` suffix).

Contributors still open their pull requests to `develop` (see [CONTRIBUTING.md](../../CONTRIBUTING.md)). A maintainer
brings an accepted contribution to `main` with the next release through a pull request `develop` → `main`, merged with a
merge commit: after that release `develop` is again an ancestor of `main` and is fast-forwarded. Commits that are
squashed or cherry-picked into a release branch get new hashes, so `develop` stays apart from `main`; then every release
ends in a pull request `main` → `develop` until `develop` is merged into `main` once.

### From 1.0: feature → `develop` → development releases → `main`

From 1.0 a change takes the slower, safer way: feature branch → pull request to `develop` → the installable development
release `dev-develop` is tested in real installations → the packages in `tests/ci/unread.json` are read
([how](dependency-automation.md#a-release-from-develop)) → a release pull request `develop` → `main` → tag. `develop` then
carries the next version with a `-dev` suffix again. The workflows already support this way (CI on `develop`,
development release of `develop`); what changes at 1.0 is the target of the maintainers' pull requests and of
Dependabot (`.github/dependabot.yml`), and the version on `develop` after a release.

## Database

Migrations only go forward. The application refuses to run if the database schema is newer than the code, to
prevent accidental downgrades.

## Minimum PHP version

Kasmin supports the PHP versions that php.net still supports **and** that all dependencies support. The minimum
PHP version **may be raised in any MINOR release** when the code or its dependencies need it – also before php.net
ends the support of the older version (for example because the locked dependencies require it). Such a change is
always stated clearly:

- in the changelog as **"Breaking: requires PHP x.y or newer"**,
- in the release notes and the README,
- by the installer and the self-updater, which check the requirements of the target version before anything is
  changed and refuse the update with an explanation if the server does not meet them.

Administrators are warned in advance: when the installed PHP version is the lowest one still supported, the
system shows a notification with its end-of-support date.
