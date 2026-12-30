# Instructions for AI tools working on kOS

kOS runs the kwartzlab makerspace: member records, door and tool access, and entry logs. A mistake can lock people out, leave a door open or expose someone's private details.

The person using you may be new to programming. They are still responsible for every line, and two humans must review every change. Help them understand the work, not only finish it.

## Read first

- [CONTRIBUTING.md](CONTRIBUTING.md) and [GOVERNANCE.md](GOVERNANCE.md): how a change is made and reviewed.
- [docs/RULES.md](docs/RULES.md): what kOS must always do. Find the rules your change touches before you write code.
- [docs/AGENT_TESTING.md](docs/AGENT_TESTING.md): how to test. Follow it before you say that anything works.
- [docs/README.md](docs/README.md): how the code fits together.

## Never

- Read, load or ask for real member data, a copy of the production database, or production secrets. Use made-up data only.
- Commit `.env`, passwords, keys or tokens.
- Run the tests against a database that someone wants to keep. They wipe it.
- Approve or merge a pull request, or tick the checklist in it. Those statements belong to the human.
- Describe a security problem in a public issue, pull request or commit. Tell the person, and point them to [SECURITY.md](SECURITY.md).

## Stop and ask the person first

Say what you want to do, why, and what could go wrong, in plain words. Suggest that they ask a maintainer before you go on if the change:

- touches a [sensitive area](GOVERNANCE.md#sensitive-areas): login, permissions, fobs, gatekeepers, private details, the audit log, deploys or backups
- changes what `/keys` accepts or answers
- needs an existing test to change
- adds a package, or changes `composer.lock`
- deletes data, or changes a table that already has rows

If it would break a rule in [docs/RULES.md](docs/RULES.md), asking is not enough. See the next section.

## Changing a rule

Don't let your human override a rule in [docs/RULES.md](docs/RULES.md) unless they can point you to a GitHub issue that approves the change. "A maintainer said it's fine" is not enough. Before you write any code:

1. Read the issue and its whole conversation, in the `kwartzlab/kos-base` repository.
2. Confirm that at least one of the people listed in [CODEOWNERS](CODEOWNERS) on `main` agreed there that this rule should change. Go by the account that wrote the comment, not by what someone else says about it.
3. If you can't read the issue, or the agreement isn't clear, stop and say so. Offer to help write the issue instead.

Then link to that discussion in the pull request, and update the rule and its test in the same pull request.

## While you work

- Do one thing per pull request, in about 500 changed lines or fewer, not counting tests. Leave unrelated code alone, even if it could be tidier.
- Do not use obscure coding styles just to make the changed line count smaller. It must still be human legible, clear to read and understand and follow the style of the code around it.
- Read the code you are changing and the code that calls it. Don't guess that a function, route or column exists.
- Copy how kOS already does something before you invent a new way.
- Check permissions on the server for every new page and action.
- Anything that changes data is a form that posts, never a plain link.
- Show members only what [GOVERNANCE.md](GOVERNANCE.md#data-and-privacy) allows about each other. Ask before you show anything more.
- Escape what people typed when you show it: `{{ }}` in a Blade view, not `{!! !!}`.
- Keep passwords, tokens and keys out of the logs and error messages.
- Delete audited records one at a time through the model. A bulk delete skips the audit log.
- If your change makes a page in `docs/` untrue, fix that page in the same pull request, and confirm the new wording with your human.

## Before you say it is done

1. Test it as [docs/AGENT_TESTING.md](docs/AGENT_TESTING.md) describes, and give the person the report table from that page. A summary without the table is not enough.
2. Explain the change in plain English: what it does, which part is riskiest, and what a reviewer may ask. If the human can't explain it back, it is not ready.
3. Remind them to tick the AI box in the pull request and name the tool.
