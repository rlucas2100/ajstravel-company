# AJ’s Travel & Developmental Services

A responsive website for Antony Buckley’s accessible travel and developmental services. It includes his Inclu Academy qualifications and a travel journal that authorised editors can maintain in the browser.

## Run locally

Install Node.js 22.13 or newer, then run:

```sh
npm ci
npm run build
npm start
```

Visit `http://127.0.0.1:3000`. Use `npm run dev` to rebuild styles initially and restart the server when watched JavaScript files change. After editing styles or adding Tailwind classes, rerun `npm run build`.

## Set up local journal editors

Create an account for each editor from the terminal on the same host and with the same `DATA_DIR` as the site. The script prompts for a password privately. Running it again for an existing email resets that editor’s password and signs them out of existing sessions.

```sh
npm run admin -- antony@example.com "Antony Buckley"
npm run admin -- ryan@example.com "Ryan Lucas"
```

Replace the example addresses with the accounts you want to use. From the journal or site footer, choose **Editor sign in**. In the dashboard or journal, choose **Upload or write a post**. Add a title and text, up to six media files, or both. Every image needs an image description. Media titles and captions are optional and appear under each file.

- Photos support JPEG, PNG and WebP, up to 12 MB per file.
- Videos support MP4 and WebM, up to 75 MB per file. For broad compatibility use MP4 with H.264 video and AAC audio. For videos with speech, a transcript can go in the post text.
- **Save draft** keeps the post and uploads private. **Publish post** puts them in the journal. Open any post in the dashboard to edit it, remove attachments or move it back to drafts.

## Hosting

Deploy to a host that can run an Express process and mount a persistent writable volume. Run `npm ci` and `npm run build` during the build. Run `npm start` to start the server.

| Environment variable | Purpose |
| --- | --- |
| `NODE_ENV=production` | Enables secure production cookies and HTTPS headers. |
| `SITE_ORIGIN` | Public HTTPS origin, required in production, e.g. `https://www.example.org`. |
| `HOST` | Defaults to `127.0.0.1`. Use `0.0.0.0` when required by the hosting platform. |
| `PORT` | Defaults to `3000`. |
| `DATA_DIR` | Directory for the SQLite database and uploaded media. Defaults to `data/` relative to the working directory. |
| `TRUST_PROXY=1` | Enable only when exactly one trusted reverse proxy sits directly in front of the app and sets the client IP. |

Use one running instance connected to the persistent volume. Allow sufficient multipart request size and timeout at the proxy for the uploads you plan to support. Back up the database and media directory together. For a filesystem backup, stop the app first and copy the full data directory.

## Portfolio preview

Run `npm run export:preview` to build a standalone read-only snapshot in `dist/portfolio/`. For the live IONOS site with an editor, use the IONOS export.

## Live journal on IONOS

Run `npm run export:ionos` and upload the contents of `dist/ionos/` to `/mysite/antony/` with FileZilla, including `.htaccess`. The hosted journal uses PHP and SQLite, with shared Tailwind styles and layouts from the local Express app.

IONOS stores the journal database in `/antony-journal-data/journal.sqlite` and uploaded files in `/antony-journal-data/media/`. This directory sits next to `/mysite` outside the public web root. Take filesystem backups during an editing pause and include the database, any SQLite WAL file present, and the media together. The editor accepts up to six attachments per post and up to 60 MB of new uploads per save on the current hosting plan.

Use [Editor sign in](https://www.ryanlucas.co.uk/antony/admin/login/) for the hosted journal. Its accounts are created using a one-time setup code. To generate a new set of codes for a fresh installation:

```sh
npm run invite:ionos -- "Ryan Lucas" "Antony Buckley"
```

Upload the generated `invites.json` to `/antony-journal-data/` alongside the database. Keep `setup-codes.txt` on your own computer and give each editor their own code. At [Activate editor account](https://www.ryanlucas.co.uk/antony/admin/setup/), each editor uses their code once to choose an email address and password. Subsequent sign-ins use that email and password.

## Tour booking calendar

Sign in with an existing editor account and choose **Tour bookings** from the dashboard. Both authorised editors can manage the same calendar. Select a day to view its agenda, then add a booking for 1–6 guests, mark time as available, or block time as unavailable. Use **Edit** to change an entry or turn an available slot into a booking. The calendar uses UK local times and checks for overlaps across all cities.

Client names are visible to authorised editors. The calendar shares the site's private SQLite database and is included in its existing database backups. On IONOS the booking table is created the first time an editor opens the calendar or a customer views availability.

## Customer accounts and booking requests on IONOS

Customers sign in with an email link that works once and expires after 30 minutes. They see future slots marked **Available** and their own request history. Antony and Ryan can review requests under **Booking requests** in the editor dashboard. Approving a current request books the exact slot. Declining leaves the calendar unchanged. Customers receive an email with the decision. An approval remains recorded if the mail transport rejects the email, and the editor sees a delivery warning.

For a local preview, use PHP with PDO SQLite and mbstring. Run these PowerShell commands from the repository root.

```powershell
npm run build
node scripts/export-preview.mjs --ionos antony-verify-7d43a21c
$env:AJ_CUSTOMER_PREVIEW_ORIGIN = 'http://127.0.0.1:3001'
php -S 127.0.0.1:3001 -t dist scripts/preview-ionos.php
```

Open `http://127.0.0.1:3001/antony-verify-7d43a21c/` and choose **Customer account** in the footer. Use a test address and open the captured confirmation link from `antony-verify-7d43a21c-journal-data/customer-mail-preview/`. The preview uses a separate database and captures the confirmation and decision emails locally.

Production customer accounts stay disabled until a private `customer-accounts.json` file is present in the site's journal data directory. Use `origin` for the permanent HTTPS origin without a path, `from` for a sender address accepted by the IONOS contract, and `privacy_url` for the published privacy notice. The site adds the deployment path to the configured origin when generating email links. Verify mailbox delivery with the final sender and domain before opening signup to the public.

## Services and basket demo

The service packages use hypothetical costs and a 25% markup. The US trip examples include a shared support allowance. Each demo option has a fixed total in GBP, including a group total for each trip.

Each package can be added to the basket. The basket stores package IDs and quantities in the current browser, and totals use the shared package catalogue. Checkout leads to a simulated payment step that clears the basket after confirmation. Group-trip quantities refer to whole groups, with the price of each group shown at checkout.

The basket flow is ready for a future Stripe integration. When building that integration, calculate payment totals on the server from package IDs and quantities. The standalone package review pages still support the optional Stripe test Payment Links generated by `scripts/configure-stripe-demo.ps1`.

Classic, Signature and Bespoke private tours are available as example packages for one or two guests in London, Manchester, Glasgow and Liverpool. These tour examples use the demo basket. Each tour's enquiry link sends the selected city, tier and group size to Antony for a quote.

## Author

Made by Ryan Lucas ([rlucas2100](https://github.com/rlucas2100)).
