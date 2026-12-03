# Changelog

## 0.1.0 - 2026-12-03

- Mail transport `teneo` over SMTP (default) or the submission API.
- Tags and metadata from `Mailable::tag()` and `Mailable::metadata()`, sent as `X-Tag` and `X-Metadata`.
- Signed webhook endpoint (`POST /teneo/webhook`) that dispatches one Laravel event per delivery event.
- `php artisan teneo:check` to test a relay login without sending mail.
