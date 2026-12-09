# Changelog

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
