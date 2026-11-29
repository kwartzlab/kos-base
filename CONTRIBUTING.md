# Contributing to kOS

kOS (kwartzlab OS) runs the kwartzlab makerspace: member records, key-fob access, tool authorizations and entry logs. A bug here can lock people out, leave a door open or expose someone's private details, so we keep the rules few and the safeguards real.

The agreement every contributor works under is [GOVERNANCE.md](GOVERNANCE.md). Please read it first. This file is the practical "start here".

## Before you start

1. Read [GOVERNANCE.md](GOVERNANCE.md) and the [Spirit of Collaboration](COLLABORATION.md).
2. Ask a maintainer for repository access by joining the kos-developers group within the kos-base project if you do not already have it.
3. Join the team Slack channel (#team-IT), say hello, and ask there to be added to the private developers channel, #project-kos-devs.

## Set up your environment

The Docker development environment is the standard. Setup steps live in [The README](README.md).

Use synthetic data only. Never put production data on your machine or paste it into an AI tool.

## Making a change

1. Open or pick an issue for anything bigger than a small fix, so others can weigh in early.
2. Branch from `main`. Keep one purpose per pull request. Above roughly 500 changed lines (not counting lockfiles, generated files and tests), expect to be asked to split it.
3. Test locally first and add or update tests. Say in the PR description how you tested and why that is enough. Hardware-dependent code is exempt from automated tests but not from a description of how it was checked.
4. Sign off every commit (`git commit -s`) to certify the Developer Certificate of Origin: you wrote it, or have the right to contribute it, under the project license.
5. If an AI tool helped, add an `Assisted-by: <tool or model>` trailer to the commit and tick the AI box in the PR template. You still own every line.
6. Open the pull request. CI preflight must pass, and someone other than you must review it.

Merging to `main` deploys to production automatically, so merge only what you are ready to have live.

## Sensitive areas

Changes to authentication, access control, private member data, privileged reports, audit logs, the deploy pipeline or backups need two reviewers, one of them a maintainer, and a heads-up to the board before merge. See GOVERNANCE.md for the full list.

## Larger changes

A new framework, library or language, a refactor of a core area, an infrastructure change or a change to an established member workflow needs a short decision record first. See [docs/decisions](docs/decisions/README.md).

## Questions

Ask in #team-IT or open a GitHub issue. Be kind and assume good intent.
