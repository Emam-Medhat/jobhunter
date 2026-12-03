# Global Job Hunter

Laravel 13, Livewire 4, Blade, MySQL 8. See STATUS.md for what is built, pending and blocked.

## Local development (verified in the build environment, no root, no Docker)
MySQL 8.0.40 and PHP 8.3.12 run from the user's home directory. The project now requires PHP 8.2+ (composer platform pinned to 8.2.0); the dev box runs 8.3, which satisfies it. MySQL stops when the shell command ends, so start it in the same command:

    . ~/env.sh && cd ~/projects/globaljobhunter && . scripts/dev-mysql.sh
    php artisan migrate --force && php artisan db:seed --force
    php vendor/bin/pest

Two isolated databases and accounts:
- `jobhunter` with `jh_app` (application). `.env`.
- `jobhunter_test` with `jh_test` (tests only). `.env.testing`, git-ignored.
`jh_test` has no privileges on `jobhunter` and vice versa. `tests/bootstrap.php` and `tests/TestCase.php` refuse to run against anything else.

Create the first super admin by setting `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_PASSWORD` in `.env`, then `php artisan db:seed`. Nothing is hardcoded.

## Docker Compose
`docker-compose.yml` is UNVERIFIED. Docker was not available, so it was never run.
