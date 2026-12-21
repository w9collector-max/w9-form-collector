# License and source notices

W9Collector’s original customer plugin code and accompanying original documentation are free software under the GNU General Public License, version 2 or (at your option) any later version (SPDX identifier GPL-2.0-or-later). You may redistribute and modify them under that license. The software comes without warranty, including implied warranties of merchantability or fitness for a particular purpose. See [the full GPL version 2 text](LICENSE.txt).

The hosted licensing service, accounts, credentials and private server implementation are separate from this distribution. A subscription controls access to paid service features. It does not limit rights granted under the GPL to the distributed plugin.

## Included form materials

The IRS is the source of the underlying forms. Its materials and any third-party rights remain separate from the grant above. This project is independent of the IRS.

| Bundled file | Revision | IRS source |
| --- | --- | --- |
| templates/fw9.pdf | March 2024 | [W-9](https://www.irs.gov/pub/irs-pdf/fw9.pdf) |
| templates/fw8ben.pdf | October 2021 | [W-8BEN](https://www.irs.gov/pub/irs-pdf/fw8ben.pdf) |
| templates/fw8bene.pdf | October 2021 | [W-8BEN-E](https://www.irs.gov/pub/irs-pdf/fw8bene.pdf) |

The corresponding .base and .json resources support local PDF rendering. IRS links may change revisions. Review form mappings and the template checks in includes/class-w9fc-w8-pdf.php before replacing any resource.
