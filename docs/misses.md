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
