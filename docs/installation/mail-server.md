# Sending e-mail

## Sending: mail account and sender

*Administration → E-mail sending* is one page for the whole installation:

- **Sender**: the name and the address every mail goes out with, and optionally a reply-to address for the answers.
  There is one sender. Templates and mailings do not choose one.
- **Mail account**: how the mails are sent – *Send through* a mail server (SMTP: SSL/TLS on port 465 or STARTTLS on 587,
  certificate always checked) or direct delivery, see [Two ways of sending](#two-ways-of-sending) – and optionally IMAP.
  Only with IMAP ("send and receive") Kasmin can store a copy
  of every sent mail in a folder (e.g. `Sent`) and notice which mails could not be delivered. Rate limits
  (per minute, hour, day) follow the limits of your provider – mails above the limit go out in the next run.
- *Send test mail* checks the connection; *Generate DKIM key* is there only for direct delivery.

The **installation** sets up the account and the sender already: `/install`, `kasmin:install` and optionally the set-up script
ask for the SMTP data, log in to the server and send a test mail to the first administrator before anything is installed, so
that the mail with the first login link arrives – see [Installation → Mail server](technical/installer.md#mail-server). Whatever was
entered there is shown and changed on this page like anything entered here.

Why two parts on one page: the account is the technical connection (server, user, password), the sender is what
recipients see. One of each is enough for an organisation and easy to keep right.

### Two ways of sending

| Send through | When | DKIM signature | DKIM line in the system status | SPF, DMARC |
|---|---|---|---|---|
| **Mail server** – the usual way: the mail server of your provider (web hoster, mailbox provider, Microsoft 365, Google) or a relay. User name and password are optional: a relay without login (e.g. in your own network) works the same way, the fields stay empty then | nearly always | up to the mail server; Kasmin never signs here | none | checked |
| **Directly to the mail servers of the recipients** – Kasmin hands over every mail itself (port 25, encrypted, certificate checked) | your own server with an open port 25; mostly not possible on web hosting | optional, by Kasmin | record compared with the key; a warning without a key | checked |

DKIM is a signature in the header of every mail; the receiving server checks it against a public key in the DNS of the
sender domain (TXT record at `<selector>._domainkey.<domain>`). **Without a DKIM key Kasmin still sends in direct
delivery – unsigned. Many receivers treat such mails as spam**; generate the key if you can publish the DNS record.

Kasmin has no delivery through PHP `mail()` or `sendmail`: on web hosting they send without encryption and without a
signature under the name of the hoster.

**Setting up DKIM for direct delivery**, e.g. for the sender `office@club.example`:

1. *Send through: Directly to the mail servers of the recipients*, save.
2. *Generate DKIM key* (top of the page) makes a 2048-bit RSA key, sets the selector to `kasmin` plus year and month
   (e.g. `kasmin202612`) if the field is empty, and shows the record:
   `kasmin202612._domainkey.club.example TXT "v=DKIM1; k=rsa; p=MIIBIjAN…"`. The private key is stored encrypted with
   the key of the installation.
3. Publish the record at your domain. The field *DKIM domain* is only needed when it differs from the domain of the
   sender address (e.g. `mail.club.example`).
4. *System → System status → Mail: DNS records* shows the DKIM line green once the record holds exactly this key. A new
   key replaces the old one at once: the line is red until the new record is published.
