# Technology

This page lists what kOS is built with, how the code is organized, and where to read more about each part. It is for developers who are new to the project or to one of these tools.

## In short

kOS is written in PHP on the Laravel 13 framework, with a MySQL database. Its pages are drawn on the server and styled with AdminLTE. It is developed and tested mainly on Ubuntu Linux 26.04 LTS, and people have also had success on Windows (in WSL) and on Macs. Local development runs in Docker containers, as the [README](../../README.md#docker-setup) describes. Automated tests use PHPUnit, and GitHub Actions runs them on every pull request.

## What we use

| Part | Version | What it does in kOS | Learn more |
| --- | --- | --- | --- |
| PHP | 8.5 | The language of the application. `composer.json` accepts 8.3 or newer | [PHP manual](https://www.php.net/manual/en/) |
| Laravel | 13 | The framework: routes, pages, database access, login, email and scheduled jobs | [Laravel 13 documentation](https://laravel.com/docs/13.x) |
| MySQL | 8.4 LTS | The database. The Docker setup does not name a version, so it may give you a newer one | [MySQL 8.4 manual](https://dev.mysql.com/doc/refman/8.4/en/) |
| Ubuntu Linux | 26.04 LTS | The base of the Docker image. The checks on GitHub run on Ubuntu 24.04 | [Ubuntu Server documentation](https://documentation.ubuntu.com/server/) |
| AdminLTE | 3 | The look of the pages: layout, menu and boxes, built on Bootstrap 4 and jQuery | [AdminLTE 3.0 documentation](https://adminlte.io/docs/3.0/), [Bootstrap 4.3 documentation](https://getbootstrap.com/docs/4.3/) |
| Laravel-AdminLTE | 3 | The package that connects AdminLTE to Laravel. The menu is in [config/adminlte.php](../../config/adminlte.php) | [Laravel-AdminLTE 3.16](https://github.com/jeroennoten/Laravel-AdminLTE/tree/v3.16.0) |
| Laravel Auditing | 14 | Writes the [audit log](data-model.md#what-is-audited) | [Laravel Auditing documentation](https://laravel-auditing.com/) |
| Docker Compose | Any current version | Runs the application, database and phpMyAdmin on your computer | [Docker Compose documentation](https://docs.docker.com/compose/) |
| PHPUnit | 12 | Runs the automated tests | [PHPUnit 12.5 documentation](https://docs.phpunit.de/en/12.5/) |
| Pint | 1 | Checks and fixes code style | [Pint documentation](https://laravel.com/docs/13.x/pint) |
| pre-commit | Any current version | Small checks before each commit | [pre-commit](https://pre-commit.com/) |

**Look for guides to AdminLTE 3, not 4.** Version 4 is built differently, and newer guides, including those on AdminLTE's own blog, often use another Laravel package.

The exact version of every PHP package is in [composer.lock](../../composer.lock). [GOVERNANCE.md](../../GOVERNANCE.md#technology-baseline) explains how we choose tools, and which changes need a decision record.

## How the code is organized

kOS follows **MVC** (model, view, controller), the usual way to organize a Laravel application. If the idea is new to you, or it has been a while, MDN has a [short introduction to MVC](https://developer.mozilla.org/en-US/docs/Glossary/MVC).

| Part | What it does | Where it is |
| --- | --- | --- |
| **Model** | Represents one kind of record, such as a member or a fob, and reads and saves it | [app/Models](../../app/Models) |
| **View** | The page a person sees, written in Blade, Laravel's template language | [resources/views](../../resources/views) |
| **Controller** | Receives a request, works with the models, and returns a view or data | [app/Http/Controllers](../../app/Http/Controllers) |

Two things to know about how kOS uses it:

- Most of the rules are in the controllers, not in the models or in a layer of their own.
- Not everything starts with a person opening a page. Devices, other programs and scheduled jobs use the same models but have no view.

[Request flow](request-flow.md) follows each of these through the code.

## Why it is built this way

- **Pages are drawn on the server, with little JavaScript.** That keeps kOS simple enough for volunteers to maintain. It is an internal tool, so it does not need a separate front-end application.
- **Doors and tools use an API that has no pages.** The code that decides whose fob is accepted is small and can be tested alone, and a change to how the webapp looks cannot affect who gets in.
- **Status is a history, not one field.** kOS can show how someone got to where they are, and changes can be planned ahead. See [Data model](data-model.md#how-a-members-status-changes).
- **Submitted forms wait in an outbox for other programs.** A program that is slow or offline does not hold up the person submitting the form, and can try again later. See [Integrations](integrations.md#the-outbox).

## Links to other sites

Links to outside documentation are kept on this page, so a broken one is easy to find and fix. Link to the official documentation for the version we use, not to blog posts, which go out of date sooner. When we move to a new major version of a tool, update its row.
