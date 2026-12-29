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
- Pre-releases and development builds are **not signed**. `dev-develop` is a package of `develop` that the maintainers build by hand when they
  want to test an installation; it is never for real use, and the set-up script offers it only in its development mode.
- The documentation in `docs/` belongs to the release it was tagged with.
- A release collects the finished work of `develop`. Only urgent security fixes are released at once, as a PATCH release.

## Branches and the way to a release

```
  develop ──●──●──●──●──●──────────────●──●──►   maintainers push here, contributors open pull requests (CI)
                        │              ▲
                        │ pull request │ fast-forward after the release
                        ▼              │
  main    ──────────────●──────────────┘────►   merge = release, tag v0.66.0 ──► packages, Docker image, demos
```

1. Work is done on `develop`. The CI runs after every push; a red run is repaired first.
2. For a release the last commit on `develop` sets `VERSION` and the date in [CHANGELOG.md](../../CHANGELOG.md)
   (`## [0.66.0] - 2027-01-15`, the entries of `[Unreleased]` move there). Before it, build the postal codes anew: `php tests/ci/build-places.php
   <empty folder>`, then look at the changes in `resources/places` and commit them. Installations do not download those of Germany themselves.
3. Read the packages `develop` has taken over unread and take them out of `tests/ci/unread.json`
   ([A release from develop](dependency-automation.md#a-release-from-develop)): *Release packages* refuses the tag while the file has an entry.
4. The pull request `develop` → `main` runs the full CI. After the merge the maintainer tags the merge commit (`git tag v0.66.0`). *Release
   packages* refuses a stable tag that is not on `main` or does not match `VERSION` and the changelog.
5. The tag builds the package and the Docker image; the demos follow. `develop` is brought up to `main` by itself.

Contributors branch `feature/<topic>` or `issue-<number>-<topic>` from `develop` and open a pull request to `develop`. A branch is deleted
after its merge; `main`, `develop` and `badges` stay. An urgent fix branches `hotfix/<version>` from `main`, and `main` is merged into
`develop` afterwards.

### How long Docker images are kept

| Image | Kept |
|---|---|
| release (`0.66.0`, `0.66`, `latest`) | for good |
| newest of `main` and `develop` | for good |
| one per push to `main` | 180 days |
| one per push to `develop` | 30 days |
| branch of a pull request | until it is merged or closed |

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
