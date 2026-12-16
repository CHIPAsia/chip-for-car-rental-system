# CHIP for Car Rental System

This code adds CHIP payment method option to [Codecanyon - Car Rental System](https://codecanyon.net/item/car-rental-system-native-wordpress-plugin/11758680).

## Installation

This is not a plugin since the [Car Rental System](https://codecanyon.net/item/car-rental-system-native-wordpress-plugin/11758680) did not provide hooks for extending it's functionality with plugin. Hence, the existing plugin needs to be modified as follows:

1. [Download plugin zip file.](https://github.com/CHIPAsia/chip-for-car-rental-system/archive/refs/heads/main.zip)
1. The file must be extracted as per file structure below:

### File Structure

```text

 /wp-content/plugins/FleetManagement/
  |- Libraries/ChipToFleetManagementTranspiler.php
  |- Models/Chip/ChipPaymentsTable.php

```

## Configuration

- Set Payment Method Name, Payment Method Class, Payment Method Description, Brand ID as Public Key, Secret Key as Private Key, Is Online Payment tick, Enabled tick.

## Version

Current version: **1.1.0** — defined as `CHIP_CAR_RENTAL_VERSION` in `Libraries/ChipToFleetManagementTranspiler.php`. See [CHANGELOG.md](CHANGELOG.md) for release history.

<img src="./assets/001-screenshot.png" alt="drawing" width="900"/>

- You will see the payment method list after setting the payment method.

<img src="./assets/002-screenshot.png" alt="drawing" width="900"/>

## Demo

- Customer choose car to rent

<img src="./assets/003-screenshot.png" alt="drawing" width="900"/>

- Customer confirm the car

<img src="./assets/004-screenshot.png" alt="drawing" width="900"/>

- Customer choose payment method

<img src="./assets/005-screenshot.png" alt="drawing" width="900"/>

- Customer make payment

<img src="./assets/006-screenshot.png" alt="drawing" width="900"/>

- Reservation completed

<img src="./assets/007-screenshot.png" alt="drawing" width="900"/>

- Reservation reflected on admin side

<img src="./assets/008-screenshot.png" alt="drawing" width="900"/>

- Reservation completed

<img src="./assets/009-screenshot.png" alt="drawing" width="900"/>

## Callback behaviour

- The gateway webhook sends an `X-Signature` header: RSA PKCS#1 v1.5 SHA-256 over the raw request body. The integration verifies it against the account public key fetched from `GET https://gate.chip-in.asia/api/v1/public_key/` and cached in the site options. On a failed verification the cached key is refreshed once and verification is retried.
- If the public key cannot be fetched, the webhook answers `503` (key unavailable) instead of `403` (bad signature), so gateway delivery logs distinguish an outage from a rejected signature.
- The verified purchase is re-fetched from the gateway and must match the recorded `chip_payments` row (purchase id and reference), the configured brand ID, and an existing order. Paid purchases must also match the stored expected amount and currency before the order is confirmed.
- Browser return requests (`chip_redirect=true`) resolve the latest recorded purchase for the reference and take the same verification path.
- Rejections are logged with a structured reason and answered with a `4xx`/`5xx` status (webhook) or a readable error page (browser redirect). Paid confirmation is serialized with a short per-order advisory lock so a webhook and browser redirect arriving together do not confirm or email twice.

## Other

Facebook: [Merchants & DEV Community](https://www.facebook.com/groups/3210496372558088)
