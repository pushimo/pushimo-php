# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.0.0] - Unreleased

### Added

- `Client::send()` for `POST /v1/push` with every supported field: `source`, `title`, `message`, `priority`, `url`, `image_url`, `metadata`, `dedupe_key`, `devices`.
- `Client::account()` (`GET /v1/account`) and `Client::usage()` (`GET /v1/usage`).
- Typed results with quota and rate-limit headers, typed exceptions for every API error.
- Automatic retries for network errors, timeouts, 409, 429 and 5xx, with one `Idempotency-Key` per send.
- Default cURL transport with keep-alive, no redirects, TLS verification always on; pluggable `Transport` interface.
- Requires Pushimo API 0.10.0 or later (contract v1.9).
