# FCMS – Faculty Consultation Management System

The website uses React/Vite for the frontend and PHP 8 with PDO for its MySQL API. Prisma and the local SQLite database are no longer used.

## Requirements
- PHP 8.1+ with `pdo_mysql`, `openssl`, and `mbstring`
- MySQL 8.0+
- Node.js and npm

## Setup
1. Install frontend dependencies:
   ```sh
   npm --prefix client install
   ```
2. Create the MySQL schema and sample departments/programs:
   ```powershell
   mysql -u root -p -e "source database/schema.mysql.sql"
   ```
   The SQL includes the original FCMS tables and the `blocked_dates` and `password_resets` tables required by the website.
3. Copy `server/.env.example` to `server/.env` and set `DATABASE_URL` and a private `JWT_SECRET`. Keep the credentials private. `CLIENT_URL` must match the frontend origin in production; comma-separate values if deploying multiple frontend origins. In local development, a loopback `CLIENT_URL` accepts Vite's `localhost`, `127.0.0.1`, or `[::1]` origin even when Vite selects a different port.

   For XAMPP, start MySQL in the control panel and import `database/schema.mysql.sql` using phpMyAdmin. The schema creates the `fcms_db` database. phpMyAdmin's URL (such as `http://localhost/phpmyadmin/`) is only its web interface; `DATABASE_URL` must use the MySQL host, port, database name, and a MySQL account with access to `fcms_db`, for example `mysql://fcms_user:URL_ENCODED_PASSWORD@127.0.0.1:3306/fcms_db`. URL-encode special characters in the username or password.
4. Seed the demo accounts and consultation schedule:
   ```sh
   npm run seed
   ```
5. Start the PHP API and frontend:
   ```sh
   npm run dev
   ```
   Vite proxies `/api` requests to the PHP server on port 8001.

Demo accounts use password `Passw0rd!`:
- Admin: `admin@univ.edu`
- Faculty: `faculty@univ.edu`
- Student: `student@univ.edu`

Password reset email requires `GMAIL_USER` and `GMAIL_APP_PASSWORD` in the PHP process environment or `server/.env`. The PHP API sends through Gmail SMTP. Codes expire after 10 minutes, and another code can be requested after one minute.

## Production
Import `database/schema.mysql.sql` into MySQL 8+, deploy the `php` directory to a PHP host with PDO MySQL and OpenSSL enabled, and set `DATABASE_URL`, a private `JWT_SECRET`, and `CLIENT_URL`. Configure the web server to route `/api/*` requests to `php/router.php`. Deploy the Vite build from `client` to your frontend host and set `VITE_API_URL` to the API base URL including `/api` (for example, `https://api.example.com/api`) if the API is on a different origin.
