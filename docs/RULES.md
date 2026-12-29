# Rules for tests and documentation

These are the working rules behind two lines in [CONTRIBUTING.md](../CONTRIBUTING.md): add tests, and explain how you tested. They apply to everyone, with or without an AI tool. [GOVERNANCE.md](../GOVERNANCE.md) comes first if the two ever disagree.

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
