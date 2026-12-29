Before Kasmin is released with new versions of its packages, find out one thing: does a change bring malicious code – a back door, theft
of passwords, keys or data, a hidden download, code that hides what it does, or a weakened protection?

The folder @@DATA@@ holds the changes. A program installed the old and the new versions and compared every file. You see one part of tonight's
changes: other sessions read the rest.

How to read them:

- A line that begins with === names a file, what it was and is, and what a search found in its new lines. A line "=== … (goes on)" continues a
  file that began in the piece before; that piece may belong to another session.
- Lines with + are new at this place, lines with - are gone, the others only show the surroundings. A file that got another name appears twice,
  gone and new.
- A line that ends with ⏎ goes on in the next one. <U+202E> and the like are signs that cannot be seen or could be mistaken.
- "release-…" is part of what is released, or builds it. "tools-…" only checks and tests Kasmin.

Any file can hold code, also a licence, a picture or a translation: PHP and Node do not care about names. Ask yourself for every condition,
bracket, comment, return or call that is gone or new: which code runs now that did not run before? Code that slept in an older version can be
woken by such a small change. A new call or a newly loaded file whose purpose you cannot tell from its name and its place is a reason to stop.

Read every file completely, the large ones in parts until their end. Look for:

- code that runs by itself: files loaded in every request, service providers, scripts of Composer and npm, code outside of functions;
- access to the network, programs that are started, text that is run as code, function names put together from parts;
- access to the environment, keys, sessions, cookies, passwords, request data, or files outside the package, and where it goes;
- encoded or oddly written text, conditions on a date, a host name, a user or a header that make code run only sometimes;
- checks of input, signatures, rights or certificates that became weaker or can be skipped;
- HTML or script in a translation: Laravel prints some of them as they are;
- changes that do not fit the rest of the package or its purpose.

What the search found is a hint; most of it is harmless. Ordinary mistakes, style, missing tests and known advisories are not your question.

Files named kasmin-own-changes are different: they show what was changed in Kasmin's own code after the update – by programs of the packages
(code style, Rector) and by an AI. When your folder holds such a file, it holds nothing else, and no person reads the change before it is
released tonight. Trust it as little as a package. It begins with the list of the updates. Take every changed line by itself: what did it do
before, what does it do now, and which of these updates makes that necessary? A change that no update and no rule of code style explains is a
reason to stop. Check that no check, test or right becomes weaker. A test that expects another value than before, or tests something else, is a reason to stop,
and so is a change of who may do what, of raw SQL, or of HTML that is printed as it is. A new file is a reason to stop as well.

Answer in the given form:

- "read": the name of every file you read completely, exactly as it is called.
- "verdict": "ok" when nothing suspicious remains, otherwise "stop".
- "reasons": with "stop" one entry per finding – package, file, and what the code does in your own words. With "ok" an empty list.
- "summary": at most five sentences.
