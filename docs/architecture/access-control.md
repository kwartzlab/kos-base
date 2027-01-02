# Access control

This page explains who can do what in kOS: logging in, webapp permissions, permission to use a tool, and how doors and tools learn whose fob to accept. It is for developers working on any of those. Changes here fall under the sensitive areas in [GOVERNANCE.md](../../GOVERNANCE.md#sensitive-areas).

## Two separate systems

kOS answers two different questions, with different tables and different code:

| Question | Decided by | Tables |
| --- | --- | --- |
| What may this person do **in the webapp**? | Roles and permissions, and for some pages the person's place on a team | `roles`, `role_permissions`, `user_roles`, `team_assignments` |
| Which **doors and tools** may this person use? | Member status, tool authorizations, and the gatekeeper's own settings | `users`, `user_flags`, `keys`, `gatekeepers`, `authorizations` |

A role never opens a door, and a tool authorization never opens a web page.

## Logging in

Members log in to the webapp with their email address and password, using Laravel's standard login. Accounts are created by the membership application, not by self-registration. The kiosk is a set of touch-screen pages for assigning fobs, which needs the `manage-keys` permission.

Only members whose status is `active` or `hiatus` stay logged in. The [CheckUserStatus](../../app/Http/Middleware/CheckUserStatus.php) middleware checks this on every web request and logs out anyone else, so once a suspension is in effect, the member's next click logs them out.

Programs that use the API identify themselves with a token instead; see [Integrations](integrations.md).

## Roles and permissions

A **role** is a named group of permissions, such as the seeded "BoD" role. A **permission** is a pair of an object and an operation, such as `users` and `manage`. A member can hold several roles, and has every permission that any of them grants.

This diagram shows how a permission check is answered.

```mermaid
flowchart LR
    check["Route, controller, view or menu asks a gate"] --> super{"Member has role 1?"}
    super -- yes --> allow["Allowed"]
    super -- no --> gate["Gate in AppServiceProvider"]
    gate --> query["User::is_allowed looks for object + operation in the member's roles"]
    query -- found --> allow
    query -- "not found" --> deny["Refused"]
```

The pieces are:

- [config/acl.php](../../config/acl.php) lists the permissions that the role editing page offers.
- [AppServiceProvider](../../app/Providers/AppServiceProvider.php) defines the **gates**, Laravel's named checks, such as `manage-users`. Most ask for one permission. `manage-users-keys` and `does-admin` pass if the member has any one of several.
- [RoleController](../../app/Http/Controllers/RoleController.php) is where roles are edited and given to members.

The role with id 1 is the superuser role. It passes every gate without needing any permissions. Only a superuser can open or change it, and kOS will not delete it or remove its last member. Nobody except a superuser can give themselves a role, or change a role they hold.

An email address, a password and a fob each let someone act as a member. So nobody can change those of a person who has a permission that they don't have. `User::can_change_sign_in_of()` decides this, for the member page and the kiosk. Disabling a person's fobs is always possible for someone with `manage-users`, so that a lost fob can be stopped quickly. Turning them on again follows the rule.

Some decisions are not about roles. Team leads can edit their own team, except for who leads it, and approved trainers can pass training requests for their own tool. Those checks are methods on [Team](../../app/Models/Team.php) and [Gatekeeper](../../app/Models/Gatekeeper.php), called from the controllers.

To add a page that only some roles can see, follow the steps in [Request flow](request-flow.md#where-to-add-new-code).

## Permission to use a tool

A **tool authorization** is a row in `authorizations` that links one member to one gatekeeper. A member gets one in either of two ways:

- An approved trainer for that tool marks their training request as passed. Members cannot make new requests: that feature was never finished and is turned off, so this covers only requests already in the database.
- An approved trainer for that tool adds it directly, from the tool's dashboard page.

Approved trainers can also revoke it there. Someone with the `manage-gatekeepers` permission can also add and revoke authorizations.

An authorization does not expire, and is not removed when the member's status changes. Instead, status is checked separately each time a gatekeeper asks for its list. See [What a status change does](#what-a-status-change-does).

## What a status change does

A status change decides whether someone's fob works and whether they can log in. It does not remove anything else:

| Status | Fob works | Can log in | Tool authorizations, team roles and webapp roles |
| --- | --- | --- | --- |
| Active | Yes | Yes | In use |
| On hiatus | No | Yes | Kept |
| Suspended | No | No | Kept |
| Withdrawn, abandoned, in memoriam or terminated | No | No | Still on record until someone removes them; see issue [#54](https://github.com/kwartzlab/kos-base/issues/54) |

Keeping them during a hiatus or a suspension is intended: the member picks up where they left off.

## How doors and tools stay in sync

Gatekeepers call kOS; nothing in this repository calls them. Each device identifies itself, and only devices whose status is `enabled` are accepted. [KeysController](../../app/Http/Controllers/KeysController.php) handles three kinds of request, and a device can report its current status along with any of them:

| The device sends | kOS answers with | What kOS does with it |
| --- | --- | --- |
| A request for the accepted fobs | The list | Builds the list for that device, by the rules below |
| Records of fob use: the fob, the result, the times and a note | OK, once all are saved | Looks up the member who has each fob. A fob it does not know is stored without a member |
| A check-in | Nothing more | Notes that the device was seen, as it does for every accepted request |
| Its status, such as online or in use | Nothing more | Updates the device's last status. For "in use", it also looks up the member and stores the start time |

Answers also carry a result code, a short text and the time on the kOS server. On the dashboard page of a door or tool lockout, the Last Seen box turns red when the device has been out of contact for a while.

This diagram shows the exchange around one use of a tool. The two notes describe steps inside the device, which [Gatekeepers](gatekeepers.md) explains.

```mermaid
sequenceDiagram
    participant M as Member
    participant G as Gatekeeper
    participant K as kOS KeysController
    participant D as Database
    G->>K: Ask for accepted fobs
    K->>D: Find active, authorized members' fobs
    K-->>G: List of fobs
    Note over G: Keeps the list locally
    M->>G: Tap fob
    Note over G: Decides using its own list
    G->>K: Can report that the tool is in use
    K->>D: Update gatekeeper_statuses
    G->>K: Send recorded fob use
    K->>D: Add rows to authentications
```

A fob is on a gatekeeper's list when all of these are true:

1. Its owner's status is `active`. Members on hiatus are left out.
2. Its owner does not have the `keys_disabled` flag.
3. The gatekeeper is a *default* gatekeeper, **or** its owner has an authorization for it. If the gatekeeper shares another's, that other gatekeeper's authorizations are checked instead, and any recorded for this one are ignored.

kOS works out the list again for every request, so a change is in the next list a device asks for.

Fob use with a start time appears in the Member Activity report once the device has sent it. The dashboard's activity chart counts only the gatekeepers set as entrances.

## Good to know before changing this

- **Only superusers can manage forms.** The `forms` permission on the role page has no effect, because no gate reads it. Changing that also means changing [PermissionsTest](../../tests/Feature/Http/PermissionsTest.php), which expects only superusers to get in.
- **Reports need two permissions each:** `reports` with `manage` to reach the reports area, and another one for the particular report.
- **Refusals look different from place to place.** Checks on a route answer with a 403 page. Checks inside controllers may redirect with an error message, answer with JSON, or give a 403 as well.
- **The device API reports its result in the response body, not in the HTTP status.** The device firmware reads the body, so keep it that way. See [KeysControllerTest](../../tests/Feature/Http/Controllers/KeysControllerTest.php).
- **Every new address must require a login or be listed as public.** A test in [PermissionsTest](../../tests/Feature/Http/PermissionsTest.php) requests every web address without logging in, and fails if an unlisted one answers. [ApiTest](../../tests/Feature/Http/Controllers/Api/ApiTest.php) does the same for API addresses and tokens.
