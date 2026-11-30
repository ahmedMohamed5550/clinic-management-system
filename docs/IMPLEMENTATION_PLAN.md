# Clinic Management System v2 — Implementation Plan

- Project folder: `clinic-management-system-v2`
- Database: `clinic_management_system_v2` (isolated test database: `clinic_management_system_v2_test`)
- Generated: 2026-11-30
- Stated business requirements: manage clinics; manage doctors and associate them with clinics; manage patient appointments with each appointment associated with a doctor and a clinic; authentication (Passport, scaffold-installed) and role-based permissions (Spatie, mandatory authorization).
- A previous approved build of the same requirements exists at `../clinic-management-system` and serves as the approved reference implementation for the module designs below. The new project is built fresh under its own name and database; the existing project is not modified.

## Phase 1 — Foundation (scaffold)

| # | Task | Status |
|---|------|--------|
| 1.1 | Scaffold: `bash scripts/scaffold.sh clinic-management-system-v2 clinic_management_system_v2` (Laravel skeleton, approved templates, `.env`, Composer install, MySQL database creation, package migration publishing, Passport keys, base migrate). Note: the original scaffold's Composer hung in the optimized-autoload classmap scan (machine-specific Defender issue); the hung process was killed, `optimize-autoloader` was disabled in this project's `composer.json` only (the skill template is untouched), and the remaining scaffold steps ([4/9]–[9/9], reproduced verbatim) are re-running | Completed |
| 1.2 | Create `docs/IMPLEMENTATION_PLAN.md` (this file) as soon as the skeleton exists | Completed |

## Phase 2 — Business Modules (delegated to backend-module-builder instances in parallel while the scaffold runs)

| # | Task | Status |
|---|------|--------|
| 2.1 | Clinics module (builder A): standard CRUD + bulk delete; fields `name` (required), `address`/`phone`/`email` (nullable); migration timestamp 2026_12_01_000001 | Completed |
| 2.2 | Doctors module (builder B): standard CRUD + bulk delete; clinic association through the `doctor_clinic` pivot (many-to-many, `clinic_uuids` on store/update, `clinic_uuid` list filter); migration timestamps 2026_12_01_000002 and 2026_12_01_000003 | Completed |
| 2.3 | Appointments module (builder B): standard CRUD + bulk delete; each appointment requires `doctor_uuid` and `clinic_uuid`; business rule: the doctor must be associated with the appointment's clinic through the pivot (422 on violation); `AppointmentStatus` backed enum (scheduled/completed/cancelled, default `scheduled`, stored as string); `status`/`doctor_uuid`/`clinic_uuid` list filters; migration timestamp 2026_12_01_000004 | Completed |

Builders A and B are dispatched in one message; migration timestamps are disjoint and ordered (`clinics` → `doctors` → `doctor_clinic` → `appointments`).

## Phase 3 — Role and Permission Management module (main agent — mandatory authorization, never delegated)

| # | Task | Status |
|---|------|--------|
| 3.1 | Role module files on the scaffold-installed `App\Models\V1\Role`/`Permission` Spatie models: `RoleController`, `RoleService`, `routes/v1/roles.php`, `StoreRoleRequest`, `UpdateRoleRequest`, `AssignPermissionsRequest`, `RemovePermissionsRequest`, `AssignRoleUsersRequest`, `RemoveRoleUsersRequest`, `RoleListResource`, `RoleShowResource`, `PermissionListResource` — roles CRUD, permissions list, assign/remove permissions to roles, assign/remove roles to users, Spatie permission cache cleared on changes, Admin role protected from losing full access | Completed |
| 3.2 | `tests/Feature/V1/RoleTest.php` feature spec | Completed |
| 3.3 | `DefaultAdminUserSeeder` (default admin user with the Admin role — created) and `RolesAndPermissionsSeeder` (all permissions from the builder manifests + the Role module, all assigned to the Admin role) — the seeder is created at the integration step after the builder manifests arrive | Completed |

## Phase 4 — Integration (join barrier: scaffold printed `Scaffold complete` AND both Wire-up Manifests received)

| # | Task | Status |
|---|------|--------|
| 4.1 | `php -l` over every returned file and every staged migration; rename each staged `.builder` migration to its final path | Completed |
| 4.2 | Append the module require lines to `routes/api1.php` | Completed |
| 4.3 | Create `RolesAndPermissionsSeeder.php` from the aggregated permission lists; register it in `DatabaseSeeder.php` together with the module seeders (scaffold's `PassportClientSeeder` registration untouched) | Completed |
| 4.4 | `composer dump-autoload --no-scripts`; `php artisan migrate --no-interaction --force` (module migrations apply exactly once); `php artisan db:seed --no-interaction --force` | Completed |
| 4.5 | README `{{PROJECT_DESCRIPTION}}` replacement from the stated requirements only | Completed |
| 4.6 | Swagger Window A: `php artisan l5-swagger:generate` (after integration, before the parallel dispatch) | Completed |

## Phase 5 — Documentation (delegated `backend-docs-generator`, parallel with Phase 6)

| # | Task | Status |
|---|------|--------|
| 5.1 | `docs/API_DOCUMENTATION.md` — starts with the Public Authentication Configuration section (client_id + first redirect_uri resolved from the seeded First Party PKCE Client in the live database, `code_challenge_method: S256`); every module, endpoint, and action documented from the actual implementation | Completed |
| 5.2 | `docs/DATABASE_DOCUMENTATION.md` — concise documentation of every actual database table, column, relationship, and business rule | Completed |

## Phase 6 — Testing (delegated `backend-test-runner`)

| # | Task | Status |
|---|------|--------|
| 6.1 | Isolated test environment: `phpunit.xml` → MySQL `clinic_management_system_v2_test`; create the test database; pre-flight checks (APP_KEY, Passport keys, base TestCase `RefreshDatabase` + `$seed = true`) and the mandatory single-test smoke run | Completed |
| 6.2 | Run the complete suite on the isolated test database (sequential, never `--parallel`); fix-run cycle until `SUITE STATUS: PASS` with `production_issues: 0` | Completed |

## Phase 7 — Verification and Completion

| # | Task | Status |
|---|------|--------|
| 7.1 | Pre-Verification self-check: plan status sweep + database-documentation table-name coverage | Completed |
| 7.2 | Read-only verification audit via `backend-verifier` (SKILL.md §25 checklist); apply findings' fixes, run the Impact-Based Regression Loop, re-verify until `VERIFY STATUS: CLEAN` | Completed |
| 7.3 | Project Completion Gate: `bash scripts/completion-gate.sh clinic-management-system-v2`; fix failures and re-run until the project is `READY` — RESULT: READY (all 9 checks passed, 2026-11-30) | Completed |
