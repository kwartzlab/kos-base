# kOS Care and Feeding

This is the short agreement every kOS developer works under: what we protect, who decides, and how a change reaches production.

kOS, kwartzlab OS, is a nexus for kwartzlab's data and member automation: member register and records, key-fob access, tool authorizations, and entry logs for hundreds of members. A bug can lock people out, leave a door open or expose someone's private details, so we focus on simplicity, clarity, and security and proceed with caution instead of haste.

## Principles

1. **Safety and privacy come before features.** The board may pause feature work to fix anything that affects access to the space, member safety or private data.
2. **Two humans on every change.** An author and a different reviewer. Nothing reaches production on one person's say-so.
3. **No single points of failure.** At least two maintainers can review and deploy, and what they know lives in the repository, not in anyone's head.
4. **Small, reversible steps.** Merging to main deploys to production, and door controllers pick up changes within minutes, so keep each change small and be ready to revert it.
5. **Production changes only through deploys.** Nobody edits code directly on a production server, even with shell or sudo access: the next merge overwrites it and can break the system. Shell access is for diagnosis, and its history is kept as part of the audit trail.
6. **Be kind and patient.** kOS is a community project and a labour of love. Everyone is working to improve kwartzlab as a whole, but sometimes in different time scales.

TODO: An escalation path for small or emergency changes.

## Roles

| Role | Who | Decides |
| --- | --- | --- |
| Board of directors | kwartzlab board | Organizational needs and safety priorities; may pause feature work if concerned; may veto a new maintainer |
| Maintainers | Named in the repository's CODEOWNERS file | Approve merges, run deploys, steward the decisions in this document |
| Contributors | Anyone with repository access who has agreed to this document | Open issues and PRs, review each other's work, shape the roadmap with the maintainers |

A contributor becomes a maintainer when an existing maintainer nominates them on the strength of their reviews and the board is informed. The board can veto the appointment, and may name an interim maintainer if one is absent for an extended period. Nobody adds themselves to CODEOWNERS; existing maintainers add new ones after informing the board.

Notices to the board go to git-issues@kwartzlab.ca. Sign-offs and vetoes remain the board's decision.

## How a change ships

1. **Start with an issue** for anything bigger than a small fix, so others can weigh in early.
2. **One purpose per PR, kept small.** If more than 500 changed lines, expect to be asked to split it. This line count excludes lockfiles, generated files and the automated test suite, so thorough tests are never a reason to trim a PR.
3. **Test it locally first.** The Docker dev environment is the standard. Hardware-dependent code is exempt from automated tests but not from a description of how it was checked.
4. **Tests and a testing note.** Add or update tests, and say in the PR description how you tested and why that is enough.
5. **All CI tests and checks must pass.** No merging on red.
6. **Review by someone other than the author.** Changes to [sensitive areas](#sensitive-areas) need two reviewers, one a maintainer.
7. **Merge means deploy.** Main deploys to production automatically after CI, so merge only what you are ready to have live, and revert first and diagnose second if something looks wrong.

## Sensitive areas

Changes here need two reviewers (one who is a maintainer) and a heads-up -- but not necessarily a resolution or vote -- to the board before merge:

- How authentication and sessions behave, including any move to single sign-on
- Changes to access control: permission groups, key fobs, the Gatekeeper API and Gatekeeper firmware
- Private member data (what only the treasury and the board can see, such as email, phone, address and board notes), and any new place it is displayed. Members may see each other's preferred name, pronouns, photo, teams and training status, any other data made visible requires approval from the board.
- Privileged reports that query member activity. Every run must be recorded in the audit log, where the board can see it
- Anything that changes what the audit logs record or who can alter them, from server logs and bash history to records in SQL.
- The deploy pipeline, CI configuration and backups

## AI-assisted work

AI tools are allowed, and the person using them stays fully accountable.

- **Label it.** Tick the AI box in the PR template and name the tool or model there. The PR description becomes the merged commit's message, so the label stays in git. Reviewers may opt out of reviewing AI-assisted PRs.
- **A human owns it.** The author has read, run and understood every single line and can explain it in review if questioned.
- **Two humans still.** The person who prompted is the author and reviews first. A second person reviews before merge. AI never approves or merges its own work, and AI should not be exclusively used to review other AI work.
- **Keep private data out.** Never allow or provide a pathway for an AI tool to access production data, secrets or real member information of any kind.

## Data and privacy

- **Synthetic data by default.** The fake-data suite will grow to cover activity logs, training records and new applicants, so developers do not need production dumps.
- **No production data on personal machines.** If a real-shaped snapshot is needed, the board of directors must be involved.
- **If you find identifiable data,** delete it and tell the board.
- **Show members only what they expect.** Any feature showing other members more than preferred name, pronouns, photo, teams and training status needs board sign-off before production, and that set is never combined with entry times or Gatekeeper access data in a general report. Honor privacy flags, which override this list, and code defensively.
- **No payment data.** kOS stores membership status, not financial information. Keep it that way.

## Technology baseline

These are defaults, not dogma. We pick boring, supported tools and change them methodically and deliberately.

| Layer | Technology |
| --- | --- |
| Operating system | Ubuntu LTS |
| Languages | PHP for the main application; Python for the existing membership-coordinator systems and integrations, which fall under this document; C++ for embedded firmware such as the Gatekeepers |
| Framework | Laravel |
| Database | MySQL LTS |
| Source, CI and deploy | GitHub, CI preflight checks, deploy on merge |
| Local development | Docker; Production-like, and builds reliably on Linux, macOS and WSL |
| Style | Spaces, UNIX line endings; enforced by automated formatter |

Adding a framework, major library or another language, or replacing a layer, needs a decision record (see below). For the current exact versions see the composer.json and Dockerfile.

## Making decisions

| Size | Examples | How it is decided |
| --- | --- | --- |
| Small | Bug fix, copy or layout tweak | The PR review is the decision |
| Medium | New feature, schema change | Discussion on the issue; maintainers agree; the board is consulted if sensitive member data is involved |
| Large | New framework, library or language, refactor of a core area, infrastructure change, or a change to an established member workflow that needs a communication and rollout plan | A one-page decision record in the repo (context, options, choice, consequences), open for comment at least 7 days, then maintainers decide by consensus. If there is none, the board decides |

Sensitive-area rules apply on top of these sizes: even a small change to a sensitive area needs two reviewers and a heads-up to the board.

## Licensing and ownership

kOS is proposed to be released under the GNU Affero General Public License v3.0 (AGPL-3.0), so that anyone, including other makerspaces, can use and improve it, and improvements to a hosted version stay open to the community. This section takes effect once all existing contributors and the Society agree to it. TODO: Is this done yet? :)

The process for existing contributors to license their past work under the AGPL-3.0 is in [LICENSE-GRANT.md](LICENSE-GRANT.md).

- **Ownership.** Ben Brown wrote the original kOS under the MIT license, and other additions since are assumed to be the same. Our goal is to make the license explicit and obvious. Once complete, each contributor keeps the copyright in their own contributions and licenses them under the AGPL-3.0.
- **Attribution.** Copyright notices stay in the code. The git history is the record of who contributed, and a CONTRIBUTORS file in the repository credits everyone by name.
- **Affirmation.** Each pull request includes the author's affirmation, in the PR template, that they wrote the change or have the right to contribute it under this license. The PR description becomes the merged commit's message, so git keeps the record.
- **No relicensing.** Once transition to the AGPL3 is complete, the project stays under a license that keeps it open, and changing that requires agreement of all contributors.

## Agreement and changing this document

By contributing to kOS you agree to follow this document, its spirit of collaboration (COLLABORATION.md), and kwartzlab's own code of conduct (which is applicable to all members and guests in our spaces, including this virtual space). If you can no longer agree, please tell the maintainers or the board: either the rules change on good feedback, or you shouldn't submit further contributions.

Once ratified, this document lives in the repository as a Markdown file, `GOVERNANCE.md`, so changes to it go through the same PR review as code. Changes require approval from a board representative and two maintainers. We review it when a new board is elected, and whenever a maintainer or the board raises a concern.

This Governance policy was last reviewed: November 2026
