# Changelog

## 1.1.0

### Added

- Checkout enforcement on the pay-for-order page. A Buyer with a matching active entry can no longer pay a pending or failed order.
- An opt-in retention period for Blocked attempts in Settings.
- Activation, deactivation and uninstall support for multisite networks.

### Changed

- Address matching folds case for non-ASCII letters, and the state is optional. Stored address entries are rewritten on update so they keep matching.
- The plugin header declares WooCommerce 10.8 as the minimum version.
- The Customer profile shows the Blacklist row in its own form table.
- The Users column and the Buyer lookup no longer scan whole tables, and the Blocked attempts list and CSV queries are bounded. A new `created_at` index on Blocked attempts is added on update.
- Data removal on uninstall runs from `uninstall.php`.
- The documentation states that checkout enforcement fails open when a check errors, and which express payment buttons and email aliases fall outside the Enforcement boundary.

### Fixed

- The CSV export escapes cells that a spreadsheet would read as formulas.
- CSV import: a validation token can no longer be reused, duplicate counts are correct, and the default file name is right.
- Saving an entry without changes no longer fails, and a new entry is saved in one step.
- The personal-data eraser reports entries it could not erase as retained.
- The Settings message preview falls back to the default message.
- The Users-list dialogs handle races, double clicks and bad data.
- Enrollment rejects unknown sources and missing Customers with a clear error.
- The admin app keeps the dialog reason, pagination and fresh data after changes.
- Concurrent requests no longer run the table setup twice.

## 1.0.0

First release.

### Added

- Checkout enforcement for the classic checkout and the Checkout Block. An active entry that matches the Buyer's email, Customer ID, billing address or shipping address refuses the order before payment.
- A Buyer Blacklist page under WooCommerce with three tabs:
  - **Manage entries**: add email and address entries, search and filter the list, and open an entry to edit its reason, activate or deactivate it, and see its Audit history, Blocked attempts and current Buyer.
  - **Import and export**: validate and import entries from a CSV file, download an example CSV, review recent imports, and export all entries.
  - **Settings**: the message a blocked Buyer sees, operator permissions, and whether to delete all data on uninstall.
- Enrollment from existing WooCommerce data: the Users screen (column, dialogs and bulk action) and the Orders list and order screen.
- Operator access for users who can manage WooCommerce, which an Administrator can turn off.
- An identity dossier download for an entry, and Administrator-only deletion of entries.
- Support for the WordPress personal-data export and erase tools.
- Translatable PHP and JavaScript strings under the `wp-buyer-blacklist` text domain.

### Requirements

- WordPress 6.9 or later
- WooCommerce 10.8 or later with High-Performance Order Storage
- PHP 8.3 or later
