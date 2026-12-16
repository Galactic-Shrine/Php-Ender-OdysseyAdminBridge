# Contributing to Ender Odyssey Admin Bridge

The [project overview](README.md) describes the scope of Ender Odyssey Admin Bridge. Changes to another package belong in that package’s repository. Link the related proposals when a change spans repositories.

## Report a problem

Check existing issues for the same behavior. Use the [bug report template](.github/ISSUE_TEMPLATE/bug_report.md) for a new report. Give the HTTP method, the route, the expected status and the status you received. Describe the test account’s permissions without including its credentials.

Replace real data with fictional examples. Remove credentials, tokens, cookies and identifying details from logs and screenshots. Report a suspected vulnerability privately to the maintainers and keep sensitive details out of public issues.

## Prepare a change

Keep the change focused on one behavior and follow the conventions in the surrounding files. Preserve PHP 8.4 compatibility. Include a regression test for a bug fix when possible.

For a change to an administrative action, cover an authorized request and a denied request. Verify that a rejected edit leaves the stored revision intact.

## Open a pull request

Describe the problem, the expected behavior and any compatibility impact. Link the relevant issue and list the checks you ran, the PHP versions you used and any checks you could not run. Update affected guides and keep both README languages in sync when shared project information changes.
