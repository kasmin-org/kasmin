# Signing releases

For maintainers. What administrators see:
[Verify a signature](../installation/technical/signature.md) (packages, set-up script) and
[Verify the image](../installation/technical/signature.md#verify-the-image).

## What is signed

| What | With | Signed |
| --- | --- | --- |
| the package of a stable release `vX.Y.Z` (`kasmin-vX.Y.Z.zip` and its `.sha256`) | [minisign](https://jedisct1.github.io/minisign/) | yes |
| the set-up script and `requirements.json` of that release | minisign | yes |
| a pre-release (`vX.Y.Z-rc.1`), the package of demo-dev, the hand-built test package `dev-develop` | – | no |
| a Docker image published from `main`, `develop` or a release tag | [cosign](https://docs.sigstore.dev/cosign/) | yes |
| the Docker image of a pull request | – | no |

A checksum only finds a damaged download: whoever can replace the package can replace the checksum next to it. The
signature needs the secret key, which only the release workflow can use; the public key is part of the installed code.
The self-update never offers an unsigned package; the set-up script installs one only with `--allow-unsigned`.

## How the release workflow protects the key

Keep these properties when you change `release.yml`; `ReleaseSignatureTest` checks them.

- **Two jobs.** *package* runs third-party code (Composer, npm, Vite) and has neither the environment `release` nor
  write access. *publish* has both, runs no dependency, and signs.
- **Only a stable tag on `main` is signed.** Which job runs is decided by the ref of the run, never by what *package*
  hands over. *publish* checks again that the tag is on `main`: only code that a pull request to `main` tested gets a
  signature.
- **Nothing from the artifact is trusted.** *publish* removes every `.minisig` the artifact brings, builds the set-up
  script and `requirements.json` from the checkout of the tag, and publishes only the files of a release.
- **Verified before published.** The signatures must verify with the public key in the code; a secret key that does
  not belong to it stops the release.
- **No `${{ … }}` in a `run:` block:** values reach the scripts through `env:` only.

What is signed is the **result of the build**. The signature says that this workflow made the package from this commit of `main`, not that the
packages in it are harmless; those are reviewed before ([Automatic dependency updates](dependency-automation.md#review)). *package* first loads
everything, then runs code of packages (`tests/ci/pack.sh`) in a room of its own (`tests/ci/closed.sh`): no network, no way to write outside
of the checkout and the folder of the package. Such code can change the package it helps to build, and nothing else. When the nightly
automation has made the release, the installation is compared with the one that was read before anything runs (`tests/ci/installation.sh`).

The trusted comment of a signature names the file and the tag (`file:kasmin-v1.2.0.zip tag:v1.2.0`). Kasmin requires
that name, so the package of one version cannot be offered as another.

## One-time set-up (maintainer)

Done on 29 December 2026: version 0.66.0 is the first signed release, key `6B8D7709B3A27C96`. The steps stay here for a new key
([Key rotation](#key-rotation)). Without a key, releases are published unsigned and installations check the checksum only.

1. **Create the key pair** on your own computer – never in a CI job, never on a server:

   ```sh
   minisign -G -p kasmin-release.pub -s kasmin-release.key
   ```

   Give it a password: the backup of the key file is then useless on its own.
2. **Keep a backup** of `kasmin-release.key` in the secrets store of the maintainers, the password separately. Never in
   a repository.
3. **Create the environment** `release` (*Settings → Environments*): *Deployment branches and tags* → *Selected*, only
   the tag pattern `v*`; no required reviewers. Its secrets: `KASMIN_SIGNING_KEY` (the whole content of
   `kasmin-release.key`) and `KASMIN_SIGNING_KEY_PASSWORD`.
4. **Check the secret** before the public key goes into the code: the next stable release is signed. Verify its
   package: `minisign -Vm kasmin-v1.2.0.zip -p kasmin-release.pub`.

5. **Put the public key into the code**, in one commit of the next release:
   - `config/kasmin.php`, `release_keys`: `'<KEY ID>' => '<second line of kasmin-release.pub>'`. The key id is in the
     first line of the `.pub` file.
   - `installer/kasmin-setup.php`: the same entry in `KASMIN_RELEASE_KEYS`, and `KASMIN_SIGNED_SINCE` = the version of
     this release. Older releases have no signature and are installed only after a warning.

   From this release on, installations require the signature.
6. Delete `kasmin-release.key` from your computer.

## Key rotation

Rotate when the secret key may have leaked or a maintainer with access leaves.

1. Create a new key pair and keep its backup.
2. Release A adds the **new** public key next to the old one (both lists accept several keys). It is still signed with
   the old key, so every installation accepts it and learns the new key.
3. Replace both secrets of the environment `release`. Release B is signed with the new key.
4. A later release removes the old public key. An installation that skipped release A updates to A first.

If the old key **leaked**, do steps 2 and 3 in one release and remove the old key at once. Installations that know only
the old key refuse that release and are updated by hand, with a package verified as below. Say so in the release notes
and in a security advisory.

## Verify a package by hand

The public key of the project is the value of `release_keys` in `config/kasmin.php`.

```sh
# with minisign: the package or the set-up script, each with its .minisig next to it
minisign -Vm kasmin-v1.2.0.zip -P RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
minisign -Vm kasmin-setup.php -P RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
# with Kasmin itself (the public keys of the installed version)
php artisan kasmin:release:verify kasmin-v1.2.0.zip [--signature=other.minisig] [--name=kasmin-v1.2.0.zip]
```

minisign prints the trusted comment: it must name the file and the tag you downloaded. `kasmin:release:verify` ends
with code 0 only for a valid signature – so never in a version without a public key.

## Docker images: cosign

The job *Sign the Docker image* of `ci.yml` signs every published image by its digest, except those of pull requests.
The signature is keyless: Sigstore issues a short-lived certificate that names the workflow and the ref. There is no
key to keep or rotate. Only this job has `id-token: write`; it never runs for a pull request and checks out no code.
Keep it that way (`ReleaseSignatureTest`).

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```
