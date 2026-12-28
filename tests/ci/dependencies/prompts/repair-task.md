The dependencies of this project were updated and its checks are red. Make Kasmin work with the new versions again.

The folder @@DATA@@ holds the results: quality.txt (code style, PHPStan, Rector and composer audit, after the automatic fixes) and
ci-*.txt (excerpts from the logs of the red jobs). Read all of them, then the code they name.

1. Find the one reason behind the errors. Several errors often have the same one.
2. Make the smallest change that is right for the new version, and keep what Kasmin does.
3. When a test fails because a package behaves differently now, repair the code of Kasmin so that the test passes as it stands. If that is not
   possible, change nothing: whether the test or the package is right is a question for a person.

You may change files in these folders only:
@@FOLDERS@@

Nothing you change is run here; the full checks run afterwards. If the reason lies in another folder, in the package itself, or you are
not sure, change nothing.

End with at most five sentences: the reason, what you changed, and what you are not sure about. No code, no quotations from the results.
