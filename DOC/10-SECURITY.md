# BookResa — Security Plan

## Principles
Secure authentication, password hashing, HTTPS, RBAC, strict tenant isolation, server-side authorization, validation, CSRF protection, rate limiting, secure sessions, audit logging, backups, error logging and payment security.

## Tenant security
Highest priority. Every tenant-owned read/write path validates tenant context and permissions.

Test forged resource IDs, forged tenant_id, direct URLs and manipulated requests.

## Authentication
Use Laravel/Fortify and enable only needed authentication features.

## Authorization
Combine Spatie Permission Teams with Laravel Policies/Gates and active tenant membership. Platform routes are guarded separately by active PlatformAdmin state and an explicit platform permission map; an unmapped admin route is denied rather than implicitly allowed. Role/permission controls are enforced in middleware/controllers, not by hiding navigation items.

Tenant-owned Eloquent models use tenant context/global scopes and guard writes against moving a record between tenants. Public or platform-level paths that intentionally bypass scopes must perform explicit ownership checks and remain covered by cross-tenant tests.

## Platform account security
Platform administrators can enroll their own TOTP authenticator from Admin → Account security. Setup, confirmation, recovery-code display/rotation and disabling require recent password confirmation. A confirmed TOTP setup is enforced by Fortify during subsequent logins. TOTP is available but is not globally mandatory for all platform admins in the current policy. Platform-wide enforcement requires a separate policy decision and rollout plan. Passkeys are disabled until a complete registration and account-management flow exists.

## Validation
Use Form Requests/server validation. Client validation is never the security boundary.

## Rate limiting
Protect login, registration, password reset, public booking creation, payment creation and relevant public/support endpoints.

## Payments
Never store raw card data. Verify provider webhook signatures and enforce idempotency.

## Commission and settlement controls

The current platform commission/payout actions require the finance permission. The payout ledger only reserves a recorded balance and records an external transfer reference; the application does not itself execute a bank or marketplace transfer. Marking a payout paid is a record of an externally completed transfer, not a transfer API call.

The monthly booking-allocation policy and cash ledger are implemented in code on main. Cash collections/refunds are tenant-scoped, checked against the booking's cash balance, recorded with actor/time/reference and audit events, and constrained by database tenant/booking integrity. Cash commission remittances are recorded separately from online payments and require a unique external transfer reference. Finance actions require platform finance permission. These controls do not create a bank transfer API or a full double-entry ledger; keep provider/legal approvals and production migration verification as release gates. Never trust a client-supplied tenant ID or treat a cash booking as a verified online payment. See DOC/17 and DOC/21.

## Files
Validate MIME/content, size, extension and dimensions where relevant. Store safely and process heavy transformations asynchronously.

## Audit logs
Record booking status changes, subscription changes, pricing changes, permission changes, suspension/reactivation and payment administration.

Never log passwords, card data, webhook secrets or access tokens.

## Backups
Back up MySQL and important files with retention, offsite copies and periodic restore tests.

## Secrets
Use environment variables/secret management. Never commit credentials.

## Headers
Production should use HTTPS, HSTS where safe, content-type protection, frame protection, referrer policy and an appropriate CSP.

## Dependency hygiene
Keep dependencies minimal and updated.
