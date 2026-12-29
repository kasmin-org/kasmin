# Verify a signature

Every stable release (`vX.Y.Z`) – package, set-up script and `requirements.json` – is signed with [minisign](https://jedisct1.github.io/minisign/)
(the `….minisig` file next to it), every Docker image from `main`, `develop` or a release tag with [cosign](https://docs.sigstore.dev/cosign/).
Pre-releases, development builds and images of pull requests are not signed. The checksum (SHA-256) finds a damaged download; only the
signature shows that the package comes unchanged from the project. The public key comes with the code of Kasmin (`release_keys` in
`config/kasmin.php`, the same list in the set-up script), not from GitHub. Releases are signed from version 0.66.0 on.

The public key of the project (key ID `6B8D7709B3A27C96`):

```text
RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
```

## Verify a package or the set-up script

Download the file and its `.minisig` from the same release into one folder:

```sh
# or kasmin-setup.php
minisign -Vm kasmin-v1.2.0.zip -P RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
php artisan kasmin:release:verify kasmin-v1.2.0.zip # with the keys of the installed version
```

minisign says *Signature and comment signature verified*; the trusted comment must name the file and tag
(`file:kasmin-v1.2.0.zip tag:v1.2.0`). `kasmin:release:verify` (`--signature=`, `--name=`) ends with code 0 only for a valid signature,
never in a version without a key. The script checks packages with its own key, so verify the script before uploading it if you have a command line.

## What the installer and the update check

First the checksum, then the signature against the keys of the **installed** version, before anything is saved or replaced. The
signature must name file name and version; the signed package of another version is refused. The set-up script installs an unsigned
package only with `--allow-unsigned` (the box *Install a version without a signature anyway*), and only development builds, local
packages (`--source`) and releases from before the signatures – never a stable release without a signature. The check needs the PHP
extension **sodium**; without it nothing can be installed or updated.

The system status shows *Signature of the updates*: *not checked yet* (this version has no key, checksum only), *on* with the key ID, or
red (sodium missing; key invalid – restore the files).

If the update refuses a package, it says *Signature invalid – the package was not installed: …*, changes nothing, writes
`system.update_signature_failed` to the audit log and mails the administrators. Reasons: the signature does not fit the package (changed
after signing), unknown key (update to a version in between first), signature of another package, comment or format changed – then do not
install it and report it to the project (security advisory on GitHub) –, or signature could not be loaded (try again later).

## Verify the image

The signature is bound without a key to the workflow `ci.yml` of the repository and is in the Sigstore transparency log:

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```

For one release use `--certificate-identity https://github.com/kasmin-org/kasmin/.github/workflows/ci.yml@refs/tags/v1.2.0`. A foreign
or changed image fails with `no matching signatures`. Put the verified digest (`ghcr.io/kasmin-org/kasmin@sha256:…`) into `compose.yaml`
([Docker](../docker.md)); the Sigstore Policy Controller and Kyverno take the same identity. How the signatures are made:
[Signing releases](../../development/signing.md).
