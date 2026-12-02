# Contributing to kOS

kOS (kwartzlab OS) runs the kwartzlab makerspace: member records, key-fob access, tool authorizations and entry logs. A bug here can lock people out, leave a door open or expose someone's private details, so we keep things simple, clear, secure and safe.

The agreement every contributor works under is [GOVERNANCE.md](GOVERNANCE.md). Please read it first. This file is the practical "start here".

## Before you start

1. Read [GOVERNANCE.md](GOVERNANCE.md) and the [Spirit of Collaboration](COLLABORATION.md).
2. This repository is open. Anyone is able to log issues and create PRs. If you want to be a consistent developer, a code reviewer, or otherwise need repository level features, please ask a maintainer to join the kos-developers group.
3. Consider joining the team Slack channel (#team-IT). Say hello, and ask to be added to the private developers channel, #project-kos-devs. If you aren't on our Slack, reach out through kwartzlab.ca to say hello.

## Set up your environment

The Docker development environment is the standard. Setup steps live in [The README](README.md).

Use synthetic data only. Never put production data on your machine or paste it into an AI tool.

## Making a change

1. Open or pick an issue for anything bigger than a small fix, so others can weigh in early.
2. Branch from `main`. Keep one purpose per pull request. Above roughly 500 changed lines (not counting lockfiles, generated files and tests), expect to be asked to split it.
3. Test locally first and add or update tests. Say in the PR description how you tested and why that is enough. Hardware-dependent code (such as code that intersects with our custom RFID gatekeepers) is exempt from automated tests but not from a description of how it was checked.
4. If an AI tool helped, tick the AI box in the PR template and name the tool or model there. You still own every line.
5. Open the pull request. CI preflight must pass, and someone other than you must review it.

Merging to `main` deploys to production automatically, so merge only what you are ready to have live.

## Sensitive areas

Changes to authentication, access control, private member data, privileged reports, audit logs, the deploy pipeline or backups need two reviewers, one of them a maintainer, and a heads-up to the board before merge. See GOVERNANCE.md for the full list.

## Larger changes

A new framework, library or language, a refactor of a core area, an infrastructure change or a change to an established member workflow needs a short decision record first. See [docs/decisions](docs/decisions/README.md).

## Questions

Ask in #team-IT or open a GitHub issue. Be kind and respectful.
