# kOS in plain language

This page explains what kOS does, who uses it and what its main parts are. It is for anyone new to the project, and you do not need to know any code.

## What kOS does

kOS (KwartzlabOS, pronounced "chaos") is the system behind the kwartzlab makerspace. It keeps four things in one place:

- **Who the members are**, from their application to the day they leave.
- **Who can get in.** Members open doors by tapping a fob, and kOS decides whose fobs are active at any time.
- **Who can use which tools.** Some tools stay locked until an authorized member taps in and takes responsibility.
- **What happened.** kOS records fob use, and keeps a log of changes to member and access records.

People use kOS through the **kOS webapp**, which they log in to with a browser. It is separate from kwartzlab's public website, [www.kwartzlab.ca](https://www.kwartzlab.ca).

Because it controls doors and holds private details, mistakes matter. [GOVERNANCE.md](../GOVERNANCE.md) explains how the project handles that.

## Who uses it

| Who | What they use it for |
| --- | --- |
| Members | See the dashboard, member directory, teams and tools; keep their own profile up to date |
| Trainers | Manage who may use the tool they train people on |
| Team leads | Look after their team, propose trainers and choose maintainers for its tools |
| The board and other administrators | Look after member records, fobs, teams, doors, tools, roles, processes, and reports |
| Doors and tools | Ask kOS whose fobs to accept, and report their use |
| Other programs | Various integrations with other automations, such as Slack, the membership coordinator's program, member application forms and more |

Every member who can log in can use the non-privileged pages. Anything more depends on the roles they have been given and on their place within a team.

## The main parts

This diagram shows the main parts of kOS and what is connected to it.

```mermaid
flowchart LR
    people["Members and administrators"] --> pages
    devices["Doors and tools"] <--> apis
    programs["Other programs"] <--> apis
    timer["Timer"] --> jobs
    subgraph kos["kOS"]
        pages["Webapp pages"] --> code["Shared code and rules"]
        apis["APIs"] --> code
        jobs["Scheduled jobs"] --> code
    end
    code <--> db[("Database")]
    calendar["Google Calendar"] --> code
    code --> slack["Slack"]
    code --> email["Email"]
```

- **The webapp pages** are what people see and use in their browser.
- **The APIs** are how doors, tools and other programs talk to kOS. An API is a way in for programs instead of people.
- **The database** holds the records.
- **Scheduled jobs** run by themselves at set times. The nightly job applies membership changes on the day they are due, and a monthly job emails an activity list to the administrators. They are part of kOS and use the same code as the webapp.
- **Doors and tools** each have a small device, called a gatekeeper. It keeps its own copy of the accepted fobs, which it gets from kOS about every 5 minutes. The software for the gatekeepers (including firmware) is in separate projects; see [Gatekeepers](architecture/gatekeepers.md).
- **Other programs** are separate projects that use the kOS API. The [membership program](architecture/integrations.md#the-membership-program) posts form submissions, such as applications, to Slack for feedback, and helps the membership coordinator with emails and accounts.
- **Slack, email and Google Calendar** are outside services. kOS announces applicants on Slack, sends email, and shows upcoming events from the calendar (on the live system only).

## Three everyday examples

**Someone joins.** A member fills in the application form together with the applicant. kOS creates a record for the applicant, emails the members and administrators, and announces it on Slack. If the application is approved, an administrator changes the person's status to active and gives them a fob.

**Someone learns to use a tool.** A trainer for that tool teaches them, then authorizes them on the tool's page in kOS. The next time the tool asks kOS for its list, the member's fob is on it.

**Someone takes a break.** An administrator records a hiatus with a start and an end date. During it, kOS leaves the member's fob off the lists it gives to doors and tools, but they can still log in to the webapp. When it ends, the nightly job makes them active again.

## Words you will see

| Word | Meaning |
| --- | --- |
| **Applicant** | Someone who has applied and is not yet a member |
| **Status** | Where someone stands: applicant, active, on hiatus, suspended, withdrawn, terminated or abandoned (plus a few others) |
| **Hiatus** | A planned break from membership, with an end date |
| **Fob** or **key** | The tag a member taps on a door or tool. The code says "key", most members call it a "fob". Both are equally valid and interchangeable. |
| **Gatekeeper** | The physical hardware device that controls access to one door or tool |
| **Lockout** | A gatekeeper that keeps a tool locked until an authorized member taps in |
| **Authorization** | Permission for one member to use one tool |
| **Authentication** | One recorded use of a fob. In this project it does not mean logging in to the webapp |
| **Role** | A set of kOS webapp permissions, such as those for the board |
| **Team** | A group of members who look after certain tools or areas of the lab |
| **Trainer** | A team member approved to train others on a particular tool |
| **Kiosk** | A touch screen used to give fobs to members |
| **Audit log** | A record of changes: who made them, and when |

## Not finished, or not in use

The [README](../README.md) lists a training system, maintenance requests and custom reports as in progress. Pages for asking for training, and for passing or failing a request, exist, but are not linked from the menu. There are no scheduled training sessions via kOS yet. All training coordination is managed via Slack as of 2026. Maintenance requests have no page. There are two fixed reports: member status and member activity.

## Where to go next

- **To set up kOS on your computer:** the [README](../README.md).
- **To see what kOS is built with:** [Technology](architecture/technology.md).
- **To make a change:** [CONTRIBUTING.md](../CONTRIBUTING.md), then [Request flow](architecture/request-flow.md).
- **To understand the records:** [Data model](architecture/data-model.md).
- **To understand doors, tools and permissions:** [Access control](architecture/access-control.md).
- **To report a security problem:** [SECURITY.md](../SECURITY.md). Please do not open a public issue.
