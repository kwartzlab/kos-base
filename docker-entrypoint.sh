#!/bin/bash

# An APP_ENV set in the container's environment takes precedence over .env, as in Laravel.
INITIAL_APP_ENV="${APP_ENV:-}"

# Import environment variables per Laravel config.
source .env

# Wait for the database to become available.
while ! mysqladmin ping -h"${DB_HOST}" ; do
    sleep 1
done

sleep 1

# Perform application first run initialization tasks

# Remove Laravel's cached package and service lists. They are not in git, so
# after switching branches they can name packages the branch no longer has
# (such as the BeyondCode dump server, removed in Laravel 13), and every
# artisan command then fails. Laravel rebuilds them on the next command.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php

# Generate encryption keys, only once. A new key invalidates sessions and anything already encrypted.
if [ -z "${APP_KEY}" ]; then
    php artisan key:generate
fi

# Configure and initialize with data the database
php artisan migrate

# Load the development base seed (database/seeders/data/base-seed.sql: made-up founders, the
# lab's teams, doors and tools) only in the local environment, and only into a database with no
# members yet. It is data only, for freshly migrated tables.
if [ "${INITIAL_APP_ENV:-${APP_ENV:-production}}" != "local" ]; then
    echo "Skipping the base seed outside the local environment."
elif ! members=$(MYSQL_PWD="${DB_PASSWORD}" mysql -h"${DB_HOST}" -u"${DB_USERNAME}" "${DB_DATABASE}" -N \
        -e "SELECT COUNT(*) FROM users"); then
    echo "Could not check whether the database is empty; skipping the base seed."
elif [ "${members}" != "0" ]; then
    echo "The database already has members; skipping the base seed."
elif MYSQL_PWD="${DB_PASSWORD}" mysql -h"${DB_HOST}" -u"${DB_USERNAME}" "${DB_DATABASE}" \
        < database/seeders/data/base-seed.sql; then
    echo "Loaded the development base seed."
else
    echo "Loading the development base seed failed."
fi

php artisan serve --host="0.0.0.0" --no-interaction
