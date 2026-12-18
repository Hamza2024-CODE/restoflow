# Restaurant OS — Deployment Profiles

## 1. Local Development (XAMPP / Homebrew PHP + MySQL 8)
- Backend runs inside `backend/` on PHP 8.2.4+ (XAMPP) or PHP 8.4 (Homebrew).
- MySQL 8.4 runs on `127.0.0.1:3306` (`utf8mb4_unicode_ci`).
- Frontend assets built via Vite (`npm run dev` or `npm run build`).

## 2. InfinityFree Demonstration Profile (`deploy/infinityfree/`)
Because InfinityFree points the web root directly to `/htdocs` and restricts SSH, native cron jobs, `CREATE TEMPORARY TABLE`, and Redis:
1. Never upload `.env`, `app/`, `config/`, `storage/`, or `vendor/` inside `htdocs/`.
2. Place the Laravel application root in a non-web directory alongside `htdocs/` (or protect via server root rules), and copy `backend/public/*` into `htdocs/`.
3. Update `htdocs/index.php` bootstrap paths to point to the private application directory.
4. Set `CACHE_STORE=file`, `SESSION_DRIVER=file` (or `database`), `QUEUE_CONNECTION=sync` (or `database` triggered via secured cron token endpoint), and `KDS_REALTIME_DRIVER=polling`.
5. Use `deploy/infinityfree/.htaccess.example` inside `htdocs/` and ensure storage/upload directories block `.php` execution.
6. Export local MySQL schema/seed dump cleanly without `DEFINER` clauses or temporary tables for phpMyAdmin import.

## 3. Production VPS Profile (`deploy/vps/`)
- Nginx pointing `root` strictly to `backend/public`.
- PHP-FPM 8.4 with OPcache enabled.
- MySQL 8.4 InnoDB dedicated buffer pool.
- Redis for cache, sessions, rate limiting, and queues.
- Supervisor managing `php artisan queue:work` + cron running `php artisan schedule:run`.
- HTTPS enforced with HSTS, TLS 1.2/1.3, and strict firewall rules.
