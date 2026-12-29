# Work Management

A work management system built with Laravel, with Arabic and English support. Work in progress.

## Current scope

Login, logout, home page and profile (name, email, password). Tickets are developed on a separate branch.

## Setup

Requirements: PHP 8.4, Composer, MySQL.

```bash
composer install
cp .env.example .env
php artisan key:generate
# set the MySQL settings in .env (database: work_management)
php artisan migrate
php artisan tinker --execute="App\Models\User::factory()->create(['email' => 'dev@example.com']);"
php artisan serve
```

The factory password is `password`. Tests use a separate database, `work_management_test`.

## Checks

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=512M
php vendor/bin/phpunit
```

## Login flow

```mermaid
flowchart TD
    A[Guest opens a page] --> B[Login form]
    B --> C{Credentials valid?}
    C -- No --> D[Same error message, attempt counted]
    D --> B
    C -- Yes --> E[Session ID regenerated]
    E --> F[Intended page or Home]
```

After 5 failed attempts for the same email and IP, login is locked for a short time.
