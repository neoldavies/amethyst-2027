# Amethyst Nails & Beauty — 2027

Static HTML, CSS and JavaScript website for Amethyst Nails & Beauty in Gainsborough.

## Included

- Main site with the cheque-shaped gift voucher design in purple on light card
- Recruitment and treatment-room hire pages
- Amethyst Glow game, reached via the footer gem
- Local photographs, icons and styles

Open `index.html` through any static web server. No framework, dependencies or build step are required. For GitHub Pages, use the `main` branch and the repository root.

Booking is by phone: 01427 617211. Payments are cash or bank transfer.

Confirm prices, opening hours and approved photography before public launch. The gallery includes reference photography retained from the source design.

## Gift voucher system (needs PHP 8.x, so Krystal, not GitHub Pages)

- Public request builder: `#vouchers` in `index.html`, `vouchers.js`, `vouchers.css`, posting to `api/request-voucher.php`.
- Voucher artwork (public preview and staff PNG): `voucher-card.js`.
- Staff portal: `staff/vouchers.html` and `staff/api.php`.
- Settings: `config.php` (`SALON_EMAIL`, `PAYPAL_ME_USER`, `STAFF_NAMES`). Add Roz's PayPal.Me name when ready.
- Records are saved outside `public_html`, in `amethyst-data/vouchers.json`, created automatically.

Set up on Krystal:

1. cPanel, Directory Privacy: password-protect the whole `staff` folder.
2. Create `vouchers@amethystnails.co.uk` and forward it to Roz, Lindsay and Sorcha.
3. Once the DNS has moved to Krystal, check SPF and DKIM for the domain so the emails are not marked as spam.
4. Keep the terms in `index.html`, `config.php` (`TERMS_FULL`) and `voucher-card.js` (`TERMS_SHORT`) in step.
