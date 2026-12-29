# Signatur prüfen

Jedes stabile Release (`vX.Y.Z`) – Paket, Setup-Skript und `requirements.json` – ist mit [minisign](https://jedisct1.github.io/minisign/)
signiert (Datei `….minisig` daneben), jedes Docker-Image aus `main`, `develop` oder einem Release-Tag mit
[cosign](https://docs.sigstore.dev/cosign/). Vorabversionen, Entwicklungs-Builds und Images von Pull Requests sind nicht signiert.
Die Prüfsumme (SHA-256) findet einen beschädigten Download; nur die Signatur zeigt, dass das Paket unverändert vom Projekt kommt. Den
öffentlichen Schlüssel liefert der Code von Kasmin mit (`release_keys` in `config/kasmin.php`, dieselbe Liste im Setup-Skript), nicht
GitHub. Signiert sind die Releases ab Version 0.66.0.

Der öffentliche Schlüssel des Projekts (Schlüssel-ID `6B8D7709B3A27C96`):

```text
RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
```

## Ein Paket oder das Setup-Skript prüfen

Laden Sie die Datei und ihre `.minisig` aus demselben Release in einen Ordner:

```sh
# oder kasmin-setup.php
minisign -Vm kasmin-v1.2.0.zip -P RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT
php artisan kasmin:release:verify kasmin-v1.2.0.zip              # mit den Schlüsseln der installierten Version
```

minisign meldet *Signature and comment signature verified*; der Trusted Comment muss Datei und Tag nennen
(`file:kasmin-v1.2.0.zip tag:v1.2.0`). `kasmin:release:verify` (`--signature=`, `--name=`) endet nur bei gültiger Signatur mit Code 0,
nie in einer Version ohne Schlüssel. Das Skript prüft das Paket mit seinem eigenen Schlüssel; wer eine Kommandozeile hat, prüft darum das
Skript vor dem Hochladen, alle anderen laden es über HTTPS von GitHub.

## Was Installer und Update prüfen

Erst die Prüfsumme, dann die Signatur gegen die Schlüssel der **installierten** Version, bevor etwas gesichert oder ersetzt wird. Die
Signatur muss Dateiname und Version nennen; das signierte Paket einer anderen Version wird abgelehnt. Das Setup-Skript installiert ein
unsigniertes Paket nur mit `--allow-unsigned` (Kästchen *Eine Version ohne Signatur trotzdem installieren*), und nur Entwicklungs-Builds,
lokale Pakete (`--source`) und Releases aus der Zeit vor den Signaturen – ein stabiles Release ohne Signatur nie. Die Prüfung braucht
die PHP-Erweiterung **sodium**; ohne sie lässt sich nichts installieren oder aktualisieren.

Der Systemstatus zeigt *Signatur der Updates*: *noch nicht geprüft* (kein Schlüssel in dieser Version, nur Prüfsumme), *an* mit
Schlüssel-ID, oder rot (sodium fehlt; Schlüssel ungültig – Dateien neu einspielen).

Lehnt das Update ein Paket ab, meldet es *Signatur ungültig – das Paket wurde nicht installiert: …*, ändert nichts, schreibt
`system.update_signature_failed` ins Audit-Protokoll und mailt die Administration. Gründe: Signatur passt nicht zum Paket (nach dem
Signieren verändert), Schlüssel unbekannt (zuerst auf eine Version dazwischen aktualisieren), Signatur eines anderen Pakets, Kommentar
oder Format verändert – dann nicht installieren und dem Projekt melden (Sicherheitsmeldung auf GitHub) –, oder Signatur nicht ladbar
(später erneut versuchen).

## Das Docker-Image prüfen

Die Signatur ist ohne Schlüssel an den Workflow `ci.yml` des Repositorys gebunden und steht im Transparenzprotokoll von Sigstore:

```sh
cosign verify ghcr.io/kasmin-org/kasmin:latest \
  --certificate-identity-regexp '^https://github.com/kasmin-org/kasmin/\.github/workflows/ci\.yml@refs/(heads/(main|develop)|tags/v[0-9]+\.[0-9]+\.[0-9]+.*)$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
```

Für ein Release nehmen Sie `--certificate-identity https://github.com/kasmin-org/kasmin/.github/workflows/ci.yml@refs/tags/v1.2.0`.
Ein fremdes oder verändertes Image scheitert mit `no matching signatures`. Tragen Sie den geprüften Digest
(`ghcr.io/kasmin-org/kasmin@sha256:…`) in die `compose.yaml` ein ([Docker](../docker.md)); Sigstore Policy Controller und Kyverno nehmen
dieselbe Identität. Wie die Signaturen entstehen: [Signing releases](../../../development/signing.md) (englisch).
