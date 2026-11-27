# SISKO Backend

Laravel 13 REST backend foundation for SISKO (Sistem Kehadiran Online). PHP 8.3+ is required. The code is structured as a modular monolith with domain tables, versioned API routes, private uploads, and an audit trail.

## Local setup

1. Install dependencies with `composer install` (Laravel Framework and Sanctum are included in the lockfile).
2. Copy `.env.example` to `.env`, set `APP_KEY` with `php artisan key:generate`, and configure MySQL credentials. SQLite can be used locally by setting `DB_CONNECTION=sqlite` and creating `database/database.sqlite`.
3. Set `SESSION_DRIVER=file`, `CACHE_STORE=file`, and `QUEUE_CONNECTION=sync` for a simple local setup.
4. Run `php artisan migrate --seed`.
5. Run `php artisan serve`.

The seed creates these local accounts. All use `ChangeMe123!` by default; set `SISKO_DEMO_PASSWORD` before seeding to choose another password. The student demo is data only and has no login account, by design.

| Role | Login |
|---|---|
| Admin | `admin@sisko.local` |
| Petugas piket | `petugas_piket@sisko.local` |
| Guru | `guru@sisko.local` |
| Sekretaris kelas | `sekretaris_kelas@sisko.local` |
| Wali kelas | `wali_kelas@sisko.local` |

Rotate the demo password before shared use; these accounts are for local development only and must not be enabled in production.

## Implemented now

- Sanctum SPA session login, logout, profile, login throttling, and auth audit entries.
- Multi-role user relationships, admin account/role management, history-preserving homeroom/secretary assignment, and local demo seeding.
- UUID-based SISKO domain schema for academic years, classes, students, teachers, subjects, enrollments, schedules, sessions, permission records, daily/lesson/teacher attendance, journals, assignments, violations, and audit logs.
- Admin master-data creation/update/removal, dated class enrollment, and class-scoped student listings.
- Physical-letter permission intake, approval/rejection, school-day calculation, automatic permission attendance, private document upload, and scoped download.
- Schedule overlap checks, actual teaching sessions, teacher/student attendance, journals, replacement assignments and distribution, violation recording, class reports, database notifications, and audited corrections.
- API contract and ERD in `docs/`.

Known gaps: Spatie Laravel Permission could not be installed in this environment, so the current role relation uses a small internal implementation. Full role policies across every model, full teacher/monthly/semester reporting and Excel/PDF exports, and broader module-level tests remain outstanding. See `docs/API_CONTRACT.md` for the current routes.

## Security and deployment

- Keep `APP_DEBUG=false`; inject secrets from the deployment secret store and never commit `.env`.
- Terminate HTTPS at a trusted proxy, set secure/HTTP-only/SameSite cookies and trusted proxy settings, and use an exact CORS allowlist with credentials for the SPA origin. Never combine credentialed CORS with `*` origins.
- Use a private storage disk for student documents. Serve them only through authorization-checked endpoints; back up storage encrypted alongside the database.
- Use least-privilege database credentials, encrypted offsite backups, and regularly test restoration. Restrict database/network access and rotate application/database credentials.
- Run migrations during deployment, keep `APP_DEBUG=false`, enable request logging without secrets, and configure queue/cache/session stores for the deployment topology.
- Audit rows are append-only by application convention; production database permissions should deny update/delete on `audit_logs` to the runtime account where operationally feasible.

## Development checks

Run `php artisan test` and `vendor/bin/pint --test`. MySQL should be used for production parity; the test suite uses in-memory SQLite.
