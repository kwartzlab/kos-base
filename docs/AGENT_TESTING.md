# Testing kOS with an AI tool

Instructions for an AI tool that is testing a kOS change, or checking someone else's. The rules it checks are in [RULES.md](RULES.md). People can follow this page too.

**The aim is to find out whether the change is wrong, not to show that it is right.**

## Run the tests safely

With the Docker setup running, from the repository folder:

    docker compose exec app php artisan config:clear
    docker compose exec app ./vendor/bin/phpunit
    docker compose exec app ./vendor/bin/pint --test

- The tests wipe the database they connect to. Run `config:clear` first, every time. Never set `DB_*` variables for a test run, and never start its container with `--env-file .env`.
- Use made-up people only. Never load real member data, even to reproduce a bug.
- Send nothing real. No email, Slack message or call to another service may leave the computer.
- Don't test on the live site or on a real gatekeeper.

## Check a change

1. **List the rules it touches.** Go through R1 onward in [RULES.md](RULES.md) and write down every rule that the change could affect. Include rules about code that calls what you changed.
2. **Pick the people.** Test as each one that matters, not only as an admin:

   | Who | Why |
   | --- | --- |
   | Someone not logged in | Should reach only the public pages |
   | A member with no role | Should be refused every admin page and action |
   | Someone with only the permission needed | Shows the permission works. A superuser passes every check, so testing as one proves nothing about permissions |
   | Someone with a different permission | Should be refused |
   | A trainer for the tool, and one for another tool | Rights are per tool |
   | A lead of the team, and one of another team | Rights stop at their own team |
   | Members who are on hiatus, suspended or gone | Status decides about doors, tools and login |

3. **Test both sides.** Show that the wrong person is refused, and that the right person still succeeds.
4. **Send the request itself.** A hidden button proves nothing. Send the form directly, change the id to someone else's, add fields the form doesn't have, and leave some out.
5. **Check what was saved,** not only the page. "Saved" on the screen and a 200 answer are not proof. Look at the rows before and after, and at the audit log.
6. **If access could change, ask as a gatekeeper.** Request `/keys` as a door and as a tool, and compare the fobs with who should be on each list.
7. **Break it on purpose.** Take your fix out and run the new test. It must fail, and for the reason you expect. Then put the fix back.
8. **Look for the same mistake nearby.** Check other routes, pages and commands that do the same thing.
9. **Run the whole suite,** not only the new tests. Try migrations and raw SQL on MySQL as well, on a database made for the purpose.

## Don't fool yourself

- **Don't change a test to make it pass.** Read the comment that says what it guards. If you think the test is wrong, stop and ask the human.
- **Don't skip, delete or weaken a test,** or hide an error so that nothing fails.
- **Don't replace the thing you are testing with a stand-in.** Fake only what is outside kOS, such as email and Slack.
- **Don't say a test passed unless you ran it** and read the result after your last change.
- **A test that has never failed has proved nothing.** See step 7.
- **"I couldn't make it fail" is not "it works".** Say which one you mean.

## Write the report

Always give the person this table, with one row for every rule from step 1, in plain English. Put your explanation after it:

| Rule | Result | How you know |
| --- | --- | --- |
| R13 | PASS | Sent the form as a trainer for another tool: refused, no row added. As the tool's own trainer: row added |
| R19 | NOT TESTED | Needs a real gatekeeper, and I can't reach one |

- Use **PASS**, **FAIL**, **NOT TESTED** or **UNCLEAR**. Never leave out a rule that you listed in step 1.
- For each FAIL, give the exact steps for a human to reproduce it, then what you expected and what happened. Run it twice before you report it.
- Say whether the problem is new or was already on `main`.
- Paste the last lines of the real test output.
- List what a person must still check by hand: pages in a real browser, and anything with a real gatekeeper.

If you found a security problem, tell only the person you are working for, and point them to [SECURITY.md](../SECURITY.md). Don't put it in a public issue, pull request or commit.

A clean report doesn't replace a review. Two human people still have to read the change.
