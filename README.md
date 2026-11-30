<p align="center"><img src="resources/brand/kasmin-logo-horizontal.svg" alt="Kasmin" height="72"></p>

# Kasmin

[![CI](https://github.com/kasmin-org/kasmin/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/kasmin-org/kasmin/actions/workflows/ci.yml?query=branch%3Adevelop)
[![Coverage](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/kasmin-org/kasmin/badges/coverage-develop.json)](https://github.com/kasmin-org/kasmin/actions/workflows/ci.yml?query=branch%3Adevelop)
[![Security scan](https://img.shields.io/endpoint?url=https://raw.githubusercontent.com/kasmin-org/kasmin/badges/security-develop.json)](https://github.com/kasmin-org/kasmin/actions/workflows/ci.yml?query=branch%3Adevelop)
[![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4%20%7C%208.5-777BB4?logo=php&logoColor=white)](docs/development/versioning.md)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![Licence: AGPL-3.0](https://img.shields.io/badge/licence-AGPL--3.0-blue)](LICENSE)
[![Docker image](https://img.shields.io/badge/docker-ghcr.io%2Fkasmin--org%2Fkasmin-2496ED?logo=docker&logoColor=white)](https://github.com/kasmin-org/kasmin/pkgs/container/kasmin)
[![Built with AI](https://img.shields.io/badge/built%20with-AI%20(Claude)-F5A524)](#built-with-ai--on-purpose)

**Open-source association management for organisations with events, especially children's and youth camps:**
people, legal guardians and children, memberships, events with registrations, waitlists and safety sheets, invoices, accounting and
mailings, with a strong focus on automation. Clubs without children's camps use it too – the camp is its strength,
not a condition.

*Deutsch:* Open-Source-Vereinsverwaltung für Vereine mit Veranstaltungen, besonders Kinder- und Jugendlager.

> [!WARNING]
> **Kasmin is under development and should not be used yet.** A first version that is suitable for tests and for real
> use is planned for **January 2027** at the latest. This README will then say explicitly from which version on that is
> the case. Until then, every version may change or drop data structures without a way to upgrade. Version 1.0 will
> follow after a full year of real use and thorough testing.

## What Kasmin is meant to do

- **Legal guardians and children:** legal guardians manage their children and their data themselves; whoever is linked
  through children and legal guardians counts as one family for the sibling discount (switch off for clubs without children).
- **Login without passwords:** sign-in with the e-mail address and one-time login links.
- **Registrations and waitlist:** automatic waitlist positions, moving up when a place becomes free, reserve places.
- **Safety sheet:** emergency contacts, allergies, medication and consents, confirmed once a year instead of filled in again.
- **Invoices per paying person:** sibling discounts, deposit and balance, payment matching from bank exports.
- **Mailings:** templates, rate-limited sending via SMTP, optional copy in an IMAP mailbox.
- **Automation:** the camp year runs largely by itself – with previews and approval for anything important.
- **API first:** REST API (OpenAPI), webhooks and an MCP endpoint for AI assistants.
- **Audit log** for every change and every login.

## Technology

PHP 8.3–8.5 (only versions supported by php.net and by the dependencies), Laravel 13, Filament 5, Livewire 4,
MariaDB/MySQL. Runs on ordinary shared hosting (release ZIP + installer) or as a Docker image
(`ghcr.io/kasmin-org/kasmin`, one tag per release and per branch, and one per commit of `develop` and `main`).

- Development setup: [docs/development/setup.md](docs/development/setup.md)
- Versioning: [docs/development/versioning.md](docs/development/versioning.md) (Semantic Versioning, always `MAJOR.MINOR.PATCH`)
- Contributing (German or English, AI-assisted contributions welcome): [CONTRIBUTING.md](CONTRIBUTING.md)
- Security: [SECURITY.md](SECURITY.md)

## Where the name comes from

Kasmin stands for **K**ids' **S**ummer camp **Admin**. The name comes from the
[Kindersommerlager Wiental](https://ks-wiental.at) ("KS Wiental"), a volunteer-run summer camp for children from
Vienna, Austria, which maintains Kasmin. KS is short for *Kindersommerlager*, German for children's summer camp.

## Built with AI – on purpose

Kasmin is developed with heavy use of AI. Most of the code, the tests and the documentation are written together
with Claude, an AI assistant by Anthropic; the features are planned, the changes reviewed and the releases decided
by a human. Commits made with AI help are marked as co-authored by Claude.

## Disclaimer

Kasmin is free software under the GNU Affero General Public License v3.0 (AGPL-3.0): everybody may use, change and
pass it on under the terms of this licence. Kasmin comes as it is, without any warranty (sections 15 and 16 of the
AGPL). There is no claim to support, replacement, damages, warranty or guarantee – neither against the developers nor
against anybody who contributes to Kasmin. You use Kasmin at your own risk, also in case of data loss. Regular backups
kept outside the server, and keeping the key of the installation safe, are the responsibility of whoever runs the
installation. What cannot be excluded by law (for example liability for intent or gross negligence) remains
unaffected.

**Haftungsausschluss:** Kasmin ist freie Software unter der GNU Affero General Public License v3.0 (AGPL-3.0): Alle
dürfen Kasmin nach den Bedingungen dieser Lizenz verwenden, ändern und weitergeben. Kasmin wird so bereitgestellt, wie
es ist, ohne jede Gewährleistung (Abschnitte 15 und 16 der AGPL). Es besteht kein Anspruch auf Support, Ersatz,
Schadenersatz, Gewährleistung oder Garantie – weder gegenüber den Entwickler:innen noch gegenüber allen, die an Kasmin
mitwirken. Die Nutzung erfolgt auf eigene Gefahr, auch bei Datenverlust. Regelmäßige Backups, die außerhalb des Servers
aufbewahrt werden, und die sichere Aufbewahrung des Schlüssels der Installation sind Sache der Betreiber:innen. Was
gesetzlich nicht ausgeschlossen werden kann (z. B. die Haftung für Vorsatz oder grobe Fahrlässigkeit), bleibt unberührt.

The web installer asks to confirm this text before it installs, and *Administration → System → System status → About
Kasmin* shows it in every installation.

## Licence

[GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0).
