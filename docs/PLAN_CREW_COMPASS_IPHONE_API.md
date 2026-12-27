# Crew Compass iPhone API plan

## Goal

Let a Crew Compass user upload a supported K4 roster or trip document from their iPhone, follow its processing status, and export one `.ics` calendar. The Crew Compass iPhone app is the sole supported client for v1. Reuse the upload, job-status, and calendar workflow from the [schedule extraction reference](PLAN_API.md). Partner onboarding and public API access are outside this release.

## OCR prerequisite complete

[Task 4, Make OCR resolution configurable](../TODO.md#completed-make-ocr-resolution-configurable), is complete in commit `46ca1e3`. Flight Plan Brief defaults to 200 DPI and supports 300 DPI through `OCR_RESOLUTION_DPI`. Both the page OCR cache and the document text cache include the resolution. Automated tests cover the settings and cache behavior. The comparison on a private image-only Flight Plan Brief fixture is pending for production tuning.

Task 4 affects `PdfImagePageTextExtractor` for Flight Plan Brief. The schedule path in `ScheduleInputResolver` reads selectable PDF text and runs OCR on screenshots. For v1, support Published Roster and Trip Information PDFs with selectable text, plus supported screenshots. If a PDF has no readable text, ask the user for a text-based copy or screenshots. Keep OCR settings server-side.

## Architecture and access

Crew Compass calls K4 Parser's Laravel API directly over HTTPS. Laravel authenticates the user, saves the upload privately, and queues extraction. A worker reuses the schedule parser and calendar generator. The app polls for status and downloads the resulting calendar through the same API.

The plan assumes Crew Compass users can sign in with existing K4 Parser accounts. Confirm the account source before implementing sign-in. If the app already has its own identity provider, use that provider's verified user identity and define the account mapping before exposing extraction routes.

- For K4 Parser accounts, issue a revocable per-device bearer token after sign-in. Laravel Sanctum is the proposed token provider and requires dependency approval. Use a `schedule:extract` ability, a proposed 30-day expiry, and sign-in again after expiry. Revoke the current token on sign-out and support revocation for a lost device. [Laravel Sanctum mobile authentication](https://laravel.com/docs/13.x/sanctum#mobile-application-authentication)
- Store the token in iOS Keychain and send it through `Authorization: Bearer`. Keep credentials out of URLs, logs, and the distributed app bundle. [Apple Keychain documentation](https://developer.apple.com/documentation/security/using-the-keychain-to-manage-user-secrets)
- Require an active, verified account with the existing `use-schedule-extractor` entitlement when issuing a token. Recheck eligibility on submission, status, and download. Scope each extraction to its owning user. Apply separate limits to sign-in, submissions, and polling, with a cap on active jobs per user.
- Bearer tokens establish user identity. The launch assumption is that eligible accounts and quotas are sufficient for an API with one supported client. If launch requires the server to verify that requests originate from genuine Crew Compass installations, add App Attest and decide how to handle unsupported devices before launch. [Apple App Attest documentation](https://developer.apple.com/documentation/devicecheck/establishing-your-app-s-integrity)

## Proposed v1 contract

| Method and path | Behavior |
| --- | --- |
| `POST /api/v1/auth/token` | For K4 Parser sign-in, exchange valid credentials for a device token and return its expiry. |
| `DELETE /api/v1/auth/token` | Revoke the caller's device token and return `204`. |
| `POST /api/v1/schedule-extractions` | Validate a multipart upload, reserve an extraction, and return `202` with `id`, `status`, `status_url`, and `expires_at`. |
| `GET /api/v1/schedule-extractions/{id}` | Return `pending`, `processing`, `completed`, or `failed`. Completed results include `event_count` and `download_url`. Failed results include a stable error code and a user-facing message. |
| `GET /api/v1/schedule-extractions/{id}/calendar` | Stream one authenticated, owner-only `text/calendar` attachment for a completed extraction. Return `409` if the extraction exists but has no completed calendar. |

- Accept one PDF or one to five JPEG, PNG, or WebP images, in upload order. Require the extension and detected MIME type to agree. Limit each file to 12 MiB and start with a 64 MiB request-body limit to accommodate five images plus multipart overhead. Align ingress, PHP, and Laravel limits. Set PDF page and decoded image pixel limits from representative files before launch.
- Optional `event_types[]` accepts the current filter values `flight` and `duty`. Omit it to export all calendar events. Return a failed extraction with a specific code when filtering removes all events. If any screenshot is unreadable or produces no events, fail the batch and identify its position so the user can replace it before exporting a potentially incomplete calendar.
- Require a UUID `Idempotency-Key` per upload attempt. Scope uniqueness to `(user_id, idempotency_key)` and compare a fingerprint of ordered file contents and normalized filters. A matching retry returns `200` with the same extraction and its current state. A changed payload with the same key returns `409`. Deduplicate concurrent submissions at the database boundary.
- Return snake_case JSON under `data` for success and `error` for request errors. Use `401` for invalid credentials or tokens, `403` for an ineligible account, `404` for an unknown, expired, or other user's extraction, `413` for excessive size, `422` for invalid uploads or filters, and `429` with `Retry-After` for throttling. Document that an accepted request with an unparseable schedule later returns `200` from status polling with `status: failed`.
- Return status and download paths on the same API origin. Require authentication for every request and send `Cache-Control: private, no-store` on sensitive responses.

## Implementation sequence

1. **Confirm identity and publish the app contract.** Confirm the account source and token provider, choose an access policy for the pilot, and turn the agreed endpoints, error codes, and sample responses into a first-party OpenAPI contract. Use the samples to build the iPhone flow against mocks while Laravel work proceeds.
2. **Share the schedule workflow.** Extract the session-independent parts of `JcaScheduleProcessor` so the web UI and queued API job share source resolution, parsing, merging, enrichment, and `IcsGenerator`. Keep web-owned `EngineResultCache` writes and the web partial-result policy at the web boundary. Reuse applicable upload rules and serialize API responses independently of the internal result DTOs.
3. **Add durable jobs and private storage.** Persist the owner, extraction UUID, state, idempotency data, artifact locations, expiry, and public error code. Dispatch only after the record and inputs are durable. Pass the extraction ID to the job, use a dedicated queue, and set bounded worker and OCR timeouts, retry only transient failures, and reconcile records left pending after a dispatch failure. Ensure duplicate deliveries cannot publish conflicting results. Mark a job completed only after its calendar is written.
4. **Apply retention.** Start with a configurable 24-hour window from acceptance for access and idempotency. Remove source uploads after processing terminates. Purge expired artifacts and idempotency data, abandoned uploads, and OCR temporary files. Bypass the schedule image OCR text cache for mobile jobs so its current 30-day lifetime cannot outlast the API policy. Keep operational logs to request IDs, outcome, timings, and counts. Exclude document contents, OCR text, filenames, and credentials.
5. **Connect the iPhone app.** Let the user choose a PDF or order screenshots. Convert unsupported image formats to a supported format while preserving legibility and orientation. Persist the key and job ID so an interrupted upload or app relaunch can resume safely. Poll while the status screen is active, back off under load, honor `Retry-After`, and stop at a terminal result. For a completed job, download the `.ics` file into temporary app storage and offer the system share sheet. Confirm the calendar import flow on a real iPhone before labeling the action **Add to Calendar**.

## Launch checks

- Run focused Laravel tests for token expiry and revocation, account entitlement, cross-user access, type and size limits, idempotency and concurrent retry, job failure and recovery, cleanup, and calendar authorization. Run the existing web schedule and export regression tests. Run Pint after PHP changes and Larastan once at the final integration checkpoint.
- On staging, verify that the proxy and worker accept the largest valid batch and reject excessive input. Measure processing time and memory on representative samples. Confirm that expired files and sensitive data are absent from storage and logs where the retention policy applies.
- Use a physical iPhone on Wi-Fi and cellular to test a supported PDF, a multi-screenshot roster, interruption and resume, a failed file, and calendar export. Verify event times across time zones and the display of all-day events. Enable the API for a small TestFlight group first and use a feature flag to control rollout.
