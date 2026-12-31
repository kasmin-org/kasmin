# Setting up e-mail sending

## What is it for?

Kasmin sends login links, invoices and reminders by mail. For that it needs a **mail account** (how it sends) and a **sender** (what the recipients see). **Only administrators** set both, on one page: *Administration → E-mail sending*. You set up sending already during the installation ([step 6](web-hosting.md#6-set-up-sending-e-mails)); you change the same data here later.

## When do I take which way of sending?

| Send through | When |
| --- | --- |
| **Mail server** (SMTP) | almost always: the mail server of your hosting company, your mailbox provider, Microsoft 365 or Google |
| **Directly to the mail servers of the recipients** | only on a server of your own with port 25 open; usually not possible on web space |

Sending through PHP `mail()` or `sendmail` does not exist: it would be unencrypted and unsigned.

**Mail server** is the usual way: the server of your web host or mailbox takes each mail and delivers it. A *relay* is such a server that accepts mails without a login, mostly in your own network.

<a id="two-ways-of-sending"></a>**Directly** is for experts with a server of their own: Kasmin itself delivers each mail to the recipient's mail server. What that needs is under [Sending directly](#sending-directly).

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

## Sending directly

### Who is this for?

Sending directly suits you if you have rented a **server of your own** (e.g. a virtual server) and manage its DNS yourself. Then you need no mailbox and no provider in between. On web hosting it usually does not work: port 25 is blocked there. If you are not sure, take the mail server.

Other mail servers accept mails only from servers they trust. So Kasmin checks six things and says for each what to do:

| Check | The question behind it | Needed? |
| --- | --- | --- |
| [Port 25](#port-25) | Does the server get out at all? | yes |
| [Server name (PTR)](#ptr) | Does the server have a name that fits it? | strongly recommended |
| [Receiving (MX)](#mx) | Where do replies arrive? | an MX or A record: strongly recommended |
| [SPF](#spf) | May this server send for your domain? | SPF **or** DKIM |
| [DKIM](#dkim) | Is the mail really from you? | SPF **or** DKIM, best both |
| [DMARC](#dmarc) | What do recipients do with forged mails? | recommended |

### Step by step

This is how it works in the administration; during the installation (step 6) the checks are the same, and at the end there is a code instead of the test mail.

1. Open *Administration → E-mail sending* and enter the *Sender name* and the *Sender address*.
2. Choose **Directly to the mail servers of the recipients** under *Send through*. Kasmin checks at once; this takes a few seconds. No mail goes out.
3. If a line is red, it says what is missing. Records for the DNS have a **Copy** button.
4. Tick **Sign mails (DKIM, recommended)** and create the record shown.
5. Enter the values where you manage your domain (see [Creating records in the DNS](#dns-record)). Then click **Check** next to the line.
6. Save as soon as SPF or DKIM is right. Before that, sending directly cannot be switched on.
7. Send yourself a **Test mail**, best also to an address at a large provider.

Kasmin repeats the checks every day. The result is also in the [system status](../administration/system.md).

### <a id="dns-record"></a>Creating records in the DNS

SPF, DKIM and DMARC are **TXT records** in the DNS of your domain. You create them at the provider where the domain is managed, mostly under *DNS*, *DNS settings* or *Name servers*. Each record has a name and a value:

| Record | Name | Value (example) |
| --- | --- | --- |
| SPF | `@` (stands for the domain itself; sometimes the field stays empty) | `v=spf1 mx ~all` |
| DKIM | `kasmin202612._domainkey` | `v=DKIM1; k=rsa; p=MIIBIjANBgkq…` |
| DMARC | `_dmarc` | `v=DMARC1; p=none` |

- **Name:** most providers add the domain themselves. `_dmarc` then becomes `_dmarc.verein.example`. If you enter the whole name there, the domain is in it twice and nobody finds the record.
- **Value:** paste it without quotation marks.
- **Waiting time:** Kasmin asks the name servers of your domain directly and usually sees a change after a few minutes. Other mail servers remember the old state longer, up to a day depending on the setting (*TTL*). If your server cannot reach the name servers, Kasmin sees the change later as well and says so.

### <a id="port-25"></a>Port 25

Mail servers hand each other the mails through port 25. To test it, Kasmin connects to the mail server of your own e-mail address and hangs up before a mail is sent. If it does not answer, Kasmin tries a large provider.

- **Blocked:** almost every web hosting and many cloud providers block port 25. For a server of your own the provider sometimes opens it on request. Otherwise take a mail server.
- **Redirected:** a different server answers with the wrong certificate. The provider intercepts the connections. Take its mail server.
- **Only one mail server does not answer:** that is because of this one server, you can go on.

### <a id="ptr"></a>Server name (PTR)

Every address on the internet can have a name, the *PTR record* or *reverse DNS*. It must fit in both directions, e.g.:

```text
203.0.113.25            →  server.verein.example     (PTR record)
server.verein.example   →  203.0.113.25              (A record)
```

- You set the **PTR record** where you rented the server, not at your domain. Look for *reverse DNS* or *rDNS*.
- You create the **A record** in the DNS of your domain. If the server also has an IPv6 address, an AAAA record belongs to it.
- Kasmin introduces itself to other mail servers with this name. Google and others refuse mails from servers without a fitting name.
- If only the IPv4 address has a name, Kasmin sends over IPv4 only. That is all right.

### <a id="mx"></a>Receiving (MX)

The MX record says where mails to your domain arrive. Where it leads does not matter for sending: usually the mailboxes are somewhere else.

- **Without any MX or A record** many mail servers refuse your mails (*Sender address rejected: Domain not found*), even when SPF and DKIM are right. This mostly concerns new subdomains like `mail.verein.example`. Create an MX record, or an A record with the address of this server if the domain is not to receive mails.
- **With only an A record** replies go to the server of the domain itself, often that of the website, and mostly get lost. Then enter a *Reply-to address* that receives mails.

### <a id="spf"></a>SPF

The SPF record lists which servers may send mails with your domain. Kasmin shows the record as it is **now in the DNS** and **how it should be**. What is missing is marked. Kasmin always proposes the shortest part that is enough:

| Part | Meaning | When Kasmin proposes it |
| --- | --- | --- |
| `mx` | the mail server of the domain | this server is your mail server too |
| `a` | the address of the domain itself | your domain leads to this server |
| `a:server.verein.example` | the address of this name | the name of the server is in your domain |
| `ip4:203.0.113.25`, `ip6:2001:db8::25` | exactly this address | otherwise |
| `include:…` | the servers of a service | never; such a part comes from your provider and stays as it is |
| `-all`, `~all` | all others may not (`~all`: rather not) | at the end; for a new record always `~all`, an existing end stays |

Example: a newsletter service is in the record already, this server is missing.

```text
Now in the DNS:     v=spf1 include:spf.newsletter.example -all
How it should be:   v=spf1 include:spf.newsletter.example a -all
```

- **There may be only one SPF record.** Change the existing one. With two records none counts.
- If there is none yet, think of **everybody** who sends with your domain: your mailboxes, a newsletter service, the website. If somebody is missing, their mails are more likely to land in the spam folder. So Kasmin proposes `~all`. When you are sure that everybody is listed, you can change it to `-all`.
- A record may cause at most ten further DNS lookups. With many `include:` parts the limit is reached quickly. Remove services you no longer use.
- Kasmin checks IPv4 and IPv6 separately. If only IPv4 is allowed, Kasmin sends over IPv4 only.

### <a id="dkim"></a>DKIM

With DKIM Kasmin signs every mail. Recipients check the signature with the key from your DNS. This also helps with forwarded mails, where SPF fails.

1. Tick **Sign mails (DKIM, recommended)**. Kasmin makes the key. Its secret part stays on the server and is never shown.
2. The *selector* is the name of the key, e.g. `kasmin202612`. You can change it but need not.
3. Create the TXT record with *name* and *value*. The value is about 400 characters long; use the **Copy** button.
4. Click **Check** and save.

As long as the record is missing or wrong, Kasmin sends **without** a signature. You need not wait: Kasmin looks every hour and signs by itself as soon as the record is right. If it disappears later, Kasmin sends without a signature again and tells all administrators.

You need the *DKIM domain* only to sign with another domain than that of the sender. **New DKIM key** (at the top) is only needed when somebody may have seen the key. Kasmin goes on signing with the old key until the record of the new one is there. Leave the old record until then and for a few more days, so that mails still on their way stay valid.

### <a id="dmarc"></a>DMARC

DMARC tells recipients what to do with mails where neither SPF nor DKIM fits your domain. The record applies to **all mails of your domain**, not only to those of Kasmin. So Kasmin proposes something only when there is none yet: `v=DMARC1; p=none`. This changes nothing for anybody, but large providers see that there is a record. An existing record is only shown, with what it does and whether the mails of Kasmin fit it.

| Mark | Meaning |
| --- | --- |
| green | Forged mails are refused (`p=reject`) or go to the spam folder (`p=quarantine`). Without `adkim=s; aspf=s` it can be even stricter; that is not necessary. |
| blue | The record only watches (`p=none`) or applies to only a part of the mails (`pct=` below 100). |
| yellow | There is no record, there are several, or it is wrong: then none counts. A strict record which the mails of Kasmin do not fit yet is yellow too. |

Nobody has to have DMARC. So the line is never red and never prevents sending. If you send with a subdomain, the record of the main domain applies to it as long as it has none of its own. If that one contains `sp=`, this part counts for subdomains instead of `p=`.

<a id="dmarc-strict"></a>**The way to a strict DMARC.** You are protected best with this record. It asks recipients to refuse forged mails:

```text
v=DMARC1; p=reject; adkim=s; aspf=s
```

`p=reject` means refuse, `adkim=s` and `aspf=s` mean: the domain must match exactly, a subdomain is not enough. Go in this order:

1. Begin with `p=none`.
2. Write down who sends with your domain: Kasmin, your mailboxes, newsletter service, website, ticket or donation portal.
3. Set up SPF and best also DKIM at each of them **with your own domain**. Otherwise many services sign with their own, and that does not count.
4. Send yourself a mail from each service and look at the headers in your mail program. They must say `dmarc=pass`.
5. Change to `p=quarantine` (forged mails into the spam folder) and wait a few weeks.
6. If everything arrives, change to the strict record.

If you forget a service, its mails are refused without you noticing. When in doubt, leave it at `p=none`.

## Typical mistakes

- **The test fails.** *Authentication failed*: user or password wrong (often the user is the whole mail address). *Connection could not be established*: server, port or encryption wrong, or the hosting blocks the port. *Sender address rejected*: the sender must belong to the mailbox.
- **Mails stay in the queue.** The [cron job](cron.md) is not running.
- **Mails land in spam.** Check SPF, DKIM and DMARC in the system status. When you send through a mail server, that server signs the mails, not Kasmin; ask your provider about DKIM.
- **Sending directly: all checks are green, and mails still land in spam.** Large providers do not know your server yet and trust it only after some time. Send few mails at first, and ask the recipients to choose "Not spam". If it has to work at once, send through a mail server.
- **When sending directly, a mail arrives only later.** Many mail servers make unknown senders wait the first time. Kasmin tries again by itself, a login link as long as it is valid (30 minutes). For that the [cron job](cron.md) must run.
- **The mail log says a mail has probably arrived.** The other mail server got the mail but did not confirm it in time. Kasmin tries once more after an hour, not more often, so that nobody gets the mail five times.
- **Nobody can log in.** The test mode is on, or the mail account is wrong.

## Related topics

- [Mails and templates](../communication/mail.md)
- [Cron job](cron.md)
- [Problems and solutions](troubleshooting.md)
- [System status](../administration/system.md)
