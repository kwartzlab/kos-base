# kOS documentation

Start with the [overview](overview.md). It explains what kOS does in plain language, for anyone. To set up a development copy, use the [main README](../README.md).

For developers, in a good reading order:

| Page | What it covers |
| --- | --- |
| [Technology](architecture/technology.md) | What kOS is built with, how the code is organized, and where to read more |
| [Data model](architecture/data-model.md) | Members, doors, tools, teams and forms, how status changes, and what is audited |
| [Request flow](architecture/request-flow.md) | How pages, forms, API calls and scheduled jobs run, and where to add new code |
| [Access control](architecture/access-control.md) | Login, roles, tool authorizations, and how doors and tools stay in sync |
| [Gatekeepers](architecture/gatekeepers.md) | What the devices on doors and tools do with data from kOS, and what they send back |
| [Integrations](architecture/integrations.md) | Slack, email, calendar, photos, and the API for other programs |
| [Deployment](architecture/deployment.md) | Local development, tests, what happens after a merge, and how to undo it |

Before you open a pull request, read the [rules for kOS](RULES.md): what it must always do, how to test it, and when to update these pages. AI tools also follow [Testing kOS with an AI tool](AGENT_TESTING.md).

[Decision records](decisions/README.md) are for the reasons behind larger changes. None has been written yet.

These pages describe the code on the same branch as they are. If a page and the code disagree, trust the code, and please correct the page.
