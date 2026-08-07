# Contributing to AdPilot

Thank you for investing time in AdPilot. This guide keeps reviews fast and releases predictable.

## Code of collaboration

- Be respectful and constructive in issues, discussions, and PRs.
- Prefer small, focused pull requests over large mixed changes.
- Match the existing domain-driven layout under `app/Domain/{AI,Ads,Social,Reports,Subscription}`.
- Do not introduce alternate stacks (e.g. MySQL, SPA) unless an issue explicitly requests it.
- Never commit secrets (API keys, OAuth client secrets, production `.env` files).

## Development setup

Follow the [README](README.md) Sail installation steps. Useful defaults:

```bash
composer install
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci && ./vendor/bin/sail npm run build
```

Use `AI_PRIMARY_DRIVER=fake` for local/CI AI flows that must not call live providers.

## Branching

1. Create a branch from `develop` (or `main` if that is the default):
   - `feat/<short-description>`
   - `fix/<short-description>`
   - `docs/<short-description>`
   - `ci/<short-description>`
2. Open a PR into `develop` / `main` using the PR template.

## Conventional Commits

Commit messages must follow [Conventional Commits](https://www.conventionalcommits.org/):

| Prefix | Use for |
| --- | --- |
| `feat:` | New user-facing capability |
| `fix:` | Bug fix |
| `docs:` | Documentation only |
| `test:` | Tests only |
| `ci:` | GitHub Actions / pipeline |
| `refactor:` | Internal change without behavior change |
| `chore:` | Maintenance (deps, ignore files) |
| `perf:` | Performance improvement |

Examples:

```text
feat: add Google Ads customer selection page
fix: prevent expired tokens from syncing campaigns
test: cover Apply Recommendation Dusk flow
ci: upload Dusk screenshots on failure
```

Breaking changes: append `!` after the type (`feat!: ...`) and describe the migration in the PR body.

## Coding standards

- PHP: Laravel conventions + Pint (`./vendor/bin/sail pint --dirty`).
- Prefer enums, DTOs, and interface + driver bindings over hardcoded vendors.
- External network I/O (LLM, social/ad APIs) belongs in Horizon jobs — not controllers.
- Encrypt OAuth tokens / API keys at rest; never log raw secrets.
- Migrations must be PostgreSQL-aware (`jsonb`, proper indexes).

## Tests required before review

```bash
./vendor/bin/sail artisan test --parallel
./vendor/bin/sail dusk   # for Filament / browser-facing changes
```

Update or add tests with the change. UI workflows should include Dusk coverage when practical.

## Pull request process

1. Fill out `.github/PULL_REQUEST_TEMPLATE.md`.
2. Ensure CI is green (PHPUnit, Dusk, k6 where applicable).
3. Link related issues (`Closes #123`).
4. Request review once the checklist is complete.
5. Squash-merge is preferred unless maintainers ask otherwise.

## Reporting bugs & proposing features

- Bugs → [Bug report](.github/ISSUE_TEMPLATE/bug_report.md)
- Features → [Feature request](.github/ISSUE_TEMPLATE/feature_request.md)
- Security → [SECURITY.md](SECURITY.md) (do **not** open a public issue for vulnerabilities)

## License

By contributing, you agree that your contributions will be licensed under the MIT License.
