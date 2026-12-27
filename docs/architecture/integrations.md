# Integrations

This page covers the outside services and programs that kOS works with: what each is for, and where its code and settings are. It is for developers and for people who look after a kOS server.

Describes kwartzlab/kos-base main at 55bd205, 2026-12-24.

## At a glance

This diagram shows which way information travels between kOS and each service.

```mermaid
flowchart LR
    kos["kOS"] -- "applicant announcements" --> slack["Slack"]
    kos -- "email" --> mail["Mail server"]
    calendar["Google Calendar"] -- "upcoming events" --> kos
    kos <-- "submissions and status changes out, results back" --> client["API clients"]
    github["GitHub"] -- "deploy webhook" --> kos
    gatekeepers["Gatekeepers"] <-- "fob use and status in, accepted fobs out" --> kos
```

Secrets and server-specific values are read from the server's `.env` file through the files in [config](../../config). [.env.example](../../.env.example) lists many of them, without real secrets. Gatekeepers are covered in [Access control](access-control.md), and the deploy webhook in [Deployment](deployment.md).

## Slack

kOS uses Slack in two ways.

**Announcing applicants.** When a membership application is submitted, [KosBot](../../app/Services/Slack/KosBot.php) posts the applicant's name and the date to one channel. It uses a small client of our own, [Slack](../../app/Services/Slack/Slack.php), which only sends messages.

**Inviting new members.** When an administrator records a change to `active` for an applicant or a former member, kOS can email them an invitation. The link in it leads back to kOS, which checks that the person is an active member and then forwards them to the Slack workspace's invitation page. This is off unless the server turns it on. The code is in `UsersController::update_status`, [SlackInvite](../../app/Mail/SlackInvite.php) and [SlackInviteRequest](../../app/Http/Requests/SlackInviteRequest.php).

Settings for both are in the `slack` section of [config/services.php](../../config/services.php).

## Email

Email goes out through SMTP unless the server's `.env` sets `MAIL_MAILER` to another of Laravel's mailers. The default is in [config/mail.php](../../config/mail.php). kOS sends:

| Email | Sent to | When |
| --- | --- | --- |
| [MemberApp](../../app/Mail/MemberApp.php) | The members' and the administrators' addresses, as separate copies | A membership application is submitted |
| [MemberAppInterviewConfirmation](../../app/Mail/MemberAppInterviewConfirmation.php) | The applicant | A membership application is submitted |
| [SlackInvite](../../app/Mail/SlackInvite.php) | The member | An administrator records their change to `active`, as described above |
| [RecentMembers](../../app/Mail/RecentMembers.php) | The administrators' address | Monthly, from the [scheduler](request-flow.md#a-scheduled-job) |
| Password reset | The member | They ask for it; this is Laravel's standard email |

The members' copy of an application leaves out some contact details that the administrators' copy includes. The addresses for both copies are in [config/kwartzlabos.php](../../config/kwartzlabos.php), not in `.env`. If one is empty, that copy is skipped and a warning is logged.

Templates are in [resources/views/emails](../../resources/views/emails), except the password reset, whose text is Laravel's own. The shared layout of the password reset and the applicant's confirmation is in [resources/views/vendor/mail](../../resources/views/vendor/mail). For local testing, the [README](../../README.md#test-email) suggests a test mailbox that never delivers anything.

## Google Calendar

The dashboard lists events from the next 14 days of one Google calendar, up to nine days that have events. kOS only reads the calendar. [DashboardController](../../app/Http/Controllers/DashboardController.php) asks for the events each time the dashboard is opened, but only in the `production` environment. Everywhere else the list is empty.

The calendar is set in [config/google-calendar.php](../../config/google-calendar.php).

## File storage

The only files kOS stores for its users are photos of members, teams and gatekeepers. [ImageController](../../app/Http/Controllers/ImageController.php) saves each upload to the server's own disk, in several sizes.

[config/filesystems.php](../../config/filesystems.php) also defines an S3 disk, but nothing in the application code uses it.

## The API and its clients

Other programs can collect information from kOS through the API. The commit that added the member and outbox endpoints, [4131587](https://github.com/kwartzlab/kos-base/commit/4131587), describes it as "controllers and endpoints needed for membership coordinator slack app". Those programs are not in this repository.

A client can read:

- basic member details
- form submissions
- member status changes, past and upcoming
- the outbox

### The outbox

The **outbox** is a to-do list of form submissions for an outside program. Each submission adds one entry to `form_submission_outbox`. kOS sends nothing by itself; the client asks for work. This diagram shows one round.

```mermaid
sequenceDiagram
    participant F as FormsController
    participant O as form_submission_outbox
    participant A as Outbox API
    participant C as API client
    F->>O: Add an entry for a new submission
    C->>A: Ask for the next entry
    A->>O: Oldest unprocessed entry
    A-->>C: The submission and its answers
    Note over C: Does its work
    C->>A: Report success or an error
    A->>O: Mark processed, or store the error
```

An entry that failed is held back for five minutes and then offered again, for as long as it keeps failing. The code is in [FormSubmissionOutboxController](../../app/Http/Controllers/Api/FormSubmissionOutboxController.php).

### Tokens

Give each client its own API token. An administrator with access to the server manages them with the `api-token:` artisan commands. The check is in [ApiTokenAuth](../../app/Http/Middleware/ApiTokenAuth.php).

## Files loaded from other sites

Pages load some scripts, styles and fonts from public hosts, including cdnjs and Google Fonts, in the visitor's browser. Most shared ones are listed under `plugins` in [config/adminlte.php](../../config/adminlte.php). The Google Fonts stylesheet is in the [AdminLTE master template](../../resources/views/vendor/adminlte/master.blade.php), and some views add their own.

## Good to know before changing this

- **Slack and email run inside the request that causes them.** Queued emails do too, unless the server sets `QUEUE_CONNECTION` to a real queue. A slow service makes the person submitting an application wait, and one that fails can leave the application half saved. See [Request flow](request-flow.md#good-to-know-before-changing-this).
- **The calendar is asked during the dashboard request**, and `DashboardController` does not handle an error from it.
- **The invitation email is sent when the change is recorded, not when it takes effect.** The link does not work until the member's status is `active`, so a change dated next week sends a link that is refused until then.
- **Outbox entries are offered one at a time, but not reserved.** Two clients that ask at the same moment get the same entry.
- **`.env.example` lists settings for a mailing list feature that has no code on `main`.** Setting them has no effect.
