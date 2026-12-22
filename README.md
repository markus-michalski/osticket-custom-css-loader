# Custom CSS Loader Plugin for osTicket

Loads your own CSS files into osTicket's Staff Panel and Client Portal, without any configuration.
Files with `staff` in the name load in the Staff Panel, files with `client` in the Client Portal.

**Documentation:** [Plugin Wiki](https://faq.markus-michalski.net/en/osticket/custom-css-loader)

## Requirements

- osTicket 1.17 or higher
- PHP 8.1 or higher

## Installation

1. Download the latest release ZIP from the [releases page](https://github.com/markus-michalski/osticket-custom-css-loader/releases)
2. Extract it into `include/plugins/` (this creates the folder `custom-css-loader/`)
3. In osTicket, go to **Admin Panel > Manage > Plugins** and click **Add New Plugin**
4. Select **Custom CSS Loader**, click **Install** and enable the plugin
5. Put your CSS files into `<osTicket root>/assets/custom/css/`

Usage, demo files, settings and troubleshooting are described in the [wiki](https://faq.markus-michalski.net/en/osticket/custom-css-loader).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE) for the full text.

## Support Development

This plugin is free and open source. If it saves you time, I'd appreciate a small donation to keep me caffeinated while maintaining it!

[![Donate](https://img.shields.io/badge/Donate-PayPal-blue.svg)](https://paypal.me/tondiar)
