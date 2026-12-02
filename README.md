# SFIGMS

Laravel 13 application with MySQL and Laravel Breeze (Blade) authentication: login, registration, password reset, email verification and profile management.

## Requirements

- PHP 8.3+ with `pdo_mysql`
- Composer 2
- Node.js 20+ and npm
- MySQL 8

## Local setup

1. Create the database and a user in MySQL:

   ```sql
   CREATE DATABASE sfigms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'sfigms'@'localhost' IDENTIFIED BY 'choose-a-password';
   GRANT ALL ON sfigms.* TO 'sfigms'@'localhost';
   ```

2. Install dependencies and configure the app:

   ```bash
   composer install
   npm install
   cp .env.example .env
   php artisan key:generate
   ```

3. Set `DB_PASSWORD` (and any other `DB_*` values) in `.env`, then run the migrations:

   ```bash
   php artisan migrate
   ```

4. Start the app:

   ```bash
   composer run dev
   ```

   Open http://127.0.0.1:8000 and use **Register** or **Log in**.

## Tests

```bash
php artisan test
```

Tests use an in-memory SQLite database by default (see `phpunit.xml`).
