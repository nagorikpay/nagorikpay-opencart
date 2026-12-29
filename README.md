<p align="center"><img src="https://raw.githubusercontent.com/nagorikpay/nagorikpay/main/assets/logo.png" alt="NagorikPay" width="340" /></p>

# NagorikPay OpenCart Module

Accept payments in your OpenCart store through [NagorikPay](https://nagorikpay.com) — bKash, Nagad, Rocket, Upay and bank.

## Requirements

- OpenCart 3.x (the extension layout also follows the OpenCart 4 payment extension structure)
- A NagorikPay merchant account and brand API key

## Installation

**Option A — Extension Installer**

1. Zip the contents of this repository so the archive contains the `upload/` folder at its root.
2. In OpenCart Admin, go to **Extensions > Installer** and upload the zip.
3. Go to **Extensions > Extensions**, filter by **Payments**, and install **NagorikPay**.

**Option B — Manual upload**

1. Upload the contents of the `upload/` folder to your OpenCart root, keeping the folder structure.
2. In OpenCart Admin, go to **Extensions > Extensions**, filter by **Payments**, and install **NagorikPay**.

## Configuration

Open **Extensions > Extensions > Payments > NagorikPay > Edit** and set:

| Field | Description |
| --- | --- |
| API Key | Your NagorikPay brand API key |
| Webhook Secret | Webhook signing secret from NagorikPay (leave empty to sign with the API key) |
| Currency Rate to BDT | Conversion rate used when the order currency is not BDT (e.g. `110` for USD) |
| Completed Order Status | Order status applied after a verified payment |
| Geo Zone | Restrict the payment method to a geo zone, or All Zones |
| Status | Enable/disable the payment method |
| Sort Order | Position in the checkout payment method list |

## How it works

- The customer selects NagorikPay at checkout and is redirected to the NagorikPay payment page to pay with bKash, Nagad, Rocket, Upay or bank.
- NagorikPay sends a signed webhook to `index.php?route=extension/payment/nagorikpay/callback`.
- The module verifies the webhook HMAC signature, verifies the transaction server-to-server with NagorikPay, and checks that the order reference and paid BDT amount match before marking the order paid. Already-paid orders are never processed twice.

## Support

- Website: https://nagorikpay.com
- Email: support@nagorikpay.com
- Developer docs: https://nagorikpay.com/developers
