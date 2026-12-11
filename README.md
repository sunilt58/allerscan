# AllerScan — Your everyday allergen companion

A shopper-facing website and installable web app for checking the allergens recorded for packaged products in Japan. Built with Laravel 13, Blade, Livewire 4, plain CSS/JavaScript, and MySQL. No Vue or React is required.

## Open on this Mac

1. Start Herd and the MySQL service in DBngin.
2. Visit **https://allerscan.test**. Browsing does not require an account.
3. In **Settings → My allergens**, choose the allergens to highlight.
4. Explore **Discover**, or open **Scan** and enter `DEMO001` (a local sample record).
5. Open a product to see its recorded allergens and source, listen in Japanese or English, or save it.

The local `.env` uses a dedicated MySQL user with access only to `allerscan` and is ignored by Git. Historical POS tables remain unused; checkout and customer-display routes have been retired.

## Features

- Public catalog search by Japanese/English name or exact barcode, with category filters.
- Camera barcode scanning via the bundled ZXing library, loaded only when requested. Manual and keyboard-style USB barcode entry also work.
- Product detail pages with recorded allergen identities, source, date, and a SAMPLE label on sample records.
- Personal allergen selections, highlighted matches, and a saved list of up to 50 products.
- Optional shopper accounts that keep allergens and saved products on every device, with self-service account deletion. Browsing and scanning never need an account.
- Japan's 8 mandatory and 20 recommended labeling items (特定原材料等), plus pistachio, as the allergen list.
- Japanese (default) and English interface, switched from the header or **Settings → Language** and remembered in a `locale` cookie. Interface text lives in `lang/ja.json` (English source strings are the keys); product and allergen names use their `_ja`/`_en` columns.
- Japanese/English speech with selectable device voices, preview, and stop controls.
- Forest, Ocean, and Midnight themes, high contrast, larger text, keyboard access, and mobile navigation.
- Installable web app manifest, home-screen icons, and an offline reconnect page. Product/allergen responses are not cached by the service worker.
- AI lookup for unregistered barcodes, with a label photo for the allergens (see **AI lookup for unregistered barcodes**).
- A suggestion page where signed-in shoppers propose a missing product or allergen. It is switched off for now (`SUGGESTIONS_ENABLED=false`).
- A separate team area (`/admin`) with its own layout: catalog create/edit/archive/restore, a review list for AI-registered products, and a review list for shopper suggestions when they are switched on.

Without an account, allergen selections and saved product IDs live in this browser's local storage and are never sent to the database. With an account they are stored on the server (`allergen_user` and `product_user`) and mirrored into the browser: right after signing in, the browser's lists are merged into the account; after that the account is the source of truth, and signing out clears them from the browser. Theme, text size, and voices always stay in the browser.

Allergen selections can reveal health information. Registration asks for explicit consent, and the Privacy & terms page describes what is stored. Email sending is not configured yet, so there is no email verification or password reset.

## Smartphone installation

This is a PWA, not an App Store/Google Play native app. On a reachable HTTPS deployment, use the browser's Install option; on iPhone/iPad use Safari → Share → Add to Home Screen. Settings includes an Install button when the browser offers installation.

`allerscan.test` is this Mac's local Herd address. A phone needs a reachable HTTPS deployment or appropriately configured local access before it can use or install the app. Native app packaging is not included; see **Public deployment** for hosting. Product lookups require an internet/server connection; offline navigation displays a reconnect page rather than old allergen records.

## Catalog management

Team accounts land in the team area (`/admin/products`) after signing in; from the shopper site, use **Manage catalog** in the footer. Locally the first team account is:

- Email: `admin@allerscan.test`
- Password: the `ADMIN_PASSWORD` value in your local `.env` (see `.env.example`)

The seeder creates this account only if absent; changing `ADMIN_PASSWORD` later does not reset it. To give a teammate catalog access, have them create an account on the site, then run:

```sh
php artisan allerscan:team teammate@example.com          # grant
php artisan allerscan:team teammate@example.com --remove # revoke
```

## Suggestions

The suggestion box is switched off for now: its pages, links and API return 404 while saved suggestions are kept. Set `SUGGESTIONS_ENABLED=true` in `.env` to turn it back on.

Signed-in shoppers can suggest a product (barcode, names, size, category, allergens seen on the package) or an allergen missing from the list at `/suggest`; a "product not found" scan links there with the barcode filled in. Nothing suggested is public. In **Suggestions**, the team either dismisses a suggestion or:

- **Check and add product** opens the normal product form filled in from the suggestion, with status *Unknown*. Check every field against the package label, then save; the suggestion is marked added only when the product is saved.
- **Add to allergen list** creates the allergen after the team confirms its code and both names.

Shoppers see *Waiting for review*, *Added*, or *Not added* on their suggestion page. Each account may have 20 suggestions waiting at once, and suggestions are deleted with the account.

## Smartphone app API

The Android and iPhone app uses the same accounts, catalog, and suggestions as the website through a JSON API at `/api/v1`. Send `Accept: application/json`; add `Accept-Language: en` for English messages (Japanese is the default). Sign-in uses Laravel Sanctum tokens: `register` and `login` return a `token`, which signed-in requests send as `Authorization: Bearer <token>`. Each device has its own token; `logout` ends only that device's.

| Method | Path | Sign-in | Purpose |
|---|---|---|---|
| POST | `/api/v1/register` | — | Create a shopper account: `name`, `email`, `password`, `password_confirmation`, `consent` (true), `device_name` |
| POST | `/api/v1/login` | — | `email`, `password`, `device_name` → `token` and `user` |
| GET | `/api/v1/allergens` | — | The allergen list (`code`, `name_ja`, `name_en`) |
| GET | `/api/v1/products/barcode/{barcode}` | — | Look up a scanned barcode; 404 with a `message` if it isn't in the catalog |
| GET | `/api/v1/products?q=&category=` | — | Search by name or exact barcode, 20 per page |
| GET | `/api/v1/products/{id}` | — | One product |
| GET | `/api/v1/me` | ✓ | The account, its `allergens` (codes) and `saved_products` (ids) |
| PUT | `/api/v1/me/preferences` | ✓ | Replace `allergens` and `saved_products` (up to 50) |
| GET | `/api/v1/me/saved-products` | ✓ | Saved products with details |
| GET | `/api/v1/me/suggestions` | ✓ | The account's suggestions and their `status` |
| POST | `/api/v1/suggestions` | ✓ | Suggest a product or allergen (same fields as the website form) |
| POST | `/api/v1/logout` | ✓ | Sign out this device |
| DELETE | `/api/v1/me` | ✓ | Delete the account (`password` required) |

Products include both language names, `information_status` (`recorded`, `unknown`, or `ai_draft`), `is_sample`, their `allergens`, and `ai_sources` (pages an AI estimate was based on). **An `unknown` product must be shown as "information unconfirmed", never as allergen-free. An `ai_draft` product is an AI estimate the team hasn't checked: show its allergens with a warning.** An empty allergen list never means a product is safe. Validation errors return 422 with an `errors` object; a missing or expired token returns 401.

Phones can only reach the API at an HTTPS address that is online (iPhone blocks plain HTTP by default), so test against a deployed site or a `herd share` link rather than `allerscan.test`.

## Product data

The team enters real products from their packaging: barcode, Japanese and English names, size, the allergens the label declares, the source (for example "Package label, photographed 2026-10-01"), and the date checked. New entries are real catalog records. Until allergens have been checked against the label, leave **Information status** as *Unknown*; shoppers then see "Information unconfirmed" rather than "None recorded".

When a team member scans or types a barcode that isn't in the catalog on the shopper **Scan** page, **Register this product** opens the add-product form with the barcode filled in. Shoppers instead get AI lookup when it is on, or a not-found message. The team's product page also has its own barcode box with a camera button: a registered (or archived) barcode opens that product for editing, and a new one opens the add-product form.

The product form also takes an optional **product photo** (JPEG, PNG or WebP up to 4 MB; SVG is refused). It replaces the emoji icon on product cards, the product page, the team's list, and the app API's `image_url`. Photos are stored on the public disk in `storage/app/public/products`, so each machine needs `php artisan storage:link` once; they are not in Git.

In the product form, **Fill in from Open Food Facts** looks the barcode up in the free, crowd-sourced [Open Food Facts](https://world.openfoodfacts.org) database. It fills only empty fields, ticks allergens that map exactly to our list, lists the rest (for example "gluten" or "crustaceans") for the team to decide, and sets the status to *Unknown*. Coverage of Japanese products is limited, and the data is a draft: check it against the package before marking it *Recorded*. Open Food Facts data is under the ODbL, credited on the Privacy & terms page.

`php artisan db:seed` also adds ten **sample records** (`DEMO001`–`DEMO010`) in local and testing environments only. They are fictional, labeled SAMPLE wherever they appear, and used by the automated tests. They are never seeded on a deployed site. Archive them locally once real products are entered if you don't want to see them.

An empty recorded list or no preference match never establishes that a product is allergen-free. Always check the real packaging and manufacturer information.

## AI lookup for unregistered barcodes

When anyone scans a real product barcode (JAN/EAN-13, EAN-8 or UPC-A with a valid check digit) that isn't in the catalog, Google Gemini looks it up on the web while the page asks for a photo of the ingredients label. Gemini reads the allergen statement from the photo, and the photo is then deleted. The result is registered automatically with the status *AI estimate (unconfirmed)*, shown everywhere with a warning and never as allergen-free. The team sees a badge and an **AI estimates only** filter in `/admin/products`, checks each product against the package label, and sets it to *Recorded*.

The web search supplies the name, size and category; the label photo supplies the allergens, and a photo that shows none never removes allergens found on the web. Anyone can send the first label photo; only signed-in users can replace one that has been read. Gemini must quote the exact barcode it matched and cite a page, or its answer is ignored and Open Food Facts is tried instead. Each barcode is researched once, and searches and photos count toward daily limits per person (`AI_LOOKUP_PER_PERSON_DAILY_LIMIT`, 10) and for everyone (`AI_LOOKUP_DAILY_LIMIT`, 100). Visitors are counted by internet address, so people on the same Wi-Fi share one limit; raise it for a demo.

To turn it on, create your own free API key in [Google AI Studio](https://aistudio.google.com), put it in `.env` (never in Git), and keep a queue worker running:

```
AI_LOOKUP_ENABLED=true
GEMINI_API_KEY=your-own-key
```

It uses Gemini's free tier: Gemini 2.5 Flash with Google Search (up to 500 searches a day) and Gemini 3.8 Flash for label photos. Free-tier content may be used by Google to improve its products, which the Privacy & terms page says while AI lookup is on. Tests never use the real key.

## Another developer's machine

Each computer has its own copy of the code and its own database. Products entered on one computer, including ones registered by AI, do not appear on another.

**Requirements:** PHP 8.4.1+ (the locked Symfony 8 packages need it), Composer, Node 20.19+ or 22.12+ (Node 24 recommended), Git, and MySQL 8+ or MariaDB 10.4+. PHP needs the `pdo_mysql`, `pdo_sqlite`, `sqlite3`, `mbstring`, `intl`, `fileinfo`, `zip`, and `openssl` extensions; Herd includes them. The project folder must be named `allerscan` so the site is served at `https://allerscan.test`, matching `APP_URL`.

### macOS: Laravel Herd + DBngin + phpMyAdmin

1. Install [Laravel Herd](https://herd.laravel.com) (select PHP 8.4), [DBngin](https://dbngin.com), Node.js 24, and Git.
2. In DBngin, create and start a **MySQL** service on port 3306. Its default login is `root` with no password.
3. In phpMyAdmin, click **New**, name the database `allerscan`, choose the collation **`utf8mb4_unicode_ci`** (other collations can garble Japanese text), and click **Create**. Do not create tables; the migrations do that.
4. Get the code and install it:

    ```sh
    cd ~/Herd
    git clone https://github.com/sunilt58/allerscan.git
    cd allerscan
    cp .env.example .env
    composer install
    php artisan key:generate
    ```

5. In `.env`, set `DB_USERNAME` and `DB_PASSWORD` to the login you use in phpMyAdmin. The defaults (`root`, empty password) match DBngin.
6. Create the tables, sample products and team account, and build the site:

    ```sh
    php artisan migrate --seed
    php artisan storage:link
    npm ci
    npm run build
    herd secure allerscan
    ```

7. Start the background worker with `php artisan dev` (see **Running locally**), then open `https://allerscan.test`.

### Windows: Laravel Herd + XAMPP (phpMyAdmin)

DBngin is macOS-only, so on Windows use [XAMPP](https://www.apachefriends.org) just for its database (MariaDB) and phpMyAdmin; Herd serves the site.

1. Install [Laravel Herd for Windows](https://herd.laravel.com) (select PHP 8.4), XAMPP, Node.js 24, and [Git for Windows](https://git-scm.com).
2. In the XAMPP Control Panel, start **Apache** (needed only for phpMyAdmin) and **MySQL**. If MySQL won't start, another program is using port 3306.
3. Open `http://localhost/phpmyadmin`, click **New**, name the database `allerscan`, choose **`utf8mb4_unicode_ci`**, and click **Create**.
4. In PowerShell:

    ```powershell
    cd $HOME\Herd
    git clone https://github.com/sunilt58/allerscan.git
    cd allerscan
    copy .env.example .env
    composer install
    php artisan key:generate
    ```

5. XAMPP's database is MariaDB, so in `.env` set:

    ```
    DB_CONNECTION=mariadb
    DB_DATABASE=allerscan
    DB_USERNAME=root
    DB_PASSWORD=
    ```

6. Create the tables and build the site:

    ```powershell
    php artisan migrate --seed
    npm ci
    npm run build
    herd secure allerscan
    ```

7. Product photos need a link that Windows only lets administrators create. Open PowerShell **as administrator** (or turn on **Settings → System → For developers → Developer Mode**), go to the project folder, and run `php artisan storage:link`. Without it, product photos don't show.
8. Start the background worker with `php artisan dev` (see **Running locally**), then open `https://allerscan.test`.
9. Run `php artisan test --compact` once. The app has been developed on macOS with MySQL, so this confirms it works with Windows and MariaDB. If MariaDB causes problems, install MySQL Community Server 8.4 instead and use `DB_CONNECTION=mysql`.

### Running locally

AI research and label photos run in the background, so a queue worker must be running (`QUEUE_CONNECTION=database`). `php artisan dev` runs one together with the other development processes. If it doesn't work on your computer, run `php artisan queue:work` in its own terminal and keep it open; Herd serves the site itself. Restart the worker after pulling new code. One worker handles one job at a time, so a second `php artisan queue:work` lets a web search and a label photo run together.

Sign in to the team area with `admin@allerscan.test` and the `ADMIN_PASSWORD` in `.env` (see **Catalog management**). `npm run dev` watches frontend edits; `npm run build` produces assets without a continuously running Node process.

### After pulling new code

```sh
git pull
composer install
npm ci
npm run build
php artisan migrate
```

Then restart `php artisan dev` or the queue worker.

### Sharing a temporary link

To open your local site on a phone or another computer on any network, share it through Herd's Expose tunnel. The first time, create a free account at [expose.dev](https://expose.dev) and save your token with `expose token YOUR_TOKEN` (`%USERPROFILE%\.config\herd\bin\expose.exe` on Windows).

1. In `.env`, set `APP_DEBUG=false`, then run `php artisan config:clear`. Error pages would otherwise show your code and settings to anyone with the link.
2. Start the link:

    ```sh
    expose share https://allerscan.test --dns=true
    ```

    On Windows, plain `herd share` returns 502 errors because Expose can't resolve `allerscan.test` without `--dns=true`. Copy the **Public URL** it prints (`https://….sharedwithexpose.com`).
3. Check the link on a phone using mobile data rather than Wi-Fi.
4. Press **Ctrl + C** to stop sharing. Set `APP_DEBUG=true` and run `php artisan config:clear` again if you want detailed errors back for development.

On the free plan a link lasts 60 minutes and the address changes each time. Your computer must stay on with Herd and the database running. Anyone with the link can reach the whole site, including the `/admin` sign-in, so share it only with people you trust.

## Code map

- `app/Http/Controllers/CatalogController.php`: search, exact barcode lookup, active product details, and bounded saved-list results.
- `app/Livewire/ProductManager.php`: admin catalog editing and validation.
- `app/Http/Controllers/AccountController.php`: registration, synced allergens and saved products, account deletion.
- `app/Http/Controllers/SuggestionController.php` and `app/Livewire/SuggestionReview.php`: shopper suggestions and the team's review list.
- `app/Services/UnregisteredProductLookup.php`, `ProductResearcher.php`, `Gemini.php`, `app/Jobs/`, `app/Http/Controllers/AiLookupController.php` and `app/Livewire/AiLookupStatus.php`: AI lookup, label photos, and the waiting page.
- `routes/api.php`, `app/Http/Controllers/Api/V1/`, and `app/Http/Resources/`: the smartphone app API. Registration and suggestion rules are shared with the website through `app/Http/Requests/`.
- `resources/views/components/admin-layout.blade.php` and `resources/css/admin.css`: the team area's layout.
- `resources/views/`: shopper pages, shared components, settings, and admin management.
- `resources/js/app.js`: local preferences, highlighting, saved lists, camera, speech, and installation prompt.
- `resources/css/shopper.css`: consumer layout and responsive design; `themes.css` supplies palettes.
- `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`: installation and offline behavior.
- `database/seeders/DatabaseSeeder.php`: first team account, plus local-only sample records.

## Public deployment

1. Copy `.env.production.example` to `.env` on the server and fill in every blank value, including `APP_KEY` (`php artisan key:generate`), database credentials, `APP_URL` (HTTPS), `CONTACT_EMAIL`, `ADMIN_EMAIL`, and a strong, unique `ADMIN_PASSWORD`.
2. `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `php artisan migrate --force`.
3. `php artisan db:seed --force` creates the first team account from `ADMIN_EMAIL` and `ADMIN_PASSWORD`. It refuses to run with the default password and adds no sample products.
4. `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
5. Configure database backups and error monitoring on the host.
6. When the catalog holds real, checked products, set `APP_NOINDEX=false` so search engines may list the site.

All web responses send security headers (`X-Frame-Options`, `nosniff`, a restrictive CSP, `Permissions-Policy`, and HSTS over HTTPS in production). Requests from any proxy are trusted so client IPs and HTTPS are detected behind a load balancer; restrict this in `bootstrap/app.php` if the app is exposed directly. While `APP_NOINDEX=true` (the default), responses include `X-Robots-Tag: noindex`. The **Privacy & terms** page is linked in the footer.

## Verification

```sh
php artisan test --compact
npm run build
npm run test:browser
```

PHP tests use isolated in-memory SQLite and cover public search/detail routes, missing and archived products, request limits, output escaping, admin authorization, catalog validation, registration, preference sync, account deletion, suggestions, team-only access, and the app API.

Browser tests use installed Google Chrome and the running Herd site, and need the local sample records. They do not edit the development catalog; the account and suggestion tests each create one account and delete it again. Set `PLAYWRIGHT_BASE_URL` to override the URL. They cover allergen highlights, saved-list recovery and synchronization, voice selection using simulated browser voices, themes, phone layouts, camera denial, and service-worker offline behavior. Screenshots are saved under the ignored `storage/app/testing/` directory.

Physical camera barcode detection, actual device voices, and installation on real iPhone/Android devices still need device testing. Automated checks simulate denied camera permission and browser speech output.
