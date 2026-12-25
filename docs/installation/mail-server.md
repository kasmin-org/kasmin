# Setting up e-mail sending

## What is it for?

Kasmin sends login links, invoices and reminders by mail. For that it needs a **mail account** (how it sends) and a **sender** (what the recipients see). **Only administrators** set both, on one page: *Administration → E-mail sending*. During the installation you already enter a mail server ([step 5](web-hosting.md#5-enter-the-mail-server)); you change the same data here later.

## When do I take which way of sending?

| Send through | When |
| --- | --- |
| **Mail server** (SMTP) | almost always: the mail server of your hosting company, your mailbox provider, Microsoft 365 or Google |
| **Directly to the mail servers of the recipients** | only on a server of your own with port 25 open; usually not possible on web space |

Sending through PHP `mail()` or `sendmail` does not exist: it would be unencrypted and unsigned.

**Mail server** is the usual way: the server of your web host or mailbox takes each mail and delivers it. A *relay* is such a server that accepts mails without a login, mostly in your own network.

**Directly** is for experts: Kasmin itself delivers each mail to the recipient's mail server. For that your server needs:

- an open **port 25** to the outside (web hosting and most cloud providers block it),
- an **SPF** record in the DNS of your domain that names your server as allowed to send,
- a **DMARC** record that says what recipients do with mails that fail the checks,
- preferably a **DKIM** signature (below), and a reverse name (PTR) of the server's address that matches it.

The *System status* checks SPF, DMARC and DKIM of your sender domain and proposes missing records.

## Example

Musikverein Musterdorf sends through the mailbox `office@example.org` at its hosting company: server `mail.example.org`, encryption STARTTLS, port 587, sender “Musikverein Musterdorf”.

## How to do it

### Set the mail account and the sender

1. Open *Administration → E-mail sending*.
2. Under *Sender* enter the *Sender name* and the *Sender address*. If you like, add a *Reply-to address*. There is one sender for the whole installation.
3. Choose **Mail server** under *Send through*. Enter *Server*, *Port*, *Encryption*, *User name* and *Password*. With SSL/TLS the port is usually 465, with STARTTLS 587. Kasmin always checks the certificate. A relay without a login (e.g. in your own network) works too: leave user name and password empty.
4. Optional **IMAP**: then Kasmin can put a copy of every sent mail in the *Folder for sent mails* (e.g. `Sent`) and recognise which mails were undeliverable.
5. Under *Sending limits* enter how many mails your provider allows *per minute*, *per hour* and *per day*. Mails over the limit go out in the next run.
6. Save and click **Test mail**. You see where it went, or the reason for the failure. While the mail test mode is on, the test mail goes to the test address too; the subject names the recipient you entered.

To try things out there is the mail test mode: [Use the test mode](../communication/mail.md#use-the-test-mode).

### Two ways of sending

When sending through a mail server, Kasmin signs nothing: that is the mail server’s business. With direct delivery you can sign the mails with **DKIM**. DKIM is a signature in every mail that the receiving server checks against a public key in the DNS of your domain. **Without a DKIM key Kasmin still sends, but unsigned. Many recipients treat such mails as spam.**

Set up DKIM for direct delivery, e.g. for the sender `office@verein.example`:

1. Choose *Send through: Directly to the mail servers of the recipients* and save.
2. Click **Generate DKIM key** at the top. If the field is empty, Kasmin sets the *DKIM selector* (e.g. `kasmin202612`) and shows the DNS record: `kasmin202612._domainkey.verein.example TXT "v=DKIM1; k=rsa; p=…"`.
3. Publish the record at your domain. You need the field *DKIM domain* only if it differs from the domain of the sender address.
4. The *System status* shows the DKIM line green under *Mail: DNS records* once the record is right. A new key replaces the old one at once: the line stays red until the new record is published.

The system status also checks SPF and DMARC of your sender domain and proposes missing records.

## Typical mistakes

- **The test fails.** *Authentication failed*: user or password wrong (often the user is the whole mail address). *Connection could not be established*: server, port or encryption wrong, or the hosting blocks the port. *Sender address rejected*: the sender must belong to the mailbox.
- **Mails stay in the queue.** The [cron job](cron.md) is not running.
- **Mails land in spam.** Check SPF, DKIM and DMARC in the system status.
- **Nobody can log in.** The test mode is on, or the mail account is wrong.

## Related topics

- [Mails and templates](../communication/mail.md)
- [Cron job](cron.md)
- [Problems and solutions](troubleshooting.md)
- [System status](../administration/system.md)
