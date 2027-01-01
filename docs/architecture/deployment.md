# Deployment

This page explains how a change gets from your computer to the live system: local development, tests and checks, what happens after a merge, and how to undo it. It is for developers and maintainers. The deploy pipeline is one of the sensitive areas in [GOVERNANCE.md](../../GOVERNANCE.md#sensitive-areas).

## Local development

The Docker setup is the standard one, and the [README](../../README.md#docker-setup) has the steps. [docker-compose.yaml](../../docker-compose.yaml) starts three containers: the application, a MySQL database, and phpMyAdmin for looking at the data. Your copy of the code is shared with the application container, so edits show up without a rebuild. The PHP packages are the exception: they are installed when the image is built, so after `composer.lock` changes, take the containers down, rebuild the image and start again. Taking them down also discards your development database, because its container keeps no permanent storage.

Each time the application container starts, [docker-entrypoint.sh](../../docker-entrypoint.sh) waits for the database, generates an application key if `.env` does not have one yet, and runs any new migrations. In the `local` environment it also fills a new database, once, with made-up members, roles, fobs, gatekeepers and the membership application form. The code for that is in [database/seeders](../../database/seeders). The four accounts to log in with, one per role, are listed in the [README](../../README.md#test-users).

## Tests and checks

Tests are in [tests](../../tests) and run with PHPUnit. [phpunit.xml](../../phpunit.xml) points them at an SQLite database in memory, so they need no MySQL server and do not touch your development data. **The exception:** if you have cached the configuration, for example with `php artisan optimize`, the tests wipe your development database. Run `php artisan config:clear` first.

Pull requests run [continuous-integration.yaml](../../.github/workflows/continuous-integration.yaml), which has three jobs:

- **test** runs PHPUnit.
- **lint** checks code style with Pint, Laravel's formatter.
- **pre-commit** runs the checks in [.pre-commit-config.yaml](../../.pre-commit-config.yaml): trailing spaces, the final newline in each file, YAML, large files and PHP syntax. You can also run these before each commit.

The checks run on the pull request, so bring your branch up to date before merging.

Every push to any branch also runs [trufflehog.yaml](../../.github/workflows/trufflehog.yaml), which looks for leaked secrets.

## What happens after a merge

**Merging to `main` is meant to put the change live**, according to [GOVERNANCE.md](../../GOVERNANCE.md).

**As of December 28, 2026, automatic deploys are switched off** until the production server is upgraded. Production does not run in Docker containers. Until then, a maintainer deploys by hand.

This diagram shows how an automatic deploy is designed to work, as far as the repository shows it. The dotted line is the one step that is not in the repository.

```mermaid
flowchart TD
    merge["Pull request merged to main"] --> image["docker-ci.yaml builds and publishes a Docker image"]
    merge --> tag["tag-main.yaml adds a version tag and a GitHub release"]
    merge -.-> hook["GitHub webhook calls kOS"]
    hook --> controller["DeployController checks that the call is genuine"]
    controller --> script["deploy.sh runs on the server"]
    script --> live["New version is live"]
```

The deploy itself does not use the Docker image or the version tag. It updates the code in place on the server:

1. GitHub calls the deploy address in kOS, and [DeployController](../../app/Http/Controllers/DeployController.php) runs [deploy.sh](../../deploy.sh). The webhook is set up on GitHub, outside this repository; commit [4ca9227](https://github.com/kwartzlab/kos-base/commit/4ca9227) describes it as answering "push events".
2. The script fetches `main` and puts kOS into maintenance mode.
3. It switches the server's code to the new `main` and installs PHP packages, without the development ones.
4. It clears and rebuilds Laravel's caches, then runs new database migrations.
5. It ends maintenance mode.

The deploy does not wait for tests: they run on the pull request, and no workflow runs them again on `main`. Nobody is alerted if a deploy fails; it only writes to the log.

The script's output ends with "Deployment finished!" if every step worked. An automatic deploy writes it to Laravel's log. After a deploy, read the output, then open the login page to check that kOS is back. The address `/up` answers with status 200 if the application starts, but it does so during maintenance mode too, so it is not enough on its own.

The [README](../../README.md#current-deploy-process) describes the manual way: signing in to the server and running the same script. The output then appears in the terminal.

## Undoing a change

`GOVERNANCE.md` asks you to revert first and diagnose second. A revert goes through a pull request and is deployed like any other change.

**A revert does not undo database changes.** `deploy.sh` only runs migrations forward. If the change you are reverting added a migration, the new column or table stays, and the older code has to be able to work with it.

## Good to know before changing this

- **A failed deploy can leave kOS in maintenance mode.** `deploy.sh` stops at the first step that fails, and leaving maintenance mode is its last step. The webhook cannot get through maintenance mode either, so recovering needs someone with access to the server.
- **The webhook deploy has a time limit.** `DeployController` sets no limit of its own, so the default of 60 seconds in Symfony's Process class applies to the whole script. Keep long-running work out of migrations.
- **A server needs its own host names and mailing lists in `.env`.** In production, kOS answers only to the host names in `APP_URL` and `TRUSTED_HOSTS`. Someone who opens a page by another name is sent to the same page at `APP_URL`. Gatekeepers, API clients and submitted forms get a 400 instead, because a redirect would drop what they sent. A proxy that handles HTTPS must be in `TRUSTED_PROXIES`, or every page redirects forever. [.env.example](../../.env.example) explains each one.
- **Doors and tools cannot reach kOS during a deploy.** Maintenance mode turns away almost every request, including those from gatekeepers.
- **Tests use SQLite, but the default database is MySQL.** A migration or raw query can pass the tests and still fail on MySQL. Try it in the Docker setup as well.
- **Nothing builds the front end.** `package.json` and `webpack.mix.js` are present, but neither the checks nor `deploy.sh` runs them. The webapp's own styles are edited directly in [public/css/kos.css](../../public/css/kos.css).
