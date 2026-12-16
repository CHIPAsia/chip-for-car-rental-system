== Changelog ==

## [1.0.0] - 2026-12-16

### Added
- First versioned release of the Car Rental System (FleetManagement) integration.
- Version constant `CHIP_CAR_RENTAL_VERSION` in `Libraries/ChipToFleetManagementTranspiler.php`.
- Purchase creation now sends `creator_agent` (`CarRentalSystem: v1.0.0`) so gateway purchase records carry the integration name and version.

### Security
- Verify the `X-Signature` header of webhook callbacks against the account public key, retrying once with a freshly fetched key.
- Bind each callback to the recorded `chip_payments` row (purchase id and reference), the configured brand id, and an existing order.
- Store the expected purchase amount and currency and require the gateway-reported amount/currency to match before confirming an order.
- Report `authorized` and transaction fields only for paid purchases.
- Enforce TLS certificate verification on callback API requests.

### Fixed
- Fall back to the store currency (then `MYR`) when the payment method's currency field is empty.
- Check the purchase insert and the amount-column migration so a failed write is logged instead of silently leaving an unconfirmable purchase.
