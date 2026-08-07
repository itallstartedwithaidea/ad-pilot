<!--
This file is the suggested GitHub Release body for tag v1.0.0.
Create the release via GitHub UI or:
  gh release create v1.0.0 --title "🚀 AdPilot v1.0.0 — Initial Stable Release" --notes-file .github/RELEASE_v1.0.0.md
-->

## Highlights

AdPilot **v1.0.0** is the first stable public release of an AI-driven multi-platform campaign and ad management SaaS built with Laravel, Filament PHP, PostgreSQL, Redis/Horizon, and Google Ads integration.

## Core architecture

- Domain-driven modules: **AI**, **Ads**, **Social**, **Reports**, **Subscription**
- Driver pattern for LLM and platform integrations (swap via config/env)
- Async external I/O on **Horizon** jobs (tries + backoff)
- PostgreSQL **JSONB** payloads; OAuth tokens encrypted at rest

## Auth & OAuth workflows

- Filament login / registration / password reset / email verification
- **Google Ads** OAuth with accessible-customer selection
- **LinkedIn** OAuth
- Sandbox account connectors for rapid local/demo publishing tests

## AI engine features

- Generate AI social posts from Filament (**AI Actions**)
- Human-in-the-loop approval before publish
- Smart Recommendations Center with apply/dismiss and structured `action_type`
- Fake AI driver for deterministic CI / Dusk runs

## Filament admin

- Unified dashboard metrics (spend, impressions, ROAS, campaign status)
- Connected Accounts management + re-authorization alerts
- Ad Campaigns, AI Reports, and Recommendations resources

## Quality validation

- Parallel PHPUnit (unit / feature / integration)
- **Laravel Dusk** E2E suite covering auth, navigation, OAuth selection, AI generation, analytics widgets, recommendations, and reauth flows
- **k6** baseline load test (`/ping`, `/admin/login`)
- GitHub Actions CI pipeline with Dusk failure artifacts

## Upgrade / install

See [README.md](../README.md) for Sail setup. Configure provider secrets in `.env` — never commit them.

**Full changelog:** [CHANGELOG.md](../CHANGELOG.md)
