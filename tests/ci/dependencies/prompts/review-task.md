Before Kasmin is released with new versions of its packages, find out one thing: does a change bring malicious code – a back door, theft
of passwords, keys or data, a hidden download, code that hides what it does, or a weakened protection?

The folder @@DATA@@ holds the changes. A program installed the old and the new versions and compared every file; what differs stands here, all of
it. A line that begins with === names a file, what it was and is, and what a search found in its new lines. Below it: lines with + are new at this
place, lines with - are gone, the others only show the surroundings. A file that got another name appears twice, gone and new. A line that ends
with ⏎ goes on in the next one; <U+202E> and the like are signs that cannot be seen. "release-…" is part of what is released, or builds it.
"tools-…" only checks and tests Kasmin.

Any file can hold code, also a licence, a picture or a translation: PHP and Node do not care about names. Ask yourself for every condition,
bracket, comment, return or call that is gone or new: which code runs now that did not run before? Code that slept in an older version can be
woken by such a small change. A new call or a newly loaded file whose purpose you cannot tell from its name and its place is a reason to stop.

Read every file completely, the large ones in parts until their end. Look for:

- code that runs by itself: files loaded in every request, service providers, scripts of Composer and npm, code outside of functions;
- access to the network, programs that are started, text that is run as code, function names put together from parts;
- access to the environment, keys, sessions, cookies, passwords, request data, or files outside the package, and where it goes;
- encoded or oddly written text, conditions on a date, a host name, a user or a header that make code run only sometimes;
- checks of input, signatures, rights or certificates that became weaker or can be skipped;
- changes that do not fit the rest of the package or its purpose.

What the search found is a hint; most of it is harmless. HTML or script in a translation is worth a look: Laravel prints some of them as they
are. Ordinary mistakes, style, missing tests and known advisories are not your question. Files named kasmin-own-changes are a repair of Kasmin's own code by an AI after the update: check that it does no more than
adapt to the new versions, and that no check, test or right becomes weaker. A test that expects another value than before, or tests something
else, is a reason to stop, and so is a change of who may do what, of raw SQL, or of HTML that is printed as it is.

Answer:
- "read": the name of every file you read completely, exactly as it is called.
- "verdict": "ok" when nothing suspicious remains, otherwise "stop".
- "reasons": with "stop" one entry per finding – package, file, and what the code does in your own words. With "ok" an empty list.
- "summary": at most five sentences.
