# Cripay for FluxCP

Crypto payment gateway for FluxCP. Accept USDT, USDC and Bitcoin payments for Ragnarok Online servers (rAthena) running the FluxCP control panel. This is a FluxCP addon that sells donation credits packages paid in crypto: the player picks a package, pays in crypto on Cripay's checkout, and the donation credits are added to the account once, after the payment is confirmed by Cripay's signed webhook. A repeated webhook never adds them twice. Payments go straight to the server owner's own wallet.

- Product page: https://cripay.app/for/fluxcp
- Setup guide: https://docs.cripay.app/docs/plugins/fluxcp
- Download: https://cripay.app/downloads/cripay-fluxcp.zip

## Install

1. Copy `addons/cripay/` into the `addons/` folder of your FluxCP install.
2. Create a test API key and a webhook in the Cripay console, then follow the setup guide to paste them into the module settings.
3. Test a purchase in test mode with the checkout's simulator, then switch to your live key and payout wallet.

All servers using Cripay pay a 0.5% fee per confirmed payment, with no monthly fee.

## License

MIT. See [LICENSE](LICENSE).

Cripay is not affiliated with, endorsed by or sponsored by FluxCP, rAthena, Gravity or Ragnarok Online. FluxCP is named here only as the software this module is compatible with.
