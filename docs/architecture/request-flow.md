# Request flow

This page follows a web page, a form submission, an API call and a scheduled job through the code, and shows where to add new code. It is for developers who know PHP and want to find their way around kOS.

## The main ways in

kOS is a Laravel application, organized as models, views and controllers; [Technology](technology.md#how-the-code-is-organized) explains that and links to the Laravel documentation. [bootstrap/app.php](../../bootstrap/app.php) is the starting point: it loads the route files and sets the middleware (code that runs around a request) for each group of routes. Single routes can add more. This diagram shows the main ways in.

```mermaid
flowchart LR
    browser["Browser"] --> web["routes/web.php"]
    device["Gatekeeper"] --> web
    client["API client"] --> api["routes/api.php"]
    clock["Scheduler or a person at a terminal"] --> console["routes/console.php and app/Console/Commands"]
    web --> controllers["app/Http/Controllers"]
    api --> apicontrollers["app/Http/Controllers/Api"]
    controllers --> models["app/Models"]
    apicontrollers --> models
    console --> models
    models --> db[("Database")]
```

There is no separate service layer for most features. Controllers hold the application logic and work with the models directly. The exceptions are small: [app/Services/Slack](../../app/Services/Slack), [app/Support](../../app/Support), [app/Charts](../../app/Charts) and [UserStatusTrait](../../app/Traits/UserStatusTrait.php).

## A web page

1. Laravel matches the address in [routes/web.php](../../routes/web.php), where routes are grouped by feature.
2. Middleware runs. Besides Laravel's own, every web route gets [HttpsProtocol](../../app/Http/Middleware/HttpsProtocol.php), which redirects to HTTPS in production, and [CheckUserStatus](../../app/Http/Middleware/CheckUserStatus.php), which logs out members who are no longer active or on hiatus.

   Routes add their own: `auth` requires a login, and `can:` followed by a gate name requires a permission. Laravel runs `auth` early, before those two, and `can:` last. Some controllers check permission themselves instead. [Access control](access-control.md) explains the gates.
3. The controller method loads models and returns a Blade view from [resources/views](../../resources/views). Most pages extend the AdminLTE layout, a ready-made admin theme (see [Technology](technology.md#what-we-use)).
4. Actions that save data usually redirect back with a success or error message. Buttons that work without reloading the page get a small JSON answer.

Gatekeepers have an API of their own, but it is in `routes/web.php`, not with the API routes. [KeysController](../../app/Http/Controllers/KeysController.php) checks each device.

## A form submission

The form system is kOS's own code, not a Laravel package. A form is put together on [its builder page](../../resources/views/forms/formbuilder.blade.php), and its questions are stored in the database, not written into a page. A few small browser libraries help with the details: Summernote for formatted text, Inputmask for phone numbers, dates and postal codes, and jQuery UI for putting questions in order. [FormsController](../../app/Http/Controllers/FormsController.php) shows a form from its stored questions, and `FormsController::save` handles every submission. A form marked as a **special form** runs extra code. The only special form with code behind it is the membership application, `new_user_app`, which a logged-in member fills in together with an applicant. Its contact fields are not among the stored questions: they are written into [its own view](../../resources/views/forms/special/new_user_app.blade.php) and handled by name in `save`.

This diagram shows what happens when a form is submitted, in order.

```mermaid
flowchart TD
    submit["Member submits the form"] --> validate["Check required answers"]
    validate --> actions["Run any actions stored with the form"]
    actions --> special{"Membership application?"}
    special -- yes --> user["Prepare the applicant's record"]
    user --> status["Add an applicant row to user_statuses"]
    status --> mail["Email members, admins and the applicant"]
    mail --> slack["Post to the applicants channel in Slack"]
    slack --> save["Save the form submission"]
    special -- no --> save
    save --> outbox["Add an outbox entry"]
    outbox --> done["Redirect with a success message"]
```

## An API call

Routes in [routes/api.php](../../routes/api.php) are served under `/api`. They are for other programs, not for kOS's own pages.

1. A limit of 60 requests a minute applies, set in [AppServiceProvider](../../app/Providers/AppServiceProvider.php).
2. [ApiTokenAuth](../../app/Http/Middleware/ApiTokenAuth.php) checks the client's token. Only `/api/public-info` works without one; it gives an approximate count of active members.
3. A controller returns JSON. Most are in [app/Http/Controllers/Api](../../app/Http/Controllers/Api); `/api/public-info` uses [PublicInfoController](../../app/Http/Controllers/PublicInfoController.php). Errors are JSON too.

The API is read-only, with one exception: a client can mark an outbox entry as processed or failed. [Integrations](integrations.md) describes what clients use it for.

## A scheduled job

[routes/console.php](../../routes/console.php) schedules two artisan commands (Laravel's command-line tasks), in the America/Toronto time zone:

| When | Command | What it does |
| --- | --- | --- |
| Daily at 1:00 | `process:userstatus` | Applies member status changes that have come due |
| 1st of the month, 00:05 | `generate:recentmembersemail` | Emails the administrators a list of active members with more than three door records in the past month. It counts every record, refused ones too, not visits |

Both are PHP classes in [app/Console/Commands](../../app/Console/Commands). They run inside kOS and use the same models as the webapp, and the status job shares its rules with the webapp through `UserStatusTrait`. They do not go through the API, and they do not need to: calling it would add a token and a network request to reach the same code.

**Changes made by a command are not in the audit log**, because `console` is `false` in [config/audit.php](../../config/audit.php). That includes the status changes the nightly job makes. The job lists them in `storage/logs/userstatusupdates.log` instead.

Laravel's scheduler only runs if something outside the application starts it every minute, normally cron. That setup is not in this repository, so it has to exist on the server. **To be confirmed:** production is believed to use cron. The Docker development environment does not start the scheduler. To run a job locally, call its command by hand.

The other commands in that folder are run by a person when needed: managing API tokens and member flags, sending application emails again, rebuilding photo thumbnails, and one-time data fixes. `php artisan list` shows them all.

Queued work, such as the emails to members about an application, runs immediately during the request, unless the server sets `QUEUE_CONNECTION` to a real queue, which also needs a worker running. See [config/queue.php](../../config/queue.php).

## Where to add new code

**A page that only some roles can see**

1. Add a method to a controller in `app/Http/Controllers`, and a view in `resources/views`.
2. Add the route to `routes/web.php`, inside a group with the `auth` middleware, and add `can:` with the gate's name.
3. If no existing gate fits, define one in `AppServiceProvider::bootAuth`, and add its permission to [config/acl.php](../../config/acl.php) so that it can be given to a role. Then give it to a role in the webapp; until then, only superusers see the page. For an administration page, add the permission to the `does-admin` gate too, which controls the menu's Administration heading.
4. Add a menu entry to [config/adminlte.php](../../config/adminlte.php), with the same gate under `can`, so that it is hidden from everyone else.
5. If it is an administration page, add it to the list in [PermissionsTest](../../tests/Feature/Http/PermissionsTest.php).

**Other additions**

| To add | Put it in |
| --- | --- |
| An API endpoint | `app/Http/Controllers/Api`, and `routes/api.php` with the `api_token` middleware |
| A report | `ReportsController`: a method, and an entry in `index` with its own gate. Then a route with `can:` and the same gate |
| A scheduled job | A command in `app/Console/Commands`, and a line in `routes/console.php` |
| A table or column | A new migration in `database/migrations`, and the model in `app/Models` |
| A setting specific to kOS | [config/kwartzlabos.php](../../config/kwartzlabos.php) |

## Good to know before changing this

- **The application form does its work in one request, without a database transaction.** The applicant, emails and Slack post all come before the submission is saved. If an email or the Slack request raises an error, the applicant already exists but the submission does not, and the form cannot simply be sent again. A refusal that Slack sends in its reply is not noticed at all.
- **Record ids in addresses must be numbers.** `AppServiceProvider` lists the route parameter names this applies to. An address with a non-numeric id gives "not found" before any controller runs. The photo page is the exception: it also accepts `new`.
- **Laravel's default settings fill the gaps.** Laravel's own files in [config](../../config) hold mostly what kOS changes, so a setting missing from them usually means the framework's default, not an error. A few are set on purpose to differ from Laravel's: cache and sessions are kept in files, and queued work runs at once.
- **Time differences can be negative.** Carbon's `diffInMinutes`, `diffInDays` and similar methods give a negative number, often with decimals, when the other time is in the past. Pass `true` as the second argument to get a plain length of time, as `GatekeepersController` does. Otherwise a check such as "offline for more than 15 minutes" can silently never be true.
- **A status change can be applied by a request or by the nightly job.** Both use `UserStatusTrait`, so change the behaviour there and not in one caller. The membership application is separate: it sets `applicant` itself.
