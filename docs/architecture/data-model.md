# Data model

This page describes the main things kOS stores, how they relate, how a member's status changes over time, and which changes are written to the audit log. It is for developers who are about to read or change the models or the database.

## The application enforces the relationships, not the database

The [migrations](../../database/migrations) declare a single foreign key, from the form submission outbox to form submissions. Every other relationship exists only as a method on an Eloquent model in [app/Models](../../app/Models), or as a query in a controller. The database will accept a row that points at a member who does not exist, and, apart from that one key, deleting a record does not clean up the rows that refer to it unless a controller does so.

Many columns use `0` for "none": a gatekeeper with no team, an authentication whose fob is unknown, or a status change made by kOS itself and not by a person.

## Members

A **member** is a row in `users`, whatever their status: applicants and people who have left are rows too. [User](../../app/Models/User.php) is also the login account. This diagram shows the tables that describe a member.

```mermaid
erDiagram
    users ||--o{ user_statuses : "has dated"
    users ||--o{ user_flags : "is marked with"
    users ||--o{ user_certs : "holds"
    users ||--o{ user_skills : "lists"
    users ||--o{ user_socials : "links to"
    users ||--o{ user_roles : "is given"
    user_statuses {
        string status
        datetime created_at "effective date"
    }
```

The `users` row holds identity, contact details, a photo name, notes and key dates such as admission. Flags are on/off switches, such as `keys_disabled`, listed in [config/kwartzlabos.php](../../config/kwartzlabos.php). Roles decide most of what a member may do in the webapp, and are covered in [Access control](access-control.md).

## Doors and tools

A **gatekeeper** is a device that controls a door or a tool. This diagram shows how members, fobs and gatekeepers connect.

```mermaid
erDiagram
    users ||--o{ keys : "carries"
    users ||--o{ authorizations : "is granted"
    gatekeepers ||--o{ authorizations : "is covered by"
    users |o--o{ authentications : "is matched to"
    keys |o--o{ authentications : "is used in"
    gatekeepers ||--o{ authentications : "reports"
    gatekeepers ||--o| gatekeeper_statuses : "last reported"
```

Two of these names are easy to misread:

- `authorizations` records **who may use which tool**. It has nothing to do with webapp permissions.
- `authentications` records **fob use reported by gatekeepers**. It has nothing to do with logging in to the webapp.

A **key** is a fob. Each fob belongs to one member at a time, and removing it from a member deletes its row. Past records of its use keep the member they were matched to.

A gatekeeper has a type (doorway, tool lockout or training module) and can be marked as a *default* gatekeeper, which means it accepts every active member whose fobs are not disabled, and no authorizations are needed. A gatekeeper can also borrow another one's authorizations through its `shared_auth` column, so that identical tools share one list.

## Teams and training

This diagram shows how teams look after tools and how training is requested.

```mermaid
erDiagram
    teams |o--o{ gatekeepers : "looks after"
    teams |o--o{ team_assignments : "is made up of"
    users ||--o{ team_assignments : "serves through"
    gatekeepers |o--o{ team_assignments : "has trainers and maintainers in"
    users ||--o{ team_requests : "asks through"
    gatekeepers ||--o{ team_requests : "is the subject of"
    teams |o--o{ team_requests : "receives"
    team_assignments {
        int gatekeeper_id "0 for team-wide roles"
        string team_role "lead, trainer, maintainer and others"
        string status "new or active"
    }
```

A **team assignment** gives a member a role, normally on a team. Trainer and maintainer assignments also name one gatekeeper. A new trainer assignment waits with status `new` until someone with the `manage-teams` permission approves it. The team roles are listed in [config/kwartzlabos.php](../../config/kwartzlabos.php).

When an approved trainer passes a training request, [TeamsController::training_pass](../../app/Http/Controllers/TeamsController.php) adds the authorization for that tool, if the member does not have it yet.

## Forms

This diagram shows how a submitted form is stored.

```mermaid
erDiagram
    forms ||--o{ form_submissions : "is filled in as"
    users ||--o{ form_submissions : "submits"
    users |o--o{ form_submissions : "is the subject of"
    form_submissions ||--o| form_submission_outbox : "queues"
```

A form's questions are JSON on the form, and each submission keeps its own copy of the question labels with the answers. The outbox lets outside programs collect new submissions; see [Integrations](integrations.md).

## How a member's status changes

Status is stored twice, so that kOS can show how someone got to where they are and plan changes ahead:

- `users.status` is the status **now**. Almost all code reads this one.
- `user_statuses` is the **dated history**, including changes planned for the future. Its `created_at` column is the date the change takes effect, not the date it was entered.

To change someone's status, add a row to the history. If you change only `users.status`, the nightly job sets it back to what the history says.

The membership application writes both when it creates an applicant. After that, [UserStatusTrait](../../app/Traits/UserStatusTrait.php) keeps them in step. It finds the latest history row dated today or earlier and, if it differs from `users.status`, copies it across. It also records the admission date when an applicant becomes active, and the withdrawal date when a member leaves. It runs in two places: straight after an administrator records or deletes a change in [UsersController::update_status](../../app/Http/Controllers/UsersController.php), and every night at 1:00 for everyone, in the [process:userstatus](../../app/Console/Commands/ProcessUserStatusUpdates.php) command.

This diagram shows the usual path, which is not a rule: apart from `applicant`, an administrator can choose any status.

```mermaid
stateDiagram-v2
    state "applicant" as applicant
    state "active" as active
    state "hiatus" as hiatus
    state "suspended" as suspended
    state "left (four statuses)" as left
    state "applicant-denied or applicant-abandoned" as closed
    [*] --> applicant : application submitted
    applicant --> active : approved
    applicant --> closed : not proceeding
    active --> hiatus : start date
    hiatus --> active : end date
    active --> suspended
    suspended --> active
    active --> left
    left --> applicant : re-applies (some)
    closed --> applicant : re-applies (some)
```

The four statuses for having left are `inactive`, which the webapp shows as "Withdrawn", `inactive-abandoned`, `inactive-in-memoriam` and `terminated`. [Access control](access-control.md#what-a-status-change-does) lists what each status allows. Some people who have left, or whose application was abandoned, can apply again and keep their old record.

### Example: a hiatus

1. An administrator enters a start date and an end date. kOS writes two history rows: `hiatus` on the start date and `active` on the end date.
2. If the start date is today or earlier, and the end date is still to come, `users.status` becomes `hiatus` at once. If the start date is in the future, the nightly job makes the change on that day.
3. While on hiatus, the member's fobs are left out of the lists kOS sends to doors and tools. The member can still log in to the webapp, and their fobs and tool authorizations stay on record.
4. On the end date the nightly job sets the member back to `active`, and their fobs are included again, unless they have been disabled.

## What is audited

Models that implement `Auditable`, from the laravel-auditing package, write a row to `audits` when a record is created, changed or deleted through the model: what changed, who did it and when. The ones in use are members and their statuses, flags, certifications and roles; roles and permissions; fobs; gatekeepers; authorizations; teams, team assignments and training requests; and forms and submissions.

Changes made by artisan commands are not audited. When the nightly job applies a planned status change, `audits` has the entry from when an administrator recorded the plan, but none for the day `users.status` changed. See [Request flow](request-flow.md#a-scheduled-job).

Settings are in [config/audit.php](../../config/audit.php).

## Good to know before changing this

- **`created_at` does not say when a row was saved** in `user_statuses`, where it is the effective date, or in `authentications`, where it is the time the device recorded. If two status rows have the same effective date, the code does not define which one wins.
- **Training on a tool that shares authorizations has no effect by itself.** Passing the request adds an authorization for the requested tool, but that tool's fob list is built from the other gatekeeper's authorizations.
- **Work with audited records one at a time.** Load the record, then save or delete it.
- **Some tables are not used by any feature.** `training_sessions`, `training_attendees` and `reports` have models that nothing else refers to. `trainers` is an older table; trainers are now team assignments. Treat these as incomplete, not abandoned: they will most likely be reworked to fit how we work now, and then used.
- **The `jobs`, `failed_jobs` and `sessions` tables do exist.** Migrations create them, and production has them. Comments in [config/queue.php](../../config/queue.php) and [config/session.php](../../config/session.php) say that kOS does not have the first and last of these.
- **The hiatus date columns on `users` are not kept up to date.** Only the one-time import command [generate:userstatus](../../app/Console/Commands/GenerateUserStatus.php) reads them. Use the status history.
