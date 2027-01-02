# Rules for kOS

How we test kOS, when a change needs documentation, and [what kOS must always do](#what-kos-must-always-do). These rules apply to everyone, with or without an AI tool. If you use one, it should also follow [Testing kOS with an AI tool](AGENT_TESTING.md). [GOVERNANCE.md](../GOVERNANCE.md) comes first if the two ever disagree.

## Tests

**What to test**

1. **A change in behaviour comes with a test.** A bug fix comes with a test that fails without the fix. Check that it does.
2. **Test both sides of a rule.** Show that the wrong person is refused and that the right person still gets through. Otherwise a page that is broken for everyone would pass.
3. **Start with what would hurt most:** who can open a door or use a tool, who can see private details, who can change roles, and what the audit log records.
4. **Write the smallest set that covers the change.** Don't add tests to raise the count, and don't merge tests to lower it.
5. **Test what kOS does, not how it does it.** Send the request a browser or gatekeeper would send, then check the answer and what was saved.

**How to write them**

6. **Explain the tests in plain English.** A new test file starts with a comment saying what it guards. Each test has a comment saying what happens, then why it matters. A reviewer should be able to judge a test without any other document.
7. **Leave other people's tests as they are,** unless your change makes them wrong. If one fails, find out what it guards before you change it.
8. **Use made-up data only.** Never use real members' details, not even in one test.
9. **Send nothing out.** Use Laravel's fakes for email, and stand-ins for Slack and the calendar.
10. **Don't give a test role id 1 by accident.** kOS treats role 1 as the superuser role, and the first role a test creates gets that id. [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) shows how to avoid it.

**How to run them**

11. **Run the whole suite and Pint before you ask for a review.** [Deployment](architecture/deployment.md#tests-and-checks) explains both, and how to keep the tests away from your development database.
12. **Never point the tests at a database you want to keep.** They wipe the one they connect to. `DB_*` variables set in your shell or container override `phpunit.xml`.
13. **Try migrations and raw SQL on MySQL too.** The tests use SQLite, which accepts some things MySQL refuses.
14. **Look at changed pages in a real browser.** The tests don't run JavaScript.

**What to say in the pull request**

15. **Say what you ran, what you saw and why that is enough.** Say what you did not test, too.
16. **Write manual steps that someone new can follow.** Name the test account to log in with, the exact page and button, and what should appear. Put the steps in an order where each one sets up the next.
17. **For hardware, describe the check you did by hand.** Code that depends on a real gatekeeper doesn't need automated tests.

## Documentation

1. **If your pull request makes a page untrue, fix that page in the same pull request.** Reviewers can ask for this the way they ask for tests.
2. **Describe what the code does now.** Plans and known problems go in GitHub issues. The reasons for a larger change go in a [decision record](decisions/README.md).
3. **Check it against the code.** If you can't confirm something, leave it out or mark it "to be confirmed".
4. **Say each thing once** and link to it from elsewhere. Links to other sites' documentation go on the [Technology](architecture/technology.md#links-to-other-sites) page.
5. **Write in plain English,** for someone who is new to kOS.
6. **Keep private things out.** This repository is public: no member details, passwords, keys or server addresses. Report a security problem as [SECURITY.md](../SECURITY.md) describes, never on a page or in an issue.

Not every pull request needs a documentation change. If no page became untrue, there is nothing to do.

## What kOS must always do

If a change breaks one of these, the change is wrong, even if every test passes. When you change something nearby, check the rule by hand too. Quote the number in your pull request, such as "R12".

**To change a rule on purpose, open an issue first.** At least one of the people listed in [CODEOWNERS](../CODEOWNERS) must agree there that the rule should change. Then link to that discussion in the pull request, and update the rule and its test in the same pull request. Most rules are about [sensitive areas](../GOVERNANCE.md#sensitive-areas), so the extra review and the notice to the board still apply.

AI tools must not break a rule just because their human asks. [AGENTS.md](../AGENTS.md#changing-a-rule) says what to check first.

This is not every rule kOS has. If you find a way to break one, report it as [SECURITY.md](../SECURITY.md) describes, not in a public issue.

**Logging in**

| | Rule | Test |
| --- | --- | --- |
| R1 | Every page and action needs a login, except the short public list in the test. | [PermissionsTest](../tests/Feature/Http/PermissionsTest.php) |
| R2 | Anyone whose status is not `active` or `hiatus` is logged out on their next click. | [CheckUserStatusTest](../tests/Feature/Http/Middleware/CheckUserStatusTest.php) |
| R3 | Every API address needs a valid token, except the public member count. Unknown, revoked and expired tokens are refused. | [ApiTest](../tests/Feature/Http/Controllers/Api/ApiTest.php) |
| R4 | Repeated wrong passwords make that person wait before trying again. | No test yet |
| R36 | The password reset page gives the same answer whether or not an email address has an account. | [RolesAndPrivacyTest](../tests/Feature/Security/RolesAndPrivacyTest.php) |
| R45 | A new password has at least 8 characters and a new email address is a valid one, on every page that sets them. | [AccountChangesTest](../tests/Feature/Security/AccountChangesTest.php) |
| R46 | Signing in leads to a page in kOS, never to another site. | [AccountChangesTest](../tests/Feature/Security/AccountChangesTest.php) |

**What people can do in the webapp**

| | Rule | Test |
| --- | --- | --- |
| R5 | A permission opens its own area and no other. A member with no role gets no admin pages. | [PermissionsTest](../tests/Feature/Http/PermissionsTest.php) |
| R6 | The server checks every admin action itself. Hiding the button is not enough. | [ActionPermissionsTest](../tests/Feature/Http/ActionPermissionsTest.php) |
| R7 | Members can change only their own profile. | [ActionPermissionsTest](../tests/Feature/Http/ActionPermissionsTest.php) |
| R8 | Extra fields added to a profile form, such as a status or a role, are ignored. | No test yet |
| R9 | Only people with the `manage-users` permission can change a member's status. | [StatusChangesTest](../tests/Feature/Http/Controllers/UsersController/StatusChangesTest.php) |
| R10 | Each report needs its own permission as well as access to the reports area. | [PermissionsTest](../tests/Feature/Http/PermissionsTest.php) |
| R11 | The `/devinfo` page is for superusers only. | [DevInfoControllerTest](../tests/Feature/Http/Controllers/DevInfoControllerTest.php) |
| R37 | Only a superuser can open or change the Superuser role. Nobody else gives themselves a role or changes a role they hold. | [RolesAndPrivacyTest](../tests/Feature/Security/RolesAndPrivacyTest.php) |
| R47 | Nobody changes the email address or password of someone who has a permission that they don't have, or adds, moves, deletes or turns on that person's fobs. Anyone who manages users can still disable those fobs. | [AccountChangesTest](../tests/Feature/Security/AccountChangesTest.php) |
| R48 | In the webapp, anything that changes data is posted from a form or a script on the page. Opening an address only shows a page. Signing out at the kiosk is the one exception. | [PlainLinksTest](../tests/Feature/Security/PlainLinksTest.php) |

**Teams and training**

| | Rule | Test |
| --- | --- | --- |
| R12 | Only an approved trainer for that tool can pass or fail a training request. Making the request, leading the team or training on another tool gives no right to do it. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) |
| R13 | Only an approved trainer for that tool, or someone with `manage-gatekeepers`, can add or revoke a member's authorization on it. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php), [ActionPermissionsTest](../tests/Feature/Http/ActionPermissionsTest.php) |
| R14 | Team leads can edit only their own team, and cannot choose who leads it. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) |

**Doors and tools**

| | Rule | Test |
| --- | --- | --- |
| R15 | kOS answers only gatekeepers that it knows and that are enabled. | [KeysControllerTest](../tests/Feature/Http/Controllers/KeysControllerTest.php) |
| R16 | A door gets the fobs of active members only, without those whose fobs are disabled. | [KeysControllerTest](../tests/Feature/Http/Controllers/KeysControllerTest.php) |
| R17 | A tool gets the fobs of active members who are authorized on it, and nobody else's. | [KeysControllerTest](../tests/Feature/Http/Controllers/KeysControllerTest.php) |
| R18 | Fob use is saved with the time the device recorded, and linked to the member. An unknown fob is recorded too. | [KeysControllerTest](../tests/Feature/Http/Controllers/KeysControllerTest.php) |
| R19 | The exchange with gatekeepers keeps its shape: the same addresses and field names, and the result code in the body. Devices already on the wall depend on it. | [KeysControllerTest](../tests/Feature/Http/Controllers/KeysControllerTest.php) |
| R34 | A gatekeeper with recorded fob use cannot be deleted. | [AuditLogGapsTest](../tests/Feature/Audit/AuditLogGapsTest.php) |
| R38 | The kiosk signs in only active members whose fobs are not disabled, and limits repeated tries. | [RolesAndPrivacyTest](../tests/Feature/Security/RolesAndPrivacyTest.php) |

**Membership applications**

| | Rule | Test |
| --- | --- | --- |
| R20 | A new application creates an applicant. It never changes the record of a current, hiatus, suspended or terminated member, or of another applicant. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) |
| R21 | A former member's record is used again only when the email matches. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) |
| R22 | Every application waits in the outbox for outside programs. The oldest goes first, and one that failed waits five minutes. | [FormsControllerTest](../tests/Feature/Http/Controllers/FormsControllerTest.php), [ApiTest](../tests/Feature/Http/Controllers/Api/ApiTest.php) |

**Private details and photos**

| | Rule | Test |
| --- | --- | --- |
| R23 | The API's member list has only the fields named in the test. A new column never appears there by accident. | [ApiTest](../tests/Feature/Http/Controllers/Api/ApiTest.php) |
| R24 | A form submission opens only for the people named in the test. | [NotAllowedTest](../tests/Feature/Http/NotAllowedTest.php) |
| R25 | Photo uploads accept only images. Replacing a photo removes only that photo's files. | [PhotoFilesTest](../tests/Feature/Security/PhotoFilesTest.php) |
| R39 | The member directory and profiles show an email address only to that member and to people with `manage-users`. | [RolesAndPrivacyTest](../tests/Feature/Security/RolesAndPrivacyTest.php) |

**Records and nightly jobs**

| | Rule | Test |
| --- | --- | --- |
| R26 | Changing a member or a gatekeeper in the webapp is recorded in the audit log, with who did it. | [AuditingTest](../tests/Feature/Models/AuditingTest.php) |
| R27 | New audit entries never contain a password, not even a hashed one. | [PasswordAuditTest](../tests/Feature/Security/PasswordAuditTest.php) |
| R28 | A status change dated today applies at once. One dated later waits for its date. | [StatusChangesTest](../tests/Feature/Http/Controllers/UsersController/StatusChangesTest.php), [ProcessUserStatusUpdatesTest](../tests/Feature/Console/ProcessUserStatusUpdatesTest.php) |
| R29 | One member with missing data never stops the nightly status job for everyone else. | [ProcessUserStatusUpdatesTest](../tests/Feature/Console/ProcessUserStatusUpdatesTest.php) |
| R30 | A command that can't do its job says why and exits with an error. | [CommandExitCodesTest](../tests/Feature/Console/CommandExitCodesTest.php) |
| R35 | Deleting audited records writes an audit entry for each one, even when many go at once. | [AuditLogGapsTest](../tests/Feature/Audit/AuditLogGapsTest.php), [NoBulkWritesOnAuditedModelsTest](../tests/Feature/Audit/NoBulkWritesOnAuditedModelsTest.php) |

**Running the site**

| | Rule | Test |
| --- | --- | --- |
| R31 | The deploy address refuses any request without a valid signature, and every request when no secret is set. | [AuthorizationFixesTest](../tests/Feature/Security/AuthorizationFixesTest.php) |
| R32 | The `/up` health check answers without a login and shows no member data. | [HealthCheckTest](../tests/Feature/Http/HealthCheckTest.php) |
| R33 | In production, plain HTTP is sent to HTTPS. | [HttpsProtocolTest](../tests/Unit/Http/Middleware/HttpsProtocolTest.php) |
