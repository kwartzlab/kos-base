#!/usr/bin/env bash

# usage: sudo -u www-data deploy.sh

# Bash Strict Mode: http://redsymbol.net/articles/unofficial-bash-strict-mode/
set -euo pipefail
IFS=$'\n\t'

echo "Deployment started ..."

git fetch origin main

php artisan down || true

git checkout origin/main

HOME=`echo ~` composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-ansi

php artisan cache:clear
php artisan optimize:clear
php artisan optimize

php artisan migrate --force

# Exit maintenance mode
php artisan up

# Look for synthetic (made-up) development data in the database; it prints counts only. A find
# warns but does not stop: the site is already back up, and stopping here would hide the rest.
if ! php artisan synthetic:check; then
    echo "WARNING: the synthetic data check found something or could not run (see above). Tell the kOS developers."
fi

echo "Deployment finished!"
