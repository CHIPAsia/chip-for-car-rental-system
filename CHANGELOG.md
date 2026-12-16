== Changelog ==

## [1.1.0] - 2026-12-16

### Added
- Small standalone signature verification test (`tests/verify-signature-test.php`) covering valid, tampered, malformed, and empty inputs.
- README section documenting callback signature, key caching, binding, and rejection behaviour.

### Changed
- Purchase price and stored expected amount are computed once as an integer and shared, so sent and stored amounts cannot drift.
- Gateway HTTP calls share one helper that enforces TLS verification and checks curl errors and HTTP status; purchase creation now verifies TLS too.
- `payInCurrencyRate` reads `pay_in_currency_rate` instead of `private_key`.

### Fixed
- Webhook answers `503` when the public key is unavailable instead of `403 invalid signature`.
- Public key option no longer autoloads and orphaned cache options are removed after credential rotation.
- Browser redirect path reads the latest `chip_payments` row (`ORDER BY id DESC`) when multiple purchases share a reference.
- Paid confirmation is guarded by a per-order advisory lock and re-reads the order inside it, preventing duplicate invoice blocks/emails when webhook and redirect race.
- Reported payment amount requires an integer (or digit-only string) instead of silent `(int)` truncation; invoice currency uses the gateway-reported currency.
- Purchase creation sanitizes customer email/name and encodes the checkout redirect URL safely.
- Corrected the `processCallback()` docblock and documented the `action` field.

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
