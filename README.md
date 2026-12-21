# GeoHitch Sleep Soundscape Mixer (v6 Final)

Zero-footprint Web Audio API sleep soundscape mixer with custom multi-sound layering,
hover/tap medical study popups, offline WAV export with embedded RIFF metadata,
and hardened PHP/MySQL session & mix telemetry.

## Setup
1. Import `site/schema.sql` (and `site/schema_upgrade_v6.sql` if upgrading from v5) into MySQL/MariaDB.
2. Copy `site/config.example.php` to `site/config.php` and fill in your DB credentials & 64-char `APP_SECRET_KEY`.
3. Upload the contents of `site/` (excluding `*.sql` and `config.example.php`) to your public web root.
