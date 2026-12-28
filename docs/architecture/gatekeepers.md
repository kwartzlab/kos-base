# Gatekeepers

This page explains what the software on the gatekeepers does with data from kOS, and what it sends back. It is for developers who change either side. [Access control](access-control.md#how-doors-and-tools-stay-in-sync) covers the kOS side: who is on a list, and what kOS stores.

Describes the gatekeeper software as of December 2026, with kwartzlab/kos-base main at 55bd205, 2026-12-24.

## Two kinds of device

"Gatekeeper" is the general name for a device that uses members' fobs to control a door or tool. There are two versions, each with its own program in its own project: **v2**, in Python, and the newer **v4.1**, in C++.

As of December 28, 2026, the following is true about the deployment of gatekeepers in production. It comes from the people who maintain them, not from the code, so check with them if this date is old.

- Both versions are in use.
- v2 runs all the member doors and some tools.
- v4.1 is only for tools. A later version for doors is planned, with no date yet.
- The kiln monitor shares a project with v4.1, but it is not a gatekeeper: it does not use fobs.

Both versions call kOS themselves and decide from the list stored on the device. This diagram shows what happens after a tap.

```mermaid
flowchart TD
    tap["Fob tapped"] --> known{"On the device's own list?"}
    known -- no --> refused["Stay locked and record a refusal"]
    known -- "yes, a door" --> door["Record the use and open for a set time"]
    known -- "yes, a tool" --> tool["Record the session and enable the tool"]
    refused --> send["Send the records to kOS"]
    door --> send
    tool --> send
```

## What each side does with the data

| Data | From | What the other side does with it |
| --- | --- | --- |
| Accepted fobs | kOS | The device stores the list and compares each tap with it |
| The time | kOS | The device uses it to check or set its clock |
| The result code | kOS | The device looks at it together with the HTTP status, to tell whether a request worked |
| Records of fob use | Device | kOS finds the member for each fob and stores the record |
| Status | Device | kOS shows it on the pages for that door or tool |

kOS accepts data only from a device that it knows and that is enabled.

## Good to know before changing this

- **Check both programs before changing the exchange.** v2 is not retired. The two are separate code, and share only what kOS expects.
- **The two programs use different words for the result of a tap.** Code that filters on it has to accept both.
- **The status in kOS is the last one the device sent.**
- **A default gatekeeper gets the fobs of every active member**, except those whose fobs are disabled.
