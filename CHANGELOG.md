# Changelog

## 1.0.0 - 2026-12-09

First stable release. The public API (the `teneo` mail transport, the webhook route, the events and the Artisan
commands) now follows semantic versioning.

### Added

- `php artisan teneo:webhook:setup` creates the webhook endpoint through the Teneo console API (`--dry-run`,
  `--replace`, `--events`, `--accounts`, `--description`, `--write-env`), `teneo:webhook:list` and `teneo:webhook:delete`.
- `Teneo\Laravel\Api\Webhooks`, a client for the console webhook API, with typed `ConsoleException`s.
- `teneo.api_key` (`TENEO_API_KEY`) and `teneo.console_url` (`TENEO_CONSOLE_URL`).
- `teneo:check` validates `TENEO_API_KEY` when it is set.
- `MessageOpened` and `MessageClicked` events for `message.opened` and `message.clicked`, with the label of the relay
  (`person`, `privacy_proxy` or `bot`), its reason, the IP address, the user agent and, for clicks, the clicked URL.
  Helpers: `isHuman()`, `isPrivacyProxy()`, `isBot()`, `classification()`, `reason()`, `ip()`, `userAgent()` and `url()`.
- `TrackingClassification` enum.
- Accessors on `DeliveryEvent` for fields that were only in the raw payload: `smtpCode()`, `enhancedCode()`,
  `sendingIp()`, `queuedAt()`, `dropDetail()`, `complaintSource()`, `complaintType()`, `complaintRecipientDomain()` and
  `complaintReportedAt()`.
- `MessageBounced::isHardBounce()`.
- `Teneo\Laravel\Webhook\Signature::verify()` and `failure()`, to verify a webhook signature without the middleware.
  One secret or a list of secrets (while a secret is being replaced) is accepted.
- `teneo.webhook.tolerance` (`TENEO_WEBHOOK_TOLERANCE`) sets the allowed difference of the request timestamp, default 300 seconds.
- README sections on credentials, on reading bounces, complaints and tracking, and on matching events to messages.
- Larastan (level 8, no baseline), a Pint check and Dependabot. CI now runs PHP 8.2 to 8.5 with Laravel 11 to 13, on
  prefer-lowest and prefer-stable.

### Changed

- The minimum version of `orchestra/testbench` for development is 9.5.
- The middleware uses `Signature` for the check. `VerifySignature::decodeSecret()` and `VerifySignature::TOLERANCE_SECONDS` still work.

## 0.1.1 - 2026-12-09

### Fixed

- The `teneo` API transport now sends `return_path` with the MIME message: the address of the `Sender` header, else
  the first `From` address (the envelope sender, as with SMTP). Without it the API sent mail with an empty
  Return-Path (`<>`).

## 0.1.0 - 2026-12-03

- Mail transport `teneo` over SMTP (default) or the submission API.
- Tags and metadata from `Mailable::tag()` and `Mailable::metadata()`, sent as `X-Tag` and `X-Metadata`.
- Signed webhook endpoint (`POST /teneo/webhook`) that dispatches one Laravel event per delivery event.
- `php artisan teneo:check` to test a relay login without sending mail.
