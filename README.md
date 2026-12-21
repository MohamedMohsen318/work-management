# Work Management System

A work management application for small software teams.

Manage tickets, tasks, backlog, sprints, reports and a customer-facing status page.

## Technology Stack

- Laravel 12
- PHP 8.4 or later
- Blade
- MySQL

## Requirements

- PHP 8.4 or later with the `bcmath`, `ctype`, `intl`, `json`, `mbstring`, `openssl`, `pdo`, `tokenizer` and `xml` extensions
- Composer
- MySQL
- Node.js and npm (required when front-end dependencies are introduced)

## Getting Started

1. Clone the repository:

   ```bash
   git clone https://github.com/MohamedMohsen318/work-management.git
   cd work-management
   ```

2. Install PHP dependencies:

   ```bash
   composer install
   ```

3. Create your local environment file:

   ```bash
   cp .env.example .env
   ```

4. Generate the application key:

   ```bash
   php artisan key:generate
   ```

5. Configure your MySQL database in .env.

6. Run database migrations after configuring the database:

   ```bash
   php artisan migrate
   ```

7. Start the development server:

   ```bash
   php artisan serve
   ```

Open http://127.0.0.1:8000 in your browser.

## Environment

Local settings live in `.env`, which is never committed. Create it from the committed template and generate the application key:

```bash
cp .env.example .env
php artisan key:generate
```

`.env.example` lists every variable the application reads, with development defaults. The database values it carries are:

- `DB_CONNECTION=mysql`
- `DB_HOST=127.0.0.1`
- `DB_PORT=3306`
- `DB_DATABASE=work_management`
- `DB_USERNAME` and `DB_PASSWORD`: placeholders, replaced with the credentials of your own MySQL account

The test database is separate from `work_management`: it is `work_management_test`, and the test suite never touches the development database.

## Project Status

The Laravel application foundation is being established. Authentication, domain features, automated quality checks and database configuration are tracked through the project issues.

## Contributing

Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting changes.

## Security

For security concerns, follow the instructions in [SECURITY.md](SECURITY.md).
