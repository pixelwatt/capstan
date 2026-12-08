# Misses

A miss is a defect that got past the session that wrote it: found by the review, by a test written later, by CI, or by a person. Add one line for each, with its cause. When one cause shows up three times, change `AGENTS.md`, an agent definition or a check so that it cannot happen the same way again, and note the change here.

Causes:

- **spec gap**: the spec did not say, and the session chose instead of stopping
- **spec misread**: the spec said, and the code does something else
- **contract drift**: the code and the contract disagree
- **missing refusal**: a caller who should be refused is not
- **untested rule**: a rule in the brief had no test
- **test fitted to code**: the test asserts what the code does, not what the spec says
- **scope**: the change did more than the brief asked
- **environment**: a check was reported as passed but had not run, or could not run
- **other**: say what

| Date | Issue or pull request | Found by | Cause | What happened | What changed because of it |
| --- | --- | --- | --- | --- | --- |
| 2026-12-08 | #15 | Review | other: a write that rested on a check made earlier | The upgrader checked that it held the lock before a step and stored the version after it, with a write that had no condition. A request taken for dead inside a step could store its older version over a newer one, and later steps then ran again on a schema that already had them. No test let the lock be lost while it was held. | The version store has no method that sets a version. The version moves only from N−1 to N, in one conditional statement, and a move that does not apply stops the run. |
| 2026-12-08 | #15 | Review | spec misread | "A step that fails shows an admin notice" was built as "a step that raises". A step that ended the request, at a time or memory limit, left nothing behind: no notice was shown, and a request tried the step again each time the lock went stale. | A step that did not finish is remembered in a site option, with its number and the time (decision 72). The lock names the step its holder was starting, and a lock found stale records that step as failed. The notice is drawn from what is remembered. |
| 2026-12-08 | #15 | Review | untested rule | The admin notices, `Plugin::boot()`, the option-backed version store and lock, and a version for each site on multisite had no test that would fail if the rule were broken. The pull request said so, and no issue carried the gaps forward. | Nothing yet. On the test writer's list for round two in #1: the notices and the boot in a process of their own, and a comment on #2 that lists the tests which need WordPress. |
| 2026-12-08 | #15 | Review | other: a test that could not fail on the most direct breach | The test that the core names no addon forbade a letter or digit after the name, and two of the names end in a backslash, so a `use` of an addon's namespace followed by a class name passed. The test was tried against three planted breaches, and none was that one. | Nothing yet. On the test writer's list for round two in #1: the pattern, with each missed line planted to show that the test fails. |
