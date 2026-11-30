## Public Authentication Configuration

OAuth 2.0 authorization code + PKCE login configuration for the
first-party client (POST /api/v1/auth/login, then POST /oauth/token).
Web and Mobile use the same client and redirect URI. The client is
public: it holds no secret, and PKCE protects the token exchange.

- `client_id`: `01a22b71-5539-7031-a056-ebd3b817b4d4`
- `redirect_uri`: `http://localhost:8000`
- `code_challenge_method`: `S256`

---

# Clinic Management System API Documentation

## 1. Project API Overview

- **Project name:** clinic-management-system-v2 — Clinic Management System backend API.
- **API version:** 1.0.0 (API Version 1).
- **Base URL / API prefix:** every endpoint lives under the `api/v1` prefix (local development serves it at `http://localhost:8000/api/v1`; the deployment URL is whatever `APP_URL` is configured to). The single exception is Passport's OAuth token endpoint `POST /oauth/token`, which is registered outside the `api/v1` prefix.
- **Authentication:** Laravel Passport — OAuth 2.0 authorization code + PKCE issuing Bearer access tokens (short-lived JWTs) with rotating refresh tokens. Role-based authorization is Spatie Laravel Permission.
- **Default response structure:** every API response (success, validation error, exception, rate-limit rejection) uses the same envelope:

    ```json
    {
        "message": "Human-readable English message.",
        "status_code": 200,
        "data": {}
    }
    ```

    The only exception is `POST /oauth/token`, which answers in the OAuth 2.0 wire format (see its section).
- **Supported languages:** `en` only (default and fallback). All messages are English literals; the `Accept-Language` header is honored by the `SetLocale` middleware but every request resolves to `en`.
- **Pagination and sorting:** every List endpoint supports `per_page` (default 15), `sortBy` (default `id`, restricted to a per-module whitelist), and `sortDirection` (`asc`/`desc`, default `desc`). See section 9.
- **Public identifiers:** records are identified by `uuid` in paths, request bodies, and responses — never the internal database `id`.
- **Swagger UI:** `{APP_URL}/api/documentation` (L5-Swagger). **Public documentation endpoint:** `GET /api/v1/documentation`.

## 2. Authentication

- **Mechanism:** OAuth 2.0 authorization code grant with PKCE (RFC 7636), driven by Laravel Passport on its own authorization-server machinery. No token is generated manually.
- **Token type:** Bearer access token (`Authorization: Bearer <access_token>`), issued together with a refresh token by `POST /oauth/token`.
- **Token lifetimes** (`config/oauth.php`, overridable by env):
    - Access token: `OAUTH_ACCESS_TOKEN_EXPIRES_IN` — **15 minutes** by default.
    - Refresh token: `OAUTH_REFRESH_TOKEN_EXPIRES_IN` — **30 days** by default. Every refresh **rotates** the pair: the submitted refresh token and its access token are revoked and a new pair is issued, so a consumed refresh token can never be reused.
- **Login flow** (uses the client values from the Public Authentication Configuration section above):

    1. Generate a `code_verifier` (43–128 unreserved characters) and its S256 challenge `code_challenge = base64url(sha256(code_verifier))`.
    2. `POST /api/v1/auth/login` with `email`, `password`, `client_id`, `redirect_uri`, `code_challenge`, `code_challenge_method: S256`. The response returns a short-lived authorization `code` bound to the challenge.
    3. `POST /oauth/token` with `grant_type=authorization_code` and exactly five fields: `grant_type`, `client_id`, `redirect_uri` (byte-identical to the value sent at login, RFC 6749 §4.1.3), `code`, `code_verifier`. The response is `{token_type, expires_in, access_token, refresh_token}`. A missing field answers `400 invalid_request` with a `hint` naming it; a wrong verifier answers `400 invalid_grant`.
    4. Refresh before expiry: `POST /oauth/token` with `grant_type=refresh_token`, `client_id`, and the current `refresh_token` — a new pair is issued, the old pair is revoked.
    5. `POST /api/v1/auth/logout` (Bearer token) revokes the current access token **and** its associated refresh token.
- **Sending tokens:** protected endpoints require `Authorization: Bearer <access_token>`; the `api` guard uses Passport's driver (`config/auth.php`).
- **Registration lifecycle:** `POST /api/v1/auth/register` (public) creates the account and automatically sends Laravel's native verification email. It does **not** authenticate the caller and issues no tokens — clients log in afterwards through the flow above.
- **Password reset lifecycle:** `POST /api/v1/auth/forgot-password` (public) sends the native reset link — the answer is deliberately identical for registered and unknown addresses, and the link lands on the frontend page configured through `FRONTEND_URL` with `token` and `email` in the query. `POST /api/v1/auth/reset-password` (public) completes it; the token is single-use and expires after **60 minutes** (`auth.passwords.users.expire`).
- **Email verification lifecycle:** the signed public link `GET /api/v1/auth/email/verify/{uuid}/{hash}` (valid **60 minutes**, addresses the user by uuid, `hash = sha1(email)`) and the authenticated `POST /api/v1/auth/email/resend`.
- **Public endpoints (no authentication, no permission):** `POST /api/v1/auth/register`, `POST /api/v1/auth/login`, `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`, `GET /api/v1/auth/email/verify/{uuid}/{hash}`, `GET /api/v1/documentation`, and `POST /oauth/token`.
- **Authentication-only endpoints (Bearer token, no permission):** `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `POST /api/v1/auth/email/resend`.

## 3. Permissions Overview

- **Naming convention:** `{module}-{action}` in kebab-case, e.g. `clinics-list`, `roles-assign-permissions`. Permissions are stored with Spatie Laravel Permission on the `api` guard.
- **Enforcement:** every protected controller action registers `permission:<name>` middleware; a caller without the permission answers **403**. Authentication (`auth:api`) is applied at each module route group level.
- **Seed:** 29 permissions in 4 groups are seeded (`RolesAndPermissionsSeeder`) and all of them are assigned to the **Admin** role, which is in turn assigned to the default admin user `admin@example.local`.
- **Permission-to-endpoint mapping:**

    | Module | Permissions |
    |---|---|
    | Clinics | `clinics-list`, `clinics-show`, `clinics-create`, `clinics-update`, `clinics-delete`, `clinics-bulk-delete` |
    | Doctors | `doctors-list`, `doctors-show`, `doctors-create`, `doctors-update`, `doctors-delete`, `doctors-bulk-delete` |
    | Appointments | `appointments-list`, `appointments-show`, `appointments-create`, `appointments-update`, `appointments-delete`, `appointments-bulk-delete` |
    | Roles & Permissions | `roles-list`, `roles-show`, `roles-create`, `roles-update`, `roles-delete`, `roles-bulk-delete`, `permissions-list`, `roles-assign-permissions`, `roles-remove-permissions`, `roles-assign-users`, `roles-remove-users` |
- **No permission required:** all public endpoints, and the three authentication-only Auth endpoints (logout, me, email/resend), plus every role-management action only requires its own permission on top of the Bearer token.
- **Admin protections:** the `Admin` role cannot be renamed, deleted, or included in a bulk delete, and permissions can never be removed from it — the Admin role must retain all available permissions.

## 4. Modules Index

| Module | Purpose | Endpoints | Related modules |
|---|---|---|---|
| Documentation | Serves this file publicly | `GET /api/v1/documentation` | — |
| Auth | Registration, PKCE login, token lifecycle, password reset, email verification, profile | 8 endpoints + `POST /oauth/token` | Users; all protected modules consume its tokens |
| Clinics | Manage clinics (top-level business record) | 6 endpoints | Doctors (many-to-many pivot), Appointments |
| Doctors | Manage doctors and associate them with clinics | 6 endpoints | Clinics (many-to-many pivot), Appointments |
| Appointments | Manage patient appointments, each bound to a doctor and a clinic | 6 endpoints | Doctors, Clinics |
| Roles & Permissions | Manage roles, list permissions, assign/remove permissions and users | 11 endpoints | Users (role assignment) |

## 5. Module Documentation

Shared conventions for every endpoint below:

- **Headers:** `Authorization: Bearer <access_token>` on protected endpoints; `Accept: application/json`; `Content-Type: application/json` on bodies. `Accept-Language` is accepted (only `en` is supported).
- **Success envelope:** `{message, status_code, data}` — for List endpoints `data` nests Laravel's paginator structure (`data`, `links`, `meta`).
- **Error envelope examples (central handler):**

    Validation (422) — the field errors are carried inside `data`:

    ```json
    {
        "message": "The provided data is invalid.",
        "status_code": 422,
        "data": { "name": ["The name field is required."] }
    }
    ```

    Unauthenticated (401): `{"message": "You are not authorized to perform this action.", "status_code": 401, "data": []}`
    Missing permission (403): same message and shape with `status_code` 403.
    Rate limited (429): `{"message": "Too many attempts. Please try again later.", "status_code": 429, "data": []}` with `Retry-After` and `X-RateLimit-*` headers.
    Unexpected (500): `{"message": "An unexpected error occurred.", "status_code": 500, "data": []}`.

### 5.1 Documentation Module

#### GET /api/v1/documentation

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/documentation` |
| Route name | — |
| Authentication | None |
| Permission | None (public) |
| Description | Serves this documentation file (`docs/API_DOCUMENTATION.md`) as `Content-Type: text/markdown; charset=utf-8`, beginning with the **Public Authentication Configuration** section. The leading section is rebuilt from the database on every request, so the response always carries the current `client_id` and `redirect_uri` of the seeded First Party PKCE Client plus `code_challenge_method: S256`. No client secret is ever exposed. |

- **Path parameters:** none. **Query parameters:** none. **Request body:** none.
- **Success:** `200` with the raw markdown body (not the JSON envelope).
- **Errors:** `404` standard envelope `{"message": "The requested resource was not found.", "status_code": 404, "data": []}` when the documentation file has not been generated yet; `500` on server error.
- **Business workflow:** the controller looks up the `oauth_clients` row named `First Party PKCE Client` with `revoked = false`, renders the section from its `id` and first registered redirect URI, then streams the remainder of the file. When the client is not seeded the file is served without the section (and a warning is logged).
- **Related actions:** Swagger UI at `/api/documentation`.

### 5.2 Auth Module

#### POST /api/v1/auth/register

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/register` |
| Authentication | None |
| Permission | None (public) |
| Rate limit | `throttle:auth` — 5/minute and 30/hour per normalized email and per IP |
| Description | Create a new user account and automatically send Laravel's native verification email. Issues no tokens. |

- **Request body (all required):**

    | Field | Type | Rules |
    |---|---|---|
    | `name` | string | required, max 255 |
    | `email` | string (email) | required, valid email, max 255, unique across `users` |
    | `password` | string | required, min 8, must match `password_confirmation` |
    | `password_confirmation` | string | required |

    ```json
    { "name": "Jane Doe", "email": "jane@example.local", "password": "secret-password", "password_confirmation": "secret-password" }
    ```

- **Success:** `201`

    ```json
    {
        "message": "Account registered successfully. A verification email has been sent to your email address.",
        "status_code": 201,
        "data": { "uuid": "0f8b7c...", "name": "Jane Doe", "email": "jane@example.local", "email_verified_at": null }
    }
    ```

    `email_verified_at` is always `null` at registration.
- **Errors:** `422` (validation rules or duplicate email); `429` throttle.
- **Business workflow:** the user is created inside `DB::transaction()` (the model's `hashed` cast hashes the password; the `creating` hook generates the uuid). The queued native `VerifyEmail` notification is sent only after the transaction commits, carrying the signed link `GET /api/v1/auth/email/verify/{uuid}/{hash}` valid for 60 minutes.
- **Related actions:** login, email verify, email resend.

#### POST /api/v1/auth/login

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/login` |
| Authentication | None |
| Permission | None (public) |
| Rate limit | `throttle:auth` — 5/minute and 30/hour per normalized email and per IP |
| Description | Verify the credentials and issue a short-lived authorization code bound to the PKCE `code_challenge`. Exchange the code (with the `code_verifier`) at `POST /oauth/token`. |

- **Request body (all required):**

    | Field | Type | Rules |
    |---|---|---|
    | `email` | string (email) | required |
    | `password` | string | required |
    | `client_id` | string (uuid) | required — the seeded First Party PKCE Client id |
    | `redirect_uri` | string (url) | required — a redirect URI registered on the client |
    | `code_challenge` | string | required, 43–128 characters, only `A-Z a-z 0-9 - _` |
    | `code_challenge_method` | string | required, only `S256` (the `plain` downgrade path is closed by validation) |

- **Success:** `200`

    ```json
    { "message": "Logged in successfully.", "status_code": 200, "data": { "code": "def50200..." } }
    ```

- **Errors:** `422` — wrong credentials (`email`: "These credentials do not match our records."), unknown/inactive client or redirect URI mismatch (`client_id`: "The provided client or redirect URI is invalid."), or PKCE field rules; `429` throttle.
- **Business workflow:** credentials are checked against `users`; on success Passport's authorization server validates the client/PKCE request, approves it for the matched user, and the returned `code` is extracted from the issued redirect. The code is short-lived and single-use; it is bound to the challenge and can only be exchanged with the matching verifier.
- **Related actions:** `POST /oauth/token`, logout.

#### POST /oauth/token

| Item | Value |
|---|---|
| Method / path | `POST /oauth/token` (outside the `api/v1` prefix) |
| Authentication | None |
| Permission | None (public) |
| Rate limit | Passport's `throttle` — 60 requests/minute per IP |
| Description | Passport's OAuth 2.0 token endpoint: exchanges an authorization code for the first token pair and rotates the pair on refresh. Answers in the OAuth wire format, **not** the API envelope — the approved exception. |

- **Request body** (fields depend on `grant_type`; every field of the chosen grant is required):
    - `authorization_code` grant — exactly five fields: `grant_type=authorization_code`, `client_id`, `redirect_uri` (byte-identical to the login value), `code` (from the login response `data.code`), `code_verifier` (the original verifier whose S256 challenge was sent at login).
    - `refresh_token` grant — exactly three fields: `grant_type=refresh_token`, `client_id`, `refresh_token` (the token being rotated).

- **Success:** `200`

    ```json
    { "token_type": "Bearer", "expires_in": 900, "access_token": "eyJ...", "refresh_token": "def5..." }
    ```

    `expires_in` is the access-token lifetime in seconds (900 = 15 minutes by default). On the refresh grant the old pair is revoked before the new pair is returned.
- **Errors:** `400` `invalid_request` (missing field, with a `hint` naming it, e.g. `Check the redirect_uri parameter`) or `invalid_grant` (expired/used code, verifier mismatch, expired/revoked/unknown refresh token); `401` `invalid_client` (unknown or inactive client); `429` rate limit (with `Retry-After`). Error bodies are `{"error": "...", "error_description": "...", "hint": "..."}`.
- **Business workflow:** runs entirely on Passport/league's authorization server. Refresh rotation makes replayed refresh tokens permanently unusable.
- **Related actions:** login, logout.

#### POST /api/v1/auth/logout

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/logout` |
| Authentication | Bearer token required |
| Permission | None (authentication only) |
| Description | Revoke the current access token AND its associated refresh token. |

- **Request body:** none.
- **Success:** `200` `{"message": "Logged out successfully.", "status_code": 200, "data": []}`
- **Errors:** `401` unauthenticated; `500` server error.
- **Business workflow:** the presented token is revoked, then every active `oauth_refresh_tokens` row bound to it is revoked too, inside `DB::transaction()`. The access token immediately stops authenticating and the refresh token can no longer be exchanged.

#### GET /api/v1/auth/me

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/auth/me` |
| Authentication | Bearer token required |
| Permission | None (authentication only) |
| Description | Profile of the user owning the presented access token. |

- **Success:** `200`

    ```json
    {
        "message": "User retrieved successfully.",
        "status_code": 200,
        "data": { "uuid": "0f8b7c...", "name": "Jane Doe", "email": "jane@example.local", "email_verified_at": "2026-12-01T10:00:00.000000Z" }
    }
    ```

    `email_verified_at` is `null` until the verification link has been followed.
- **Errors:** `401` (unauthenticated or revoked/expired token); `500`.
- **Related actions:** email verify, email resend.

#### POST /api/v1/auth/forgot-password

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/forgot-password` |
| Authentication | None |
| Permission | None (public) |
| Rate limit | `throttle:password_reset` — 5/minute and 30/hour per normalized email and per IP; plus the native broker throttle (60 seconds per email) |
| Description | Send a password reset link through Laravel's native Password broker. |

- **Request body:** `email` (string, email format, max 255, required).
- **Success:** `200` — deliberately neutral: `{"message": "If the email address is registered, a password reset link has been sent to it.", "status_code": 200, "data": []}`
- **Errors:** `422` invalid email; `429` rate limiter or native broker throttle.
- **Business workflow:** the broker stores a hashed, expiring token (`password_reset_tokens`, 60 minutes) and mails the native `ResetPassword` notification. The link is built from `FRONTEND_URL` (default: the API URL) as `{frontend}/reset-password?token=...&email=...`. Unknown addresses get the same answer, so the endpoint cannot enumerate accounts.
- **Related actions:** reset-password.

#### POST /api/v1/auth/reset-password

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/reset-password` |
| Authentication | None |
| Permission | None (public) |
| Rate limit | `throttle:password_reset` — 5/minute and 30/hour per normalized email and per IP |
| Description | Complete the password reset with the emailed token through Laravel's native Password broker. |

- **Request body (all required):** `token` (string, from the emailed link), `email` (string, email format, max 255), `password` (string, min 8, confirmed), `password_confirmation` (string).
- **Success:** `200` `{"message": "The password has been reset successfully.", "status_code": 200, "data": []}`
- **Errors:** `422` — invalid/expired/used token or unknown email ("This password reset token is invalid or has expired.") or password rules; `429` throttle.
- **Business workflow:** the broker validates the hashed token, then — inside `DB::transaction()` — the password is updated (hashed by the model cast), the remember token is rotated, and the native `PasswordReset` event is dispatched. The token is single-use: replaying the request answers 422.
- **Related actions:** forgot-password, login.

#### GET /api/v1/auth/email/verify/{uuid}/{hash}

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/auth/email/verify/{uuid}/{hash}?expires=...&signature=...` |
| Route name | `verification.verify` |
| Authentication | None — the cryptographic signature **is** the authorization |
| Permission | None (public, signed link) |
| Description | Consume the signed verification link emailed by Laravel's native `VerifyEmail` notification. |

- **Path parameters:** `uuid` (string, uuid, required — the user's public identifier from the emailed link; lookup by uuid, never the database id), `hash` (string, required — `sha1(email)` of the addressed user).
- **Query parameters:** `expires` (integer timestamp, required — part of the signed URL; 60 minutes), `signature` (string, required — HMAC of the URL).
- **Request body:** none.
- **Success:** `200` `{"message": "The email address has been verified successfully.", "status_code": 200, "data": []}` — following an already-consumed link stays idempotently successful.
- **Errors:** `403` expired or tampered signature ("This verification link is invalid or has expired.") — rejected by the `signed` middleware before the controller runs; `404` no user exists for the uuid; `422` the hash does not match the user's email.
- **Business workflow:** the user is resolved by uuid; the hash is compared with `sha1(email)`; if not yet verified, `email_verified_at` is stamped and the native `Verified` event fires — inside `DB::transaction()`.
- **Related actions:** register, email resend, me.

#### POST /api/v1/auth/email/resend

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/auth/email/resend` |
| Authentication | Bearer token required |
| Permission | None (authentication only) |
| Rate limit | `throttle:email_resend` — 6/minute and 30/hour per authenticated user id |
| Description | Re-send the native verification email for the authenticated user. |

- **Request body:** none.
- **Success:** `200` `{"message": "Verification email sent successfully.", "status_code": 200, "data": []}`
- **Errors:** `401` unauthenticated; `422` the account's email is already verified ("The email address is already verified."); `429` throttle.
- **Related actions:** email verify, register.

### 5.3 Clinics Module

All endpoints require a Bearer token (`auth:api` at the route group) plus the listed permission. Clinics are the top-level business record: doctors are associated with them through the `doctor_clinic` pivot and appointments are booked at them.

#### GET /api/v1/clinics (List)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/clinics` |
| Authentication | Bearer token |
| Permission | `clinics-list` |
| Description | Paginated, sorted list of clinics. |

- **Query parameters:**

    | Parameter | Type | Required | Default | Allowed | Description |
    |---|---|---|---|---|---|
    | `per_page` | integer | no | 15 | positive integers | Records per page |
    | `sortBy` | string | no | `id` | `id`, `uuid`, `name`, `created_at` | Sort column; any other value falls back to `id` |
    | `sortDirection` | string | no | `desc` | `asc`, `desc` | Sort direction; any other value falls back to `desc` |

    No filters beyond sorting/pagination are implemented for this module.
- **Success:** `200` with the paginator nested in `data`:

    ```json
    {
        "message": "Clinics retrieved successfully.",
        "status_code": 200,
        "data": {
            "data": [
                { "uuid": "0c221a30-...", "name": "Central Clinic", "address": "123 Main Street", "phone": "+1 555 0100", "email": "info@central.test", "created_at": "2026-12-01T10:00:00.000000Z" }
            ],
            "links": { "first": "...", "last": "...", "prev": null, "next": null },
            "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
        }
    }
    ```

- **Errors:** `401`, `403` (missing `clinics-list`), `500`.
- **Business workflow:** read-only; `orderBy` is applied before `paginate`; the result is transformed through `ClinicListResource`.

#### POST /api/v1/clinics (Create)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/clinics` |
| Authentication | Bearer token |
| Permission | `clinics-create` |
| Description | Create a new clinic. |

- **Request body:**

    | Field | Type | Required | Rules |
    |---|---|---|---|
    | `name` | string | yes | required, string, max 255 |
    | `address` | string | no | nullable, string, max 255 |
    | `phone` | string | no | nullable, string, max 255 |
    | `email` | string (email) | no | nullable, valid email, max 255 |

    ```json
    { "name": "Central Clinic", "address": "123 Main Street", "phone": "+1 555 0100", "email": "info@central.test" }
    ```

- **Success:** `200` — the created clinic in the Show Resource shape (`uuid`, `name`, `address`, `phone`, `email`, `created_at`; no `doctors` key on create).
- **Errors:** `401`, `403`, `422` validation, `500`.
- **Business workflow:** created inside `DB::transaction()`; the `creating` hook generates the uuid.

#### GET /api/v1/clinics/{uuid} (Show)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/clinics/{uuid}` |
| Authentication | Bearer token |
| Permission | `clinics-show` |
| Description | A single clinic with its associated doctors. |

- **Path parameter:** `uuid` (string, uuid, required) — looked up by `uuid`; an unknown uuid answers 404.
- **Success:** `200` — Show Resource shape plus the associated doctors:

    ```json
    {
        "message": "Clinics retrieved successfully.",
        "status_code": 200,
        "data": {
            "uuid": "0c221a30-...", "name": "Central Clinic", "address": "123 Main Street", "phone": "+1 555 0100", "email": "info@central.test", "created_at": "2026-12-01T10:00:00.000000Z",
            "doctors": [ { "uuid": "01932f5a-...", "name": "Dr. Jane Doe", "specialty": "Cardiology" } ]
        }
    }
    ```

- **Errors:** `401`, `403`, `404` ("Clinic not found."), `500`.

#### PUT /api/v1/clinics/{uuid} (Update)

| Item | Value |
|---|---|
| Method / path | `PUT /api/v1/clinics/{uuid}` |
| Authentication | Bearer token |
| Permission | `clinics-update` |
| Description | Update a clinic. Every field is optional — only fields present in the payload are updated. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Request body:** same fields as Create with `sometimes` semantics: `name` (`sometimes|required|string|max:255`), `address`/`phone` (`sometimes|nullable|string|max:255`), `email` (`sometimes|nullable|email|max:255`).
- **Success:** `200` — updated clinic, Show Resource shape (no `doctors` key on update).
- **Errors:** `401`, `403`, `404` ("Clinic not found."), `422`, `500`.
- **Business workflow:** resolved by uuid and updated inside `DB::transaction()`.

#### DELETE /api/v1/clinics/{uuid} (Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/clinics/{uuid}` |
| Authentication | Bearer token |
| Permission | `clinics-delete` |
| Description | Delete a single clinic by uuid. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Success:** `200` `{"message": "Clinics deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404` ("Clinic not found."), `500`.
- **Business workflow:** deleted inside `DB::transaction()`. The database `ON DELETE CASCADE` constraints remove the clinic's `doctor_clinic` pivot rows and its appointments.

#### DELETE /api/v1/clinics/bulk-delete (Bulk Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/clinics/bulk-delete` |
| Authentication | Bearer token |
| Permission | `clinics-bulk-delete` |
| Description | Delete multiple clinics by a collection of uuids — **all-or-nothing**. |

- **Request body:** `uuids` (array of uuid strings, required, non-empty).

    ```json
    { "uuids": ["0c221a30-...", "d3b1f9a2-..."] }
    ```

- **Success:** `200` `{"message": "Clinics deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `422` (empty list, or one or more uuids do not exist — **nothing** is deleted), `500`.
- **Business workflow:** inside `DB::transaction()` the service counts the existing rows for the given uuids; if the count does not match, a `ValidationException` rolls the transaction back and no clinic is deleted. Deletion cascades to `doctor_clinic` pivot rows and appointments.

### 5.4 Doctors Module

All endpoints require a Bearer token plus the listed permission. A doctor must be associated with at least one clinic; the association lives in the `doctor_clinic` pivot and is managed through `clinic_uuids`.

#### GET /api/v1/doctors (List)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/doctors` |
| Authentication | Bearer token |
| Permission | `doctors-list` |
| Description | Paginated, sorted list of doctors, optionally filtered by clinic. |

- **Query parameters:**

    | Parameter | Type | Required | Default | Allowed | Description |
    |---|---|---|---|---|---|
    | `per_page` | integer | no | 15 | positive integers | Records per page |
    | `sortBy` | string | no | `id` | `id`, `uuid`, `name`, `created_at` | Sort column; other values fall back to `id` |
    | `sortDirection` | string | no | `desc` | `asc`, `desc` | Sort direction; other values fall back to `desc` |
    | `clinic_uuid` | string (uuid) | no | — | existing clinic uuids | Only doctors associated with this clinic (through the pivot) |

- **Success:** `200` — paginator in `data`; each item carries `uuid`, `name`, `specialty`, `phone`, `email`, `created_at` (`DoctorListResource`). Message: "Doctors retrieved successfully."
- **Errors:** `401`, `403`, `500`.
- **Business workflow:** when `clinic_uuid` is present the query is restricted with `whereHas('clinics')` against the pivot; read-only.

#### POST /api/v1/doctors (Create)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/doctors` |
| Authentication | Bearer token |
| Permission | `doctors-create` |
| Description | Create a doctor and associate it with the given clinics inside one transaction. |

- **Request body:**

    | Field | Type | Required | Rules |
    |---|---|---|---|
    | `name` | string | yes | required, string, max 255 |
    | `specialty` | string | no | nullable, string, max 255 |
    | `phone` | string | no | nullable, string, max 255 |
    | `email` | string (email) | no | nullable, valid email, max 255 |
    | `clinic_uuids` | array of uuid strings | yes | required, array, min 1; each value must exist in `clinics.uuid` |

    ```json
    { "name": "Dr. Jane Doe", "specialty": "Cardiology", "phone": "+1 555 0100", "email": "jane.doe@clinics.test", "clinic_uuids": ["0c221a30-..."] }
    ```

- **Success:** `200` — Show Resource shape (`uuid`, `name`, `specialty`, `phone`, `email`, `created_at`) plus `clinics: [{uuid, name}, ...]`.
- **Errors:** `401`, `403`, `422` (validation rules or an unknown clinic uuid), `500`.
- **Business workflow:** inside `DB::transaction()` the doctor is created and the clinic uuids are resolved into internal ids and synced onto the `doctor_clinic` pivot (each new pivot row gets its own uuid). Unknown clinic uuids are rejected by validation before any write.

#### GET /api/v1/doctors/{uuid} (Show)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/doctors/{uuid}` |
| Authentication | Bearer token |
| Permission | `doctors-show` |
| Description | A single doctor with the associated clinics. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Success:** `200` — Show Resource shape plus `clinics: [{uuid, name}, ...]`.
- **Errors:** `401`, `403`, `404` ("Doctor not found."), `500`.

#### PUT /api/v1/doctors/{uuid} (Update)

| Item | Value |
|---|---|
| Method / path | `PUT /api/v1/doctors/{uuid}` |
| Authentication | Bearer token |
| Permission | `doctors-update` |
| Description | Update a doctor. When `clinic_uuids` is present the clinic associations are re-synced inside the update transaction; when it is absent the current associations are kept. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Request body:** same fields as Create with `sometimes` semantics (`clinic_uuids`: `sometimes|required|array|min:1`, each uuid must exist).
- **Success:** `200` — updated doctor with `clinics`.
- **Errors:** `401`, `403`, `404` ("Doctor not found."), `422`, `500`.
- **Business workflow:** inside `DB::transaction()` the doctor is updated and, when `clinic_uuids` was sent, the pivot is replaced with `sync` (associations not in the payload are removed).

#### DELETE /api/v1/doctors/{uuid} (Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/doctors/{uuid}` |
| Authentication | Bearer token |
| Permission | `doctors-delete` |
| Description | Delete a single doctor by uuid. |

- **Success:** `200` `{"message": "Doctors deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404` ("Doctor not found."), `500`.
- **Business workflow:** deleted inside `DB::transaction()`; the `ON DELETE CASCADE` constraints remove the doctor's `doctor_clinic` pivot rows and its appointments.

#### DELETE /api/v1/doctors/bulk-delete (Bulk Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/doctors/bulk-delete` |
| Authentication | Bearer token |
| Permission | `doctors-bulk-delete` |
| Description | Delete multiple doctors by uuids — **all-or-nothing**. |

- **Request body:** `uuids` (array of uuid strings, required, non-empty).
- **Success:** `200` `{"message": "Doctors deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `422` (empty list or missing uuids — nothing is deleted), `500`.
- **Business workflow:** identical pattern to the clinics bulk delete — existence count checked inside the transaction; a mismatch rolls everything back. Deletion cascades to pivot rows and appointments.

### 5.5 Appointments Module

All endpoints require a Bearer token plus the listed permission. Patients are identified by manual details (no user account). Every appointment references a doctor AND a clinic, and the doctor must be associated with the appointment's clinic through the `doctor_clinic` pivot.

#### GET /api/v1/appointments (List)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/appointments` |
| Authentication | Bearer token |
| Permission | `appointments-list` |
| Description | Paginated, sorted list of patient appointments with status, doctor, and clinic filters. |

- **Query parameters:**

    | Parameter | Type | Required | Default | Allowed | Description |
    |---|---|---|---|---|---|
    | `per_page` | integer | no | 15 | positive integers | Records per page |
    | `sortBy` | string | no | `id` | `id`, `uuid`, `scheduled_at`, `status`, `created_at` | Sort column; other values fall back to `id` |
    | `sortDirection` | string | no | `desc` | `asc`, `desc` | Sort direction; other values fall back to `desc` |
    | `status` | string | no | — | `scheduled`, `completed`, `cancelled` | Filter by status |
    | `doctor_uuid` | string (uuid) | no | — | existing doctor uuids | Only appointments of this doctor |
    | `clinic_uuid` | string (uuid) | no | — | existing clinic uuids | Only appointments of this clinic |

- **Success:** `200` — paginator in `data`; each item carries `uuid`, `patient_name`, `patient_phone`, `scheduled_at`, `status`, `created_at` (`AppointmentListResource`). Message: "Appointments retrieved successfully."
- **Errors:** `401`, `403`, `500`.
- **Business workflow:** filters are combined with `where`/`whereHas`; read-only.

#### POST /api/v1/appointments (Create)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/appointments` |
| Authentication | Bearer token |
| Permission | `appointments-create` |
| Description | Book an appointment for a patient. The doctor must be associated with the clinic (pivot); a violation answers 422. `status` defaults to `scheduled` when absent. |

- **Request body:**

    | Field | Type | Required | Rules |
    |---|---|---|---|
    | `doctor_uuid` | string (uuid) | yes | required; must exist in `doctors.uuid` |
    | `clinic_uuid` | string (uuid) | yes | required; must exist in `clinics.uuid` |
    | `patient_name` | string | yes | required, string, max 255 |
    | `patient_phone` | string | no | nullable, string, max 255 |
    | `patient_notes` | string | no | nullable, string, max 255 |
    | `scheduled_at` | string (date-time) | yes | required, valid date |
    | `status` | string | no | nullable; one of `scheduled`, `completed`, `cancelled` (AppointmentStatus enum); defaults to `scheduled` |

    ```json
    { "doctor_uuid": "01932f5a-...", "clinic_uuid": "0c221a30-...", "patient_name": "John Doe", "patient_phone": "+1 555 0100", "patient_notes": "Annual checkup", "scheduled_at": "2026-12-15 10:00:00", "status": "scheduled" }
    ```

- **Success:** `200` — Show Resource shape:

    ```json
    {
        "message": "Appointments created successfully.",
        "status_code": 200,
        "data": {
            "uuid": "aa10b2c3-...", "patient_name": "John Doe", "patient_phone": "+1 555 0100", "patient_notes": "Annual checkup",
            "scheduled_at": "2026-12-15T10:00:00.000000Z", "status": "scheduled", "created_at": "2026-12-01T10:00:00.000000Z",
            "doctor": { "uuid": "01932f5a-...", "name": "Dr. Jane Doe", "specialty": "Cardiology" },
            "clinic": { "uuid": "0c221a30-...", "name": "Central Clinic" }
        }
    }
    ```

- **Errors:** `401`, `403`, `422` (validation rules, unknown doctor/clinic uuid, or the doctor not associated with the clinic), `500`.
- **Business workflow:** inside `DB::transaction()` the doctor and clinic are resolved by uuid and the pivot is checked (`DoctorClinic` row for the pair must exist); a violation raises `ValidationException` with `doctor_uuid`: "The selected doctor is not associated with the selected clinic." and nothing is written. The public uuids are stored as the internal `doctor_id`/`clinic_id` foreign keys.

#### GET /api/v1/appointments/{uuid} (Show)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/appointments/{uuid}` |
| Authentication | Bearer token |
| Permission | `appointments-show` |
| Description | A single appointment with its doctor and clinic. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Success:** `200` — Show Resource shape (`uuid`, `patient_name`, `patient_phone`, `patient_notes`, `scheduled_at`, `status`, `created_at`, `doctor {uuid, name, specialty}`, `clinic {uuid, name}`).
- **Errors:** `401`, `403`, `404` ("Appointment not found."), `500`.

#### PUT /api/v1/appointments/{uuid} (Update)

| Item | Value |
|---|---|
| Method / path | `PUT /api/v1/appointments/{uuid}` |
| Authentication | Bearer token |
| Permission | `appointments-update` |
| Description | Update an appointment. Every field is optional. When `doctor_uuid` or `clinic_uuid` is present, the association is re-validated against the **effective pair** (the provided value or the record's current other side) — a violation answers 422 and nothing changes. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Request body:** all fields optional with `sometimes` semantics — `doctor_uuid`, `clinic_uuid`, `patient_name`, `patient_phone`, `patient_notes`, `scheduled_at`, `status` (enum). Passing `patient_phone`/`patient_notes` explicitly as `null` clears them.
- **Success:** `200` — updated appointment with `doctor` and `clinic`.
- **Errors:** `401`, `403`, `404` ("Appointment not found."), `422` (rules or the effective doctor/clinic pair is not associated), `500`.
- **Business workflow:** inside `DB::transaction()` the effective doctor is the provided `doctor_uuid` or the record's current doctor; the effective clinic likewise. The pivot is checked for the effective pair before any write, so moving an appointment to an unassociated doctor/clinic combination is rejected atomically.

#### DELETE /api/v1/appointments/{uuid} (Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/appointments/{uuid}` |
| Authentication | Bearer token |
| Permission | `appointments-delete` |
| Description | Delete a single appointment by uuid. |

- **Success:** `200` `{"message": "Appointments deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404` ("Appointment not found."), `500`.

#### DELETE /api/v1/appointments/bulk-delete (Bulk Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/appointments/bulk-delete` |
| Authentication | Bearer token |
| Permission | `appointments-bulk-delete` |
| Description | Delete multiple appointments by uuids — **all-or-nothing**. |

- **Request body:** `uuids` (array of uuid strings, required, non-empty).
- **Success:** `200` `{"message": "Appointments deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `422` (empty list or missing uuids — nothing is deleted), `500`.
- **Business workflow:** same all-or-nothing pattern — the existence count is checked inside the transaction and a mismatch rolls the operation back.

### 5.6 Roles & Permissions Module

All endpoints require a Bearer token plus the listed permission. Roles and permissions are stored with Spatie Laravel Permission on the `api` guard; both models carry a public `uuid`. Every write clears the Spatie permission cache, so changes take effect immediately.

**Admin protections (business rules):** the role named `Admin` cannot be modified (renamed), deleted, or included in a bulk delete, and permissions can never be removed from it — the Admin role must retain all available permissions. Violations answer `422` with a `role` error message.

#### GET /api/v1/roles (List)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/roles` |
| Authentication | Bearer token |
| Permission | `roles-list` |
| Description | Paginated, sorted list of roles. |

- **Query parameters:** `per_page` (default 15), `sortBy` (allowed: `id`, `uuid`, `name`, `created_at`; default `id`), `sortDirection` (`asc`/`desc`; default `desc`). Invalid values fall back to the defaults.
- **Success:** `200` — paginator in `data`; each item carries `uuid` and `name` (`RoleListResource`). Message: "Roles retrieved successfully."
- **Errors:** `401`, `403`, `500`.

#### POST /api/v1/roles (Create)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/roles` |
| Authentication | Bearer token |
| Permission | `roles-create` |
| Description | Create a role on the `api` guard. Role names must be unique. |

- **Request body:** `name` (string, required, max 255, unique across `roles.name`).
- **Success:** `200` — Role Show Resource: `{uuid, name, permissions: [], created_at, updated_at}` (a new role has no permissions).
- **Errors:** `401`, `403`, `422` (missing or duplicate name), `500`.
- **Business workflow:** created inside `DB::transaction()` with `guard_name = api`; the permission cache is cleared afterwards.

#### GET /api/v1/roles/permissions (Permissions List)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/roles/permissions` |
| Authentication | Bearer token |
| Permission | `permissions-list` |
| Description | Paginated, sorted list of every permission available for role assignment. |

- **Query parameters:** `per_page` (default 15), `sortBy` (allowed: `id`, `uuid`, `name`; default `id`), `sortDirection` (default `desc`).
- **Success:** `200` — paginator in `data`; each item carries `uuid` and `name` (`PermissionListResource`, e.g. `"roles-list"`). Message: "Permissions retrieved successfully."
- **Errors:** `401`, `403`, `500`.

#### DELETE /api/v1/roles/bulk-delete (Bulk Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/roles/bulk-delete` |
| Authentication | Bearer token |
| Permission | `roles-bulk-delete` |
| Description | Delete all roles whose uuids are provided — **all-or-nothing**; every uuid must exist and the Admin role is always rejected. |

- **Request body:** `uuids` (array of uuid strings, required, min 1; duplicates are de-duplicated before the existence check).
- **Success:** `200` `{"message": "Roles deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `422` (a uuid was not found, or the Admin role was included — nothing is deleted), `500`.
- **Business workflow:** all uuids are resolved first (all-or-nothing, outside the transaction), each role is checked against the Admin protection, then all roles are deleted one by one inside a single `DB::transaction()`; the permission cache is cleared.

#### GET /api/v1/roles/{uuid} (Show)

| Item | Value |
|---|---|
| Method / path | `GET /api/v1/roles/{uuid}` |
| Authentication | Bearer token |
| Permission | `roles-show` |
| Description | A single role with the permissions assigned to it. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Success:** `200`

    ```json
    {
        "message": "Roles retrieved successfully.",
        "status_code": 200,
        "data": {
            "uuid": "3d1f4c52-...", "name": "Admin",
            "permissions": [ { "uuid": "9b76e738-...", "name": "roles-list" } ],
            "created_at": "2026-12-01T10:00:00.000000Z", "updated_at": "2026-12-01T10:00:00.000000Z"
        }
    }
    ```

- **Errors:** `401`, `403`, `404` ("The requested resource was not found."), `500`.

#### PUT /api/v1/roles/{uuid} (Update)

| Item | Value |
|---|---|
| Method / path | `PUT /api/v1/roles/{uuid}` |
| Authentication | Bearer token |
| Permission | `roles-update` |
| Description | Rename a role. Names stay unique; the Admin role cannot be modified. |

- **Path parameter:** `uuid` (string, uuid, required).
- **Request body:** `name` (string, `sometimes|required`, max 255, unique ignoring the addressed role).
- **Success:** `200` — Role Show Resource.
- **Errors:** `401`, `403`, `404`, `422` (duplicate name or "The Admin role cannot be modified."), `500`.
- **Business workflow:** resolved by uuid; the Admin check runs before the rename; the permission cache is cleared after the write.

#### DELETE /api/v1/roles/{uuid} (Delete)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/roles/{uuid}` |
| Authentication | Bearer token |
| Permission | `roles-delete` |
| Description | Delete a single role by uuid. The Admin role cannot be deleted. The role's user and permission assignments are removed with it (database cascade). |

- **Path parameter:** `uuid` (string, uuid, required).
- **Success:** `200` `{"message": "Roles deleted successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404`, `422` ("The Admin role cannot be deleted."), `500`.

#### POST /api/v1/roles/{uuid}/permissions (Assign Permissions)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/roles/{uuid}/permissions` |
| Authentication | Bearer token |
| Permission | `roles-assign-permissions` |
| Description | Set the role's permissions to **exactly** the given set (Spatie `syncPermissions`). Takes effect immediately. |

- **Path parameter:** `uuid` (string, uuid, required) — the role.
- **Request body:** `permission_uuids` (array of uuid strings, required, min 1; each must exist in `permissions.uuid`; duplicates are de-duplicated).
- **Success:** `200` `{"message": "Permissions assigned successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404` (unknown role uuid), `422` (unknown permission uuid), `500`.
- **Business workflow:** inside `DB::transaction()` the permissions are resolved all-or-nothing and synced — permissions previously assigned to the role but absent from the payload are removed. The permission cache is cleared.

#### DELETE /api/v1/roles/{uuid}/permissions (Remove Permissions)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/roles/{uuid}/permissions` |
| Authentication | Bearer token |
| Permission | `roles-remove-permissions` |
| Description | Revoke the given permissions from the role. Removing permissions from the Admin role is rejected — the Admin role must retain all available permissions. |

- **Path parameter:** `uuid` (string, uuid, required) — the role.
- **Request body:** `permission_uuids` (array of uuid strings, required, min 1; each must exist).
- **Success:** `200` `{"message": "Permissions removed successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404`, `422` (unknown uuids, or "The Admin role must retain all available permissions."), `500`.
- **Business workflow:** inside `DB::transaction()` each permission is revoked individually (`revokePermissionTo`); other assignments remain untouched. The permission cache is cleared.

#### POST /api/v1/roles/{uuid}/users (Assign Role to Users)

| Item | Value |
|---|---|
| Method / path | `POST /api/v1/roles/{uuid}/users` |
| Authentication | Bearer token |
| Permission | `roles-assign-users` |
| Description | Assign this role to every user whose uuid is provided. Assigning a role the user already has is idempotent. |

- **Path parameter:** `uuid` (string, uuid, required) — the role.
- **Request body:** `user_uuids` (array of uuid strings, required, min 1; each must exist in `users.uuid`; duplicates are de-duplicated).
- **Success:** `200` `{"message": "Role assigned successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404`, `422` (unknown user uuid), `500`.
- **Business workflow:** inside `DB::transaction()` every user is resolved all-or-nothing and the role is assigned individually (`assignRole`); the permission cache is cleared.

#### DELETE /api/v1/roles/{uuid}/users (Remove Role from Users)

| Item | Value |
|---|---|
| Method / path | `DELETE /api/v1/roles/{uuid}/users` |
| Authentication | Bearer token |
| Permission | `roles-remove-users` |
| Description | Remove this role from every user whose uuid is provided. |

- **Path parameter:** `uuid` (string, uuid, required) — the role.
- **Request body:** `user_uuids` (array of uuid strings, required, min 1; each must exist in `users.uuid`).
- **Success:** `200` `{"message": "Role removed successfully.", "status_code": 200, "data": []}`
- **Errors:** `401`, `403`, `404`, `422` (unknown user uuid), `500`.
- **Business workflow:** inside `DB::transaction()` every user is resolved all-or-nothing and the role is removed individually (`removeRole`); the permission cache is cleared.

## 6. Collections and Resources

| Resource | Module | Used by | Fields |
|---|---|---|---|
| `ClinicListResource` | Clinics | List | `uuid`, `name`, `address`, `phone`, `email`, `created_at` |
| `ClinicShowResource` | Clinics | Show, Create, Update | List fields + `doctors` array (`uuid`, `name`, `specialty`) — `doctors` present only when the relation is loaded (Show) |
| `DoctorListResource` | Doctors | List | `uuid`, `name`, `specialty`, `phone`, `email`, `created_at` |
| `DoctorShowResource` | Doctors | Show, Create, Update | List fields + `clinics` array (`uuid`, `name`) — `clinics` present only when loaded (Show/Create/Update) |
| `AppointmentListResource` | Appointments | List | `uuid`, `patient_name`, `patient_phone`, `scheduled_at`, `status`, `created_at` |
| `AppointmentShowResource` | Appointments | Show, Create, Update | List fields + `patient_notes`, `doctor` object (`uuid`, `name`, `specialty`), `clinic` object (`uuid`, `name`) — relationship fields present only when loaded |
| `RoleListResource` | Roles & Permissions | Roles List | `uuid`, `name` |
| `RoleShowResource` | Roles & Permissions | Roles Show/Create/Update | `uuid`, `name`, `permissions` array (`uuid`, `name`), `created_at`, `updated_at` — `permissions` present only when loaded |
| `PermissionListResource` | Roles & Permissions | Permissions List | `uuid`, `name` |

Notes:

- All timestamps are serialized as ISO-8601 (`toISOString()`), e.g. `2026-12-01T10:00:00.000000Z`.
- Nullable fields serialize as JSON `null` when unset.
- The Auth module has no Resources: its endpoints return token lifecycle payloads and the user profile built directly in the controller.
- `status` on appointments is the `AppointmentStatus` backed enum value (`scheduled` | `completed` | `cancelled`) serialized as a plain string.

## 7. Relationships and Data Dependencies

| Relationship | Type | Referenced by (public field) | Required | API operations |
|---|---|---|---|---|
| Doctor ↔ Clinic | many-to-many through `doctor_clinic` (unique pair) | `clinic_uuids` on doctor create/update; `clinic_uuid` filter on doctors list | at least one clinic on create | Doctors create/update sync the pivot; Appointments create/update validate against it |
| Appointment → Doctor | many-to-one | `doctor_uuid` | yes | Appointments create/update resolve it to `doctor_id` |
| Appointment → Clinic | many-to-one | `clinic_uuid` | yes | Appointments create/update resolve it to `clinic_id` |
| Role → Permission | many-to-many (Spatie `role_has_permissions`) | `permission_uuids` | — | Roles assign/remove permissions |
| User → Role | many-to-many morph (Spatie `model_has_roles`) | `user_uuids` | — | Roles assign/remove users |
| User → Permission | many-to-many morph (Spatie `model_has_permissions`) | — (direct assignments unused by the API) | no | — |
| Deleting a clinic or doctor | cascade | — | — | Removes pivot rows and appointments at the database level |

## 8. Pagination and Sorting

- Standard parameters on every List endpoint: `sortBy` (default `id`), `per_page` (default 15 — `Helpers::getPagination()`, which reads the `paginate` query parameter when present, otherwise 15), `sortDirection` (default `desc`, restricted to `asc`/`desc`).
- Sort columns are validated against a per-module whitelist and any other value falls back to `id`, so a request value can never control SQL sorting:
    - clinics: `id`, `uuid`, `name`, `created_at`
    - doctors: `id`, `uuid`, `name`, `created_at`
    - appointments: `id`, `uuid`, `scheduled_at`, `status`, `created_at`
    - roles: `id`, `uuid`, `name`, `created_at`
    - permissions: `id`, `uuid`, `name`
- `orderBy()` is always applied before `paginate()`.
- The paginator structure nests inside the response envelope's `data`: `data.data` (records), `data.links` (first/last/prev/next), and `data.meta` (current_page, from, last_page, path, per_page, to, total).

## 9. Rate Limiting Summary

| Limiter | Guards | Limits | Buckets |
|---|---|---|---|
| `api` | every `/api/v1` route | 60/minute | per authenticated user id, or per IP for guests |
| `auth` | login, register | 5/minute and 30/hour | per normalized email AND per IP (four independent windows) |
| `password_reset` | forgot-password, reset-password | 5/minute and 30/hour | per normalized email AND per IP |
| `email_resend` | email/resend | 6/minute and 30/hour | per authenticated user id |
| Passport `throttle` | `POST /oauth/token` | 60/minute | per IP |
| Native broker throttle | forgot-password | one link per email per 60 seconds | per email address |

## 10. Swagger/OpenAPI Consistency

The Swagger/OpenAPI document (served at `/api/documentation`, generated by L5-Swagger from the `@OA` annotations on the controllers) describes exactly the API documented here: the same methods, paths, authentication requirements, permissions (`x={"required-permission": ...}` extensions and the permission shown in each description), request fields and validation constraints, response structures, and status codes. This markdown file is also served publicly (with the runtime Public Authentication Configuration) by `GET /api/v1/documentation`.
