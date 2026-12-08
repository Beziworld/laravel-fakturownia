# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- Correction invoices (`createCorrection()` with `CorrectionRequest` and `CorrectionPosition`), proformas
  (`createProforma()`) and conversion of a proforma to a VAT invoice (`convertProformaToInvoice()`).
- KSeF status readback (`ksefStatus()`), KSeF errors, send date, verification link and corrected KSeF number on
  `Invoice`, with `isKsefPending()` and `hasKsefError()`; demo environment statuses are recognised.
- Webhook route protected by a secret token with `WebhookReceived` and `InvoiceChanged` events, plus
  `webhooks()` and `deleteWebhook()`.
- `invoicesBetween()`, list filters such as `kinds[]`, `payments()`, `payment()` and `invoicePayments()`.
- `Fakturownia::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertInvoiceCreated()`, `assertSentToKsef()` and `assertEmailSent()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of read-only requests with an exponential delay
  (`fakturownia.retry`).
- Optional request logging to a log channel without bodies or credentials (`fakturownia.log.channel`).
- `fakturownia:ping` command and a Fakturownia section in `php artisan about`.

### Changed

- The API token is sent in the `Authorization: Bearer` header instead of the URL or body, as the API recommends.
- `sendByEmail()` throws an `ApiException` when Fakturownia refuses the delivery with HTTP 200.

## [1.0.0] - 2026-11-04

### Added

- Initial release.
