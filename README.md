# Global Job Hunter

Laravel 13, Livewire 4, Blade, MySQL 8 or MariaDB 10.6+. See STATUS.md for what is built, pending and blocked.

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

## PHP and web server settings for uploads
PHP refuses an oversized upload before the app runs, so the app can only say "failed to upload" and name the server limit (it prints the live `upload_max_filesize` and `post_max_size`). On shared hosting these are often 2M and 8M, which rejects a 4 MB cover. The app's own limits are: logo 2 MB, cover 4 MB, profile photo 2 MB, CV 5 MB, post image 5 MB each (up to 4), post video 25 MB. Set at least:

    upload_max_filesize = 32M
    post_max_size       = 40M     ; must be larger than upload_max_filesize
    max_file_uploads    = 20      ; a post carries up to 4 files
    memory_limit        = 256M
    max_execution_time  = 60

Behind nginx also set `client_max_body_size 40m;` (the default is 1m). Post videos are read with `ffprobe` (package `ffmpeg`); without it video uploads are refused. After changing php.ini restart PHP-FPM or Apache. Livewire's temporary upload limit is set in `config/livewire.php` to 25 MB to match the largest form limit.

## Docker Compose
`docker-compose.yml` is UNVERIFIED. Docker was not available, so it was never run.
