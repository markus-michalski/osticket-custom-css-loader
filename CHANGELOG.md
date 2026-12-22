# Changelog - custom-css-loader

All notable changes to this plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Nothing yet

### Changed
- Nothing yet

### Deprecated
- Nothing yet

### Removed
- Nothing yet

### Fixed
- Nothing yet

### Security
- Nothing yet

## [2.1.0] - 2026-12-22

### Added
- Release ZIPs are checked automatically: production autoloader included, no tests or development files
- CI measures test coverage (PHP 8.3 run, PCOV) and shows it in the job summary

### Changed
- The plugin settings no longer show an "Installed Version" field; osTicket keeps the plugin version itself
- Page requests no longer write settings or create directories; the CSS folder is created when the plugin is installed. If you delete it, create it again by hand
- Only one plugin instance can be added (osTicket's single-instance setting instead of a custom flag)
- Removed unused internal code from the plugin class (old injection path, `injectCssFiles()`, deprecated test hooks); the filename rules and defaults now live in one place each. Pages look the same as before
- The test helper `TestContextDetector` is no longer part of the plugin's `src/` folder and release ZIP. Unpacking a new version over the old folder leaves the unused file `src/Context/TestContextDetector.php`; you can delete it
- CI runs with a read-only token and actions pinned to commit SHAs; Dependabot keeps actions and development dependencies current. `composer.lock` is now committed (resolved for PHP 8.1), so every CI run installs the same development tools. The lock file does not change the release ZIP
- The README is short now (requirements, installation, license); usage, settings and troubleshooting are in the [wiki](https://faq.markus-michalski.net/en/osticket/custom-css-loader)
- `LICENSE` holds the full GPL v2 text; the license is GPL-2.0-or-later everywhere
- The demo file `wide-layout-staff.css` no longer names a customer design; its color variables are called `--wide-layout-*`. Copies you made earlier keep working unchanged
- The demo file `wide-layout-staff.css` no longer paints header links and the header info text in the header's background color, which made them invisible. Copies you made earlier still do: set their `color` to your light color there
- Static analysis uses PHPStan 2 with one configuration (`phpstan.neon`, level max, including the tests) for `composer analyse` and CI

### Fixed
- Stylesheets are only added to HTML pages. Downloads, attachments, exports, images and ajax responses are passed through unchanged. No output buffer is started when there is nothing to add, or for scripts that never show a page (ajax, images, command line). Output written in pieces, such as CSV exports, passes through without being collected in memory; a file that PHP sends in one go still needs memory for its full size
- An installation folder whose path contains `/api/` or `/scp/` no longer decides which stylesheets a page gets
- Log entries about rejected CSS files stay on one line
- A missing or broken `vendor/` directory (for example after `git clone` without `composer install`), or running on PHP 8.0, no longer ends every osTicket page in a fatal error; the plugin stays inactive and writes one log message per request
- With the `include/` directory moved outside the web root, the CSS directory is now created at `<osTicket root>/assets/custom/css`, where the generated links point, instead of next to `include/` (which returned 404). **Updating such an installation:** move your files from `assets/custom/css` next to `include/` to `<osTicket root>/assets/custom/css`; they are not moved automatically
- Saving the plugin settings no longer resets the stored version and repeats the update steps on the next request
- A missing settings object no longer causes an error on page requests; the plugin then uses its defaults
- A failure to create the plugin instance on install is now written to the PHP error log

## [2.0.1] - 2025-12-16

### Fixed
- include vendor/autoload.php in release for PSR-4 autoloading

## [2.0.0] - 2025-12-16

### Changed
- **New architecture:** services for context detection, file discovery, link rendering and injection moved into `src/` and are loaded through the Composer autoloader. The 2.0.0 release ZIP lacks `vendor/autoload.php` and does not work; use 2.0.1 or newer
- **Requires PHP 8.1 or newer** (1.0.0 ran on PHP 7.4) and declares osTicket 1.17 or newer in `plugin.php`
- Only CSS files with a plain name are loaded: letters, digits, hyphens and underscores, starting with a letter or digit, ending in `.css`. Other files (for example with spaces or several dots) are skipped and logged

### Security
- CSS files that are symlinks to a place outside `assets/custom/css/` are no longer loaded
- File names are checked again before the link tag is written; all URLs are escaped
- The CSS links are inserted only once, before the first `</head>` of the page, instead of before every `</head>` in it
- An error while inserting the links leaves the page unchanged instead of breaking it

## [1.0.0] - 2025-12-13

### Added
- wide-layout demo with an example color scheme; navigation overflow fixed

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

[Unreleased]: https://github.com/markus-michalski/osticket-custom-css-loader/compare/v2.1.0...HEAD
[2.1.0]: https://github.com/markus-michalski/osticket-custom-css-loader/releases/tag/v2.1.0
