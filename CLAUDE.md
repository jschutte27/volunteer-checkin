# volunteer-checkin

A web app to replace the legacy Love INC Volunteer Check-In desktop app (VB.NET + SQL Server).

**Start of a session:** read [docs/HANDOFF.md](docs/HANDOFF.md). It covers the analysis of the legacy app, the recommended stack, open questions and the next step.

- Legacy source: now only a zip, `/mnt/c/Users/jschutte/repos/LoveINC_CheckIn_V_5_0_2_02a.zip` (`unzip` isn't installed; use Python's `zipfile`).
- Never commit secrets. Keep credentials in `.env` and make sure `.env` is listed in `.gitignore`.

## Working in this repo

- PHP and Composer aren't installed in WSL. Run everything in Docker: `docker compose exec app php artisan …`, `docker compose exec app composer …`.
- Tests: `docker compose exec app php artisan test` (in-memory SQLite). Don't add `env_file` to `compose.yaml`: it would point the tests at MariaDB.
- Stack: Laravel 13, Filament 5 (`Filament\Schemas\Schema`, `Filament\Actions\*`), Livewire 4 (`layouts::` view namespace). Models use the `#[Fillable]` attribute.
