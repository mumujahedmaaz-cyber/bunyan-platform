<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Bunyan: Ubuntu / Proxmox production handoff

Prepared locally on 2026-10-23. This section is a release procedure, not confirmation that a server has been deployed or tested. Replace the domain, filesystem paths, service user and PHP socket with the actual server values. Use PHP 8.4 FPM/CLI, Composer 2, MySQL 8 with enforced check constraints, Nginx and a supported Node 22 release (22.12+ for the current Vite build). Match PHP extensions to `composer check-platform-reqs --no-dev`; include PDO MySQL, mbstring, XML, curl, zip, fileinfo, bcmath and OPcache. The application relies on MySQL-specific constraints; do not substitute SQLite for production.

### Environment and persistent data

Use `/var/www/bunyan/current` as a release symlink, `/var/www/bunyan/releases/<release-id>` for immutable code, and `/var/www/bunyan/shared` for `.env` and `storage`. Nginx must serve only `current/public`. Keep the database private. Give the deploy user and PHP-FPM user write access only to shared storage and `bootstrap/cache`; never make the entire checkout world-writable.

Copy `.env.production.example` into the shared `.env`, set the actual HTTPS domain, dedicated database user/password and verified mail provider settings. The template intentionally contains no credentials. Mail scheme/port must match the provider; the example uses implicit TLS on 465. Generate APP_KEY once for the new environment and keep it in encrypted backups; do not rotate it on each deployment. Create new production administrator credentials through `bunyan:provision-admin`, with a protected interactive terminal. Do not copy the development account or development database into production.

The current architecture uses a database transactional outbox consumed by external automation through signed `/api/internal/automation/*` requests. Populate distinct random AUTOMATION_SERVICE_TOKEN and AUTOMATION_HMAC_SECRET values and configure the existing automation consumer with matching values. Verify claim, completion, retry and delivery status behavior before accepting real applicants. A generic Laravel queue worker does not consume this custom outbox. QUEUE_CONNECTION=sync retains the application's present Laravel queue behavior; changing to database or Redis requires a separately configured worker.

### Build and release sequence

Prepare a new release checkout with the reviewed commit and lockfiles. Link the shared `.env` and storage before Artisan runs. Do not include `new images`, `logos`, development `.env` files, tests, temporary files, or `.git` in a public document root; only `public` is web-accessible. Optimized artwork is already in `public/images`; original generated JPG files are not runtime dependencies.

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
npm ci
npm run build
php artisan migrate --force --no-interaction
php artisan optimize
```

For the first empty production database only, run `php artisan db:seed --class=SiteMetricsSeeder --force --no-interaction` to install reference metrics, then provision an administrator. Do not run BunyanDemoSeeder or `migrate:fresh` on production. Migration execution needs an approved database backup and reviewed migration plan. APP_ENV must already be production before any seeding.

After checks pass, switch the current symlink to the new release and reload the actual PHP-FPM service to refresh OPcache. Keep the previous release for rollback. Restore a database backup only under a reviewed recovery plan; switching the code symlink does not reverse schema changes. Build artifacts must be present before switching traffic. Do not use `composer setup` for production: it is a development bootstrap, including key generation.

### Nginx application block

Use a real domain in place of `your-domain.example`. This is the application block before enabling the host's managed TLS configuration; production requires a valid certificate and HTTP-to-HTTPS redirect. Confirm the PHP-FPM socket on the VM. If TLS terminates at another proxy, configure only that proxy as trusted before relying on forwarded scheme/client-IP headers.

Access logging must also use the HTTP-context maps and `bunyan_safe` format in [docker/nginx/safe-logging.conf](docker/nginx/safe-logging.conf). Install that file once under the host's HTTP-level `conf.d` include before using this server block. Apply the same format to the separate Ubuntu reverse proxy, including HTTP redirect and default servers; building the web image does not update host Nginx. See [the host installation and validation instructions](docker/nginx/README.md).

```nginx
server {
    listen 80;
    server_name your-domain.example;
    access_log /var/log/nginx/bunyan-access.log bunyan_safe;
    root /var/www/bunyan/current/public;
    index index.php;
    charset utf-8;
    client_max_body_size 10m;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known).* { deny all; }
    location /build/assets/ { expires 1y; add_header Cache-Control "public, immutable"; }
    location /images/ { expires 7d; }
}
```

Run `nginx -t` before reloading Nginx. Configure TLS with the server's certificate management tool and confirm renewal. File assets in `/images` use shorter caching because their filenames are stable; Vite files use content hashes.

### Scheduler, monitoring and recovery

Install this cron entry for the application service user, with paths adjusted to the server:

```cron
* * * * * cd /var/www/bunyan/current && /usr/bin/php artisan schedule:run >> /var/www/bunyan/shared/storage/logs/scheduler.log 2>&1
```

The currently registered task refreshes bootcamp streaks every minute. `bunyan:publish-weekly-leaderboards` exists but has no schedule in routes/console.php: choose and verify its business cadence before enabling weekly publication. Include scheduler.log in log rotation. Monitor `/up`, application errors, database availability, failed notification deliveries, oldest pending outbox events, disk space and certificate expiry. `/up` confirms application boot; it does not prove mail or automation delivery.

Keep encrypted off-VM backups of MySQL, shared storage and APP_KEY/configuration. Proxmox VM snapshots complement these backups; they are not a substitute for tested database restores. Verify a restore on a separate test VM before launch.

### Launch gates

- Confirm actual domain, DNS, Ubuntu release, PHP-FPM service, TLS termination and available memory/disk.
- Deploy to a staging vhost and run discovery, application submission/email verification, administrator sign-in, admissions, duplicate certificate issuance, active/revoked verification and inquiry submission.
- Confirm real mail and Telegram delivery with test recipients and an operational automation consumer; these external integrations have not been tested in this local pass.
- Use a fresh production database, reference seeding only, real catalog content and new administrator credentials. Existing nonsensical published demo titles remain in local development deliberately.
- Verify HTTPS cookies, APP_DEBUG=false, backups/restore, scheduler execution and alert delivery before directing real users to the domain.
- Commit/review the current working tree and record its release commit before deployment. No VM connection or production modification was performed in this task.

### Local release evidence

- Full PHP suite: 108 tests passed, 860 assertions, isolated `bunyan_audit_disposable_testing` database.
- Schema editor JavaScript suite: 4 tests passed.
- Production asset build, Blade cache and route cache compilation passed; route cache was cleared afterward for local development.
- npm audit: 0 advisories; Composer production audit: no advisories or abandoned packages.
- Artwork: responsive WebP exports at 480/960/1440px, eager high-priority hero, lazy decorative secondary images, explicit dimensions and empty alternative text. Largest hero 49,554 bytes; mobile hero 10,576 bytes. Original four images preserved.
- Removed the unused Instrument Sans Vite font download; Alexandria remains the UI family with fallback fonts.

Reference: https://github.com/laravel/docs/blob/13.x/deployment.md
