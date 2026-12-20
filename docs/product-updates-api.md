# Bambodia product delivery and update API (v1)

## Uploading releases
Product originals belong to Creator Studio → Digital products → Files/releases (Digital File Vault), not the Media Library, which is for previews. Each private file can be up to 1 GiB (1,073,741,824 bytes); the browser uses 8 MiB resumable requests. Incomplete sessions expire after 24 hours. Use separate artifacts for each exact platform, e.g. version `0.3.5`, `windows-x64` and `macos-arm64`. Do not overwrite a release. Windows EXE and macOS DMG installers should be packaged in ZIP archives. Documents, common audio/video, images and RAR are also accepted subject to content validation. Product listing publication, malware scan, manual original inspection, independent rights review and release approval remain required. Large malware scans are processed by the minute scheduler rather than the browser request. The “Share with existing verified purchasers” selection authorizes updates. Older versions remain available subject to active rights, scan and entitlement. Complimentary/manual grants only cover their original release.

## Authentication and update sequence
All calls must use HTTPS. Base: `https://bambodia.com/api/v1`. Authenticate using headers (never query parameters, logs, or embedded shared credentials):
- `Authorization: Bearer <customer's BAM license key>` — obtained by the purchaser from My Licenses after confirming their password.
- `X-Bambodia-Product: <nine-digit product public ID>`
- `X-Bambodia-Installation-Key: <64 lowercase hexadecimal characters>` — generate from 32 cryptographically random bytes on first launch, persist separately per installation in OS-protected credential storage. This is a possession credential, not a hardware fingerprint or cryptographic proof of hardware identity. Store the customer's license key securely as well. Do not send either value to another origin.
- `Accept: application/json`.

### Recommended simple integration (all application types)

Use one endpoint for activation, license verification and update discovery:

`POST https://bambodia.com/api/v1/installations/sync`

- First setup: the user enters their license key once. Send `{"activate":true,"target":"windows-x64","installed_version":"1.0.0"}`.
- Later launches and scheduled checks: send the same target and installed version without `activate`. This validates the already-active installation and reports the newest authorized approved release; it never silently activates a new slot.
- License-only verification: send `{}` (or `{"activate":true}` for explicit first setup). Target and installed version must be supplied together if checking updates.
- Windows, macOS and Linux clients use a securely stored installation key. Website/server-hosted applications instead use the normalized `X-Bambodia-Domain` header; never embed a purchaser key in public browser JavaScript. Both share the existing license activation limit.
- If an update is available, show the version and release notes and one **Update** button. GET the returned `latest.download_url` with the same headers; do not PUT or send credentials to a different origin. The approved artifact remains private and its SHA-256 and size must match before the client verifies the publisher signature and installs under its own safe update mechanism.

The sync response contains `valid`, `status` (active), `license_id`, `product_id`, `tier`, `expires_at`, `updates_checked` and `check_again_after_seconds`. When target/version are supplied it also returns the existing check response fields `installed_version`, `update_available` and `latest`. It is non-cacheable. A 403 means invalid credentials or inactive installation; 409 means an activation limit or other conflict, 422 indicates malformed input, and 429 means to back off.

Publishing an approved shared release makes it discoverable on the next client poll. Bambodia is a product-independent license and release service; it does not run, install, or modify the standalone client application. No socket connection or second login is required. Publisher signature verification, user-controlled installation, safe extraction and rollback belong to the client updater. Unsigned desktop installers must not be installed automatically.

### Existing endpoint compatibility

| Method | Path | Payload / behavior |
|---|---|---|
| POST | /licenses/device/activate | Empty body. Activates the device in a licensed slot; repeated activation is idempotent. |
| POST | /licenses/device/validate | Empty body. Validates the active installation. |
| POST | /licenses/device/deactivate | Empty body. Releases that installation slot. |
| POST | /product-updates/check | JSON: `{"target":"windows-x64","installed_version":"0.3.5"}`. Selects greatest approved authorized version for the exact target. |
| GET | /product-updates/{artifact_id}/download | Same authentication headers. Downloads the private artifact (no-store, attachment, SHA-256 header). |

The existing domain-based POST activation and validation APIs remain supported. An already active domain installation may use `X-Bambodia-Domain` instead of `X-Bambodia-Installation-Key` on update calls. Domain and desktop activations share the existing activation limit. A purchaser who loses the installation key can reset their active installation slots after password and explicit confirmation in My Licenses. 

Example check response (illustrative):
```json
{
  "valid": true,
  "product_id": 123456789,
  "installed_version": "0.3.5",
  "update_available": true,
  "latest": {
    "artifact_id": "42",
    "version": "0.3.6",
    "target": "windows-x64",
    "format": "zip",
    "size_bytes": 313000000,
    "sha256": "<64 hex digits>",
    "release_notes": "Release notes",
    "approved_at": "2026-12-19T12:00:00Z",
    "download_url": "https://bambodia.com/api/v1/product-updates/42/download"
  },
  "check_again_after_seconds": 3600
}
```
`latest` can be null; a version older/equal to the installed version is never an available upgrade. Targets: universal, website, windows-x64, windows-arm64, macos-universal, macos-arm64, macos-x64, linux-x64, linux-arm64. Explicitly request the correct platform; no cross-platform fallback. Use numeric major.minor.patch (e.g. 0.3.5).

On 403 check license, payment/entitlement, activation, and account status; 409 indicates conflict/integrity failure or slot limit; 422 malformed input; 429 back off and honor Retry-After. Never interpret a network outage as a successful license check. The desktop app should poll when launched and periodically with a jittered timer, display release notes and size, offer a user-controlled install/update, stream the download to a temporary file, verify size and SHA-256, verify the platform publisher signature (Windows Authenticode/macOS code signing and notarization), and safely install using its own signed updater. Reject cross-origin redirects, unexpected targets, or a downgrade. SHA-256 alone does not authenticate the publisher. Bambodia does not execute product installers or force installations. The desktop application's updater integration is separate from server-side delivery.

On new shared release approval, existing eligible verified purchasers receive an account notification and an email outbox message, subject to email preferences and configured delivery; no notification on raw upload before approval. Existing active installed software learns about approved updates on polling. No real purchase or license is created by these endpoints.
