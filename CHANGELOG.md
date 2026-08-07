# Changelog

All notable changes to AdPilot are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] — 2026-08-07

### Added

#### Core architecture
- Domain-driven Laravel application layout (`AI`, `Ads`, `Social`, `Reports`, `Subscription`)
- Driver/strategy abstractions for LLM providers and ad/social platforms
- PostgreSQL + JSONB persistence with encrypted OAuth tokens at rest
- Redis queues with Laravel Horizon for AI generation, sync, and publish jobs

#### Auth & OAuth workflows
- Filament authentication (login, registration, password reset, email verification)
- Google Ads OAuth + multi-customer selection flow
- LinkedIn OAuth connector
- Sandbox connectors for social and paid-ad platforms (X, YouTube, TikTok, Snapchat, Google Ads)

#### AI engine
- AI Actions workflow with human-in-the-loop approval
- OpenRouter / Anthropic drivers plus `fake` driver for CI/Dusk
- Quota-aware generation by plan tier
- Structured ad recommendations (`PAUSE_CAMPAIGN`, `ADJUST_BUDGET`, `NONE`) with apply/dismiss

#### Filament admin
- Dashboard performance widgets and account re-authorization alerts
- Connected Accounts, Ad Campaigns, Smart Recommendations, AI Actions, AI Reports

#### Quality & DevOps
- Parallel PHPUnit suite (ParaTest)
- Full Laravel Dusk E2E coverage for primary Filament journeys
- k6 load test (`load_test.js`) for `/ping` and `/admin/login`
- GitHub Actions CI (PostgreSQL 16, Redis 7, PHPUnit, Dusk, k6)

### Security
- Responsible disclosure policy (`SECURITY.md`)
- Hardened `.gitignore` for env files, vendor, build, and Dusk artifacts

[1.0.0]: https://github.com/yousefbzaqout/ad-pilot/releases/tag/v1.0.0
