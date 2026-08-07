# AdPilot

**AI-driven multi-platform campaign & ad management SaaS** — unify analytics, generate creatives with AI, apply smart recommendations, and connect Google Ads / social accounts from a Filament admin.

[![CI Pipeline](https://img.shields.io/github/actions/workflow/status/yousefbzaqout/ad-pilot/ci.yml?branch=main&label=CI)](https://github.com/yousefbzaqout/ad-pilot/actions/workflows/ci.yml)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4+-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![Filament](https://img.shields.io/badge/Filament-v3-FDAE4B)](https://filamentphp.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Coverage](https://img.shields.io/badge/coverage-tracked-informational)](https://github.com/your-org/ad-pilot/actions)

---

## Overview

AdPilot is an enterprise-oriented **AI content, analytics, and workflow automation platform** for paid social and search. Teams connect ad accounts, generate and approve AI-assisted posts/campaigns, monitor performance in a unified dashboard, and act on structured optimization recommendations — with human-in-the-loop controls for anything that publishes or spends budget.

Built with **Laravel**, **Filament PHP**, **PostgreSQL**, **Redis/Horizon**, and a driver-based AI/platform abstraction (OpenRouter / Anthropic, Google Ads, and sandbox social connectors).

---

## Key Features

- **Unified analytics dashboard** — spend, impressions, ROAS, and campaign health across connected platforms
- **AI campaign / post generation** — prompt-driven creatives via Horizon jobs with quota-aware plans
- **Smart recommendations** — structured apply/dismiss flows (`PAUSE_CAMPAIGN`, `ADJUST_BUDGET`, creative-only)
- **OAuth & sandbox account linking** — Google Ads customer selection, LinkedIn OAuth, sandbox connectors for X/YouTube/TikTok/Snapchat
- **Human-in-the-loop AI actions** — draft → approval → queued execution state machine
- **Filament admin panel** — Connected Accounts, Ad Campaigns, AI Actions, AI Reports, Recommendations
- **Production QA** — PHPUnit (parallel), Laravel Dusk E2E, k6 load tests, GitHub Actions CI

---

## Tech Stack

| Layer | Technology |
| --- | --- |
| Application | Laravel 13.x, PHP 8.4+ (lockfile; `composer.json` allows ^8.3) |
| Admin UI | Filament v3, Livewire, Blade, Tailwind CSS |
| Data | PostgreSQL 18 (Sail) / 16 (CI), JSONB payloads |
| Async | Redis, Laravel Horizon |
| AI | Driver pattern — OpenRouter, Anthropic, Fake (tests) |
| Ads / Social | Google Ads API, Socialite OAuth, sandbox drivers |
| Quality | PHPUnit + ParaTest, Laravel Dusk, k6 |
| DevOps | Docker / Laravel Sail, GitHub Actions |

---

## Getting Started

### Prerequisites

- Docker & Docker Compose
- Git
- (Optional) local PHP 8.4+ and Composer for installing dependencies before Sail boots

### Installation

```bash
git clone https://github.com/yousefbzaqout/ad-pilot.git
cd ad-pilot

# Install PHP dependencies (needed for the Sail binary)
composer install

cp .env.example .env

# Start Sail services (app, PostgreSQL, Redis, Horizon, worker)
./vendor/bin/sail up -d

./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed

./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
```

Open the Filament panel at [http://localhost:8081/admin](http://localhost:8081/admin) (or the `APP_URL` / `APP_PORT` from your `.env`).

Configure OAuth and AI providers in `.env` (`GOOGLE_*`, `LINKEDIN_*`, `OPENROUTER_API_KEY`, `AI_PRIMARY_DRIVER`). Never commit real secrets.

For isolated browser tests, copy `.env.testing` or use `.env.dusk.local` (gitignored) with `AI_PRIMARY_DRIVER=fake` and `DB_DATABASE=adpilot_testing`.

---

## Testing & Quality Assurance

```bash
# Unit / Feature / Integration (PHPUnit + ParaTest)
./vendor/bin/sail artisan test --parallel

# End-to-end browser suite (Laravel Dusk)
./vendor/bin/sail dusk

# Load / performance (requires a running app — adjust BASE_URL)
k6 run -e BASE_URL=http://127.0.0.1:8081 load_test.js
```

CI runs the same stages on every push/PR to `main`, `master`, or `develop` via [`.github/workflows/ci.yml`](.github/workflows/ci.yml). On Dusk failure, screenshots and console logs are uploaded as artifacts.

Code style: Laravel Pint (`./vendor/bin/sail pint`).

---

## Project Structure (domain-driven)

```text
app/Domain/
  AI/          # LLM contracts, drivers, jobs, action workflow
  Ads/         # Campaigns, metrics, recommendations, ad drivers
  Social/      # Connected accounts, OAuth, platform drivers
  Reports/     # Analytics aggregation & AI reports
  Subscription/# Plan tiers & quotas
```

See [`.cursorrules`](.cursorrules) for architecture rules (driver pattern, Horizon-only external I/O, encrypted tokens).

---

## Contributing

We welcome contributions! Please read [CONTRIBUTING.md](CONTRIBUTING.md) for Conventional Commits, PR checklist, and local workflow expectations. Security issues: see [SECURITY.md](SECURITY.md).

---

## License & Credits

Licensed under the [MIT License](LICENSE).

Maintained by the AdPilot contributors. Built on [Laravel](https://laravel.com), [Filament](https://filamentphp.com), and the broader open-source ecosystem.
