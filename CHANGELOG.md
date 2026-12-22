# Changelog - custom-css-loader

All notable changes to this plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Release ZIPs are checked automatically: production autoloader included, no tests or development files

### Changed
- The plugin settings no longer show an "Installed Version" field; osTicket keeps the plugin version itself
- Page requests only read the settings: creating a missing CSS directory after an update happens in osTicket's upgrade step, not during page rendering
- Only one plugin instance can be added (osTicket's single-instance setting instead of a custom flag)

### Fixed
- A missing or broken `vendor/` directory (for example after `git clone` without `composer install`), or running on PHP 8.0, no longer ends every osTicket page in a fatal error; the plugin stays inactive and writes one log message per request
- With the `include/` directory moved outside the web root, the CSS directory is now created at `<osTicket root>/assets/custom/css`, where the generated links point, instead of next to `include/` (which returned 404)
- Saving the plugin settings no longer resets the stored version and repeats the update steps on the next request
- A missing settings object no longer causes an error on page requests; the plugin then uses its defaults
- A failure to create the plugin instance on install is now written to the PHP error log

## [2.0.1] - 2025-12-16

### Fixed
- include vendor/autoload.php in release for PSR-4 autoloading

## [2.0.0] - 2025-12-16

### Changed
- fixed version in plugin.php
- update PHP matrix to 8.1+ and add PHPStan job
- Add src/ and composer.json to release include
- Major architecture overhaul with security hardening
- Add support development section to README

### Fixed
- use readonly properties instead of readonly class for PHP 8.1

## [1.0.0] - 2025-12-13

### Added
- add MLM Gallery branding and fix nav overflow

### Changed
- changed color in wide-layout-staff.css
- debug: add extensive logging to trace execution flow

### Fixed
- align header, nav, subnav and content to same width
- detect context via request path instead of constants
- use output buffer callback for reliable CSS injection

## [0.1.1] - 2025-12-13

### Added
- Add wide-layout demo CSS files

### Fixed
- Use output buffering for CSS injection
- Add debug logging and fix null default value handling

## [0.1.0] - 2025-12-13

### Added
- Initial implementation of Custom CSS Loader plugin

### Changed
- Add CHANGELOG.md with Unreleased section

