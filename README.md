# Theme Updater for Eclipse X

One-click theme updater for the Eclipse X Contao theme by Premium Contao Themes.

## Requirements

- Contao 5.3 or later (LTS), PHP 8.1 or later
- An Eclipse X licence (order number in the system settings) with a valid care package

## Installation

- Manual: copy `system/modules/pct_theme_updater` into your Contao installation and purge the internal cache.
- Contao Manager: install the package `premium-contao-themes/theme_updater`.

The updater appears in the back end under System, and its data cleanup jobs under System maintenance.

## Configuration

Defaults can be overridden in `system/config/localconfig.php` through `$GLOBALS['PCT_THEME_UPDATER']`, for example `subdomain_is_registration_domain`, `min_memory_limit`, `tmpFolder` or `logFile`.

## Licence

Proprietary. Copyright Seamedia GmbH. All rights reserved. Use only as part of a licensed Eclipse X installation.
