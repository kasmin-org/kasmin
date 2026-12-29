# Signing releases

Every **stable** release package (the ZIP that the set-up script and the self-update install, `vX.Y.Z` on `main`) and, since
0.65, the set-up script of that release are signed with [minisign](https://jedisct1.github.io/minisign/) (Ed25519); the
development release `dev-develop` and pre-releases (`vX.Y.Z-rc.1`) are not (97B, below). Every Docker image published from
`main`, `develop` or a release tag is signed with [cosign](https://docs.sigstore.dev/cosign/) (keyless, Sigstore). This page is for the maintainers: what is
signed where, the one-time set-up, key rotation, and how to verify by hand. What administrators see: [Upgrading →
Signature of the packages](../admin/upgrading.md#signature-of-the-packages) and
[Docker → Verify the image](../admin/docker.md#verify-the-image).

## Why a signature and not only the checksum

The SHA-256 checksum (`<zip>.sha256`, mandatory since 0.46.2) lies in the same GitHub release as the package. It finds a
damaged download, but whoever can replace the package (a stolen GitHub token, a compromised account, a mistake in a
workflow) can replace the checksum as well. A signature needs the secret key, which only the release workflow can use; the
public key is part of the code that is already installed. So an installation accepts only a package that the release workflow
of this repository signed:

```text
release workflow (environment "release")          installation (self-update, set-up script)
------------------------------------------        -------------------------------------------
build kasmin-v1.2.0.zip                            download kasmin-v1.2.0.zip
sha256sum      -> kasmin-v1.2.0.zip.sha256         download .sha256   -> checksum must match
minisign -S    -> kasmin-v1.2.0.zip.minisig        download .minisig  -> signature must verify with
   (secret key KASMIN_SIGNING_KEY)                     a public key of the installed version
verify (public key of the code)                        and name "file:kasmin-v1.2.0.zip"
gh release create (zip, .sha256, .minisig, ...)    only then: backup, replace the files
```

## Two jobs

The workflow builds in the job *package*: Composer, npm, Vite and `php artisan` run third-party code there. That job has
neither the environment *release* nor write access, so no dependency can read the secret key – not even by planting
something for a later step (`$GITHUB_ENV`, `$GITHUB_PATH`). It hands the files over as an artifact to the job *publish*,
which alone has the environment and `contents: write`, runs no dependency of Kasmin, signs, verifies with the public key of
the code (`ks_minisign_verify()` of the set-up script, without the secret) and publishes.

What is signed is the **result of the build**. The signature says that this workflow made the package from this commit of `main`, not that the
packages in it are harmless; those are reviewed before ([Automatic dependency updates](dependency-automation.md#review)). *package* first loads
everything, then runs code of packages (`tests/ci/pack.sh`) in a room of its own (`tests/ci/closed.sh`): no network, no way to write outside
of the checkout and the folder of the package. Such code can change the package it helps to build, and nothing else. When the nightly
automation has made the release, the installation is compared with the one that was read before anything runs (`tests/ci/installation.sh`).

The job *publish* trusts nothing from *package* that it can check itself. Its first step compares the name of the release that
*package* hands over with the ref of the run (`v1.2.0` for the tag `v1.2.0`, nothing else) and checks that the version and the
pre-release flag belong to it; only then the artifact is downloaded. The outputs reach the scripts of all jobs through `env:`
only – no `${{ … }}` is pasted into a `run:` block, so no value can become a command. The release gets only the files of a
release (`kasmin-<tag>.zip`, its `.sha256`, both `.minisig`, the set-up script with its `.minisig`, `requirements.json`,
`openapi.json`), not whatever else the artifact holds. `ReleaseSignatureTest` runs that first step with good and bad values.

## Only stable releases are signed (97B, since 0.65)

Until 0.64 the development release `dev-develop` and pre-releases (`v1.3.0-rc.1`, from any branch, without the check "on
`main`") were signed with the same key as the releases. Whoever could push to `develop` or set a tag `v*` thus got validly
signed packages of code that no pull request to `main` had tested (the name in the trusted comment kept them from passing as a
stable version, but they were still "signed by Kasmin"). Since 0.65:

```text
ref of the run                         job                 environment "release"   signed   set-up script installs it
-------------------------------------  ------------------  ----------------------  -------  ----------------------------
tag v1.2.0 (stable, must be on main)   publish             yes (no approval click)  yes      yes
tag v1.3.0-rc.1 (pre-release)          publish-unsigned    no                       no       only --source + --allow-unsigned
push to develop (dev-develop)          publish-unsigned    no                       no       only with --allow-unsigned
```

- Which job runs is decided by the **ref of the run** (`refs/tags/v…` without `-`), never by what the job *package* hands over.
  The job *publish* checks once more that the tag is on `main` (the job *package* checks it as well) before it touches the key.
- The job *publish* first removes every `.minisig` the artifact brings (review before 0.65): signatures come only from its own
  signing step. Before, a release without the secret and without a public key in the code would have published a signature
  that the job *package* – the one that runs third-party code – put into the artifact.
- **No approval click:** the environment *release* has no required reviewers; a stable tag is signed as soon as it is pushed.
  The protection is that only the merge commit of a pull request on `main` qualifies (`main` requires the pull request and its
  checks).
- The job *publish-unsigned* has `contents: write` (it publishes and moves the tag `dev-develop`) but neither the environment nor
  a secret, runs no dependency and publishes no `.minisig` – one in the artifact is ignored. Its release notes say that the
  package is not signed.
- The **set-up script** installs a development build only with `--allow-unsigned` (in the browser: the box *Install a version
  without a signature anyway*), after a warning – `ks_unsigned_allowed()` / `ks_never_signed()`. Pre-releases are not in its
  list (only tags `vX.Y.Z`, also when the pre-release flag of GitHub is missing – review before 0.65); a downloaded one is a
  local package (`--source`, `--allow-unsigned`). A stable
  release from `KASMIN_SIGNED_SINCE` on without a signature is still never installed. The **self-update** never offers
  development builds or pre-releases, so nothing changes there.
- **Environment rule:** *Deployment branches and tags* of *release* should allow only the tag pattern `v*` (since 0.65 no job
  for `develop` uses the environment; remove the branch `develop` from the list).

## The set-up script is signed too (101B, since 0.65)

The set-up script is the anchor of trust of a new installation: it holds the public key it checks the package with. Until 0.64
it came only from the repository or the website – whoever could change the website could hand out a script with a key of their
own. Since 0.65 the job *publish* attaches `kasmin-setup.php` of the tag (from the checkout of the tag, never from the artifact
of the job *package*) and its signature `kasmin-setup.php.minisig` (trusted comment `file:kasmin-setup.php tag:v1.2.0`) to every
stable release, and verifies it like the package before anything is published. Administrators can check the script before they
upload it ([Installation → Check the set-up script](../admin/installation.md#check-the-set-up-script-optional)):

```sh
minisign -Vm kasmin-setup.php -P <public key of the project>
```

The public key is the second line of `kasmin-release.pub` – the value of `release_keys` in `config/kasmin.php` and of
`KASMIN_RELEASE_KEYS` in the set-up script of the repository (both empty until the one-time set-up below). minisign prints the
trusted comment; it must say `file:kasmin-setup.php` and the tag of the release you downloaded.

## The format

minisign writes two lines of comments and two of base64. Kasmin verifies them with ext-sodium only – no library, no
`minisign` binary on the server (`App\Support\System\ReleaseSignature`, and the same code as `ks_minisign_verify()` in
`installer/kasmin-setup.php`, which has to stand alone):

```text
untrusted comment: signature from minisign secret key
base64( "ED" | key id (8 bytes) | Ed25519 signature of BLAKE2b-512(file) (64 bytes) )
trusted comment: timestamp:1767711627 file:kasmin-v1.2.0.zip tag:v1.2.0
base64( Ed25519 signature of (signature | trusted comment) (64 bytes) )
```

- `ED` (the default of minisign since 0.10) signs the BLAKE2b-512 hash of the file; the legacy `Ed` signs the file itself.
  Both are accepted. The hash is computed in pieces of 1 MB: the package is larger than the memory PHP may use.
- The global signature in the last line covers the trusted comment. The release workflow writes `file:<name of the zip>`
  into it, and the self-update and the set-up script require that name – the signed package of version 1.1.0 cannot be
  offered as 1.2.0. The default comment of minisign (`timestamp:… file:… hashed`, with tabs) works as well.
- The key id is printed by minisign as a little-endian 64-bit number in hexadecimal (`E7620F1842B4E81F`); Kasmin shows and
  stores it the same way.

## The transition

| Public key in the code | Self-update | Set-up script | System status |
| --- | --- | --- | --- |
| none (until the one-time set-up) | checksum only, as before | checksum only, as before | *Signature of updates: not checked yet* (info) |
| set | checksum **and** signature; a release without `.minisig` is not offered (precheck), a bad signature is refused and recorded in the audit log (`system.update_signature_failed`) | checksum **and** signature; a release older than `KASMIN_SIGNED_SINCE` only after a warning (`--allow-unsigned`, the box in the form); a local package (`--source`) only with `--allow-unsigned` | *on* (green, with the key id); red when ext-sodium is missing or the key in the code is broken |

The self-update only goes forward, and the first version with a public key is signed itself – so from then on every update
target has a signature. ext-sodium is part of every PHP since 7.2; some hosters switch it off. It stays a *recommended*
extension; once a public key is set, the precheck of the update needs it, and the set-up script lists it as a requirement.

## One-time set-up (maintainer)

Nothing is signed until these steps are done; the release workflow warns (`The secret KASMIN_SIGNING_KEY is missing`) and
publishes the package without a signature, which is fine while the code has no public key.

1. **Create the key pair** on your own computer (minisign 0.11 or newer: `apt install minisign`, `brew install minisign`, or
   the release of [jedisct1/minisign](https://github.com/jedisct1/minisign/releases)). Never in a CI job, never on a server:

   ```sh
   minisign -G -p kasmin-release.pub -s kasmin-release.key
   ```

   minisign asks for a password and encrypts the secret key with it (scrypt). We recommend a password: the backup copy of the
   key file is then useless on its own. (`minisign -G -W` creates a key without a password – then leave the secret
   `KASMIN_SIGNING_KEY_PASSWORD` out.)
2. **Keep a backup** of `kasmin-release.key` in the private secrets store of the maintainers (never in a repository), and the
   password separately (a password manager). Lose both and you need a new key (rotation, below) – nothing else breaks.
3. **Create the GitHub environment** *release* (*Settings → Environments → New environment*):
   - *Deployment branches and tags*: **Selected branches and tags**, add the tag pattern `v*` (since 0.65 only stable release
     tags use the environment, 97B). No required reviewers: every stable release is signed without waiting.
   - *Environment secrets*: `KASMIN_SIGNING_KEY` = the whole content of `kasmin-release.key` (both lines),
     `KASMIN_SIGNING_KEY_PASSWORD` = its password.
4. **Check the secret** before the public key goes into the code: the next stable release is signed (its job *publish* says
   *No public key in the code yet: nothing to verify*). Verify its package and its set-up script locally:

   ```sh
   minisign -Vm kasmin-v1.2.0.zip -p kasmin-release.pub
   minisign -Vm kasmin-setup.php -p kasmin-release.pub
   ```

   (Until 0.64 a manual run on `develop` did this with `dev-develop`; since 0.65 development builds are not signed.)

5. **Put the public key into the code** in one pull request (to `main` before 1.0), on the branch of the next release:
   - `config/kasmin.php`, `release_keys`: `'<KEY ID>' => '<second line of kasmin-release.pub>'`. The key id is the one
     minisign prints (`minisign -V` and the first line of the `.pub` file: `untrusted comment: minisign public key
     E7620F1842B4E81F`).
   - `installer/kasmin-setup.php`: the same entry in `KASMIN_RELEASE_KEYS`, and `KASMIN_SIGNED_SINCE` = the version of this
     release (e.g. `'0.53.0'`): releases before it have no signature and are installed only after the warning.
   - `ReleaseSignatureTest` checks that both lists are equal, that every key id belongs to its key and that
     `KASMIN_SIGNED_SINCE` is set together with the first key.

   The release workflow of this release signs its package, and the next step checks the signature with the new public key
   (`ks_minisign_verify()` of the set-up script) – a secret that does not belong to it stops the release before anything is
   published. Publish the new `installer/kasmin-setup.php` on the website as well (it is the download the installation guide
   links to).
6. Delete `kasmin-release.key` from your computer once the backup and the secret are in place.

## Key rotation

Rotate when the secret key may have leaked, when a maintainer with access leaves, or simply every few years.

1. Create a new key pair (step 1 above) and keep its backup.
2. Release A: add the **new** public key next to the old one in `config/kasmin.php` and `KASMIN_RELEASE_KEYS` (both lists
   accept several keys). Release A is still signed with the old key – every installation accepts it and from then on knows
   the new key.
3. Replace `KASMIN_SIGNING_KEY` (and its password) in the environment *release* with the new key. Release B is signed with
   the new key.
4. A later release removes the old public key. Installations that skipped release A cannot verify B: they update to A first
   (the self-update offers every newer version), or install B with the set-up script.

If the old key **leaked**, do steps 2 and 3 in one release (add the new key, remove the old one, sign with the new one):
installations that still have only the old key then refuse the new release and must be updated by hand with a package
checked as described below. Say so in the release notes and in a security advisory.

## Verify a package by hand

```sh
# with minisign, against the public key of the code (the second line of the .pub file)
minisign -Vm kasmin-v1.2.0.zip -P RWQf6LRCGA9i53mlYecO4IzT51TGPpvWucNSCh1CBM0QTaLn73Y7GFO3
# with Kasmin itself (the public keys of the installed version)
php artisan kasmin:release:verify kasmin-v1.2.0.zip [--signature=other.minisig] [--name=kasmin-v1.2.0.zip]
```

`kasmin:release:verify` ends with code 0 only for a valid signature – also code 1 in a version without a public key, where
nothing can be verified.

(The key above is an example – the key of the libsodium releases, not the one of Kasmin.)

## Docker images: cosign

The job *Sign the Docker image* (`docker-sign`) of `ci.yml` signs every image that the job *Docker image* publishes from
`main`, `develop` or a release tag (also in the weekly and the manual run), by its digest:
`cosign sign --yes ghcr.io/kasmin-org/kasmin@sha256:…`. The signature is **keyless**: cosign asks Sigstore's certificate
authority (Fulcio) for a short-lived certificate for the OIDC token of the job (`permissions: id-token: write`), so the
certificate names the workflow and the ref it ran for, and records the signature in the public transparency log (Rekor). There
is no key to keep or rotate. Images of pull requests are not signed.

**A job of its own (98B, since 0.65).** Until 0.64 the job *Docker image* had `id-token: write` itself – also when it ran for a
pull request from a branch of the repository (the signing step was skipped there, but the token could be requested by any step
of the job, e.g. by code of the build). Now only `docker-sign` has `id-token: write`. It runs after the build, only when the
image was published and never for a pull request (its condition is checked before the job gets a token); it checks out no
code, logs in to the registry, checks that the digest handed over looks like one (`sha256:` and 64 hexadecimal characters) and
signs it. `ReleaseSignatureTest` makes sure that no other job of `ci.yml` has the permission or calls cosign.

Verify an image (the command of [Docker → Verify the image](../admin/docker.md#verify-the-image)):

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```

For one release, pin the identity to its tag: `--certificate-identity
https://github.com/kasmin-org/kasmin/.github/workflows/ci.yml@refs/tags/v1.2.0`.

## Tests

- `tests/Feature/System/ReleaseSignatureTest.php` – both formats (`ED`, `Ed`), a changed package, a changed trusted comment,
  the signature of another file, an unknown key, another key behind a known key id, broken keys, rotation, the command, and
  that Kasmin and the set-up script know the same keys; the workflows: the key only in the job *publish*, only for stable tags
  (97B), the set-up script signed and verified (101B), `id-token: write` only in `docker-sign`, never for pull requests (98B).
- `tests/Feature/System/SignedUpdateTest.php` – the self-update with and without a public key, and that only one update runs
  at a time, each with its package in a folder of its own (the file that was verified is the file that is unpacked).
- `tests/Feature/Install/SetupScriptTest.php` – the same checks in the set-up script (also the name of a local package), and
  the script with a public key (a copy with the constants set, run in a process of its own).

All key pairs of the tests are created at run time with ext-sodium (`Tests\Support\Minisign`) and exist only in memory. No
secret key is ever part of the repository.
