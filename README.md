# dPanel Billing

Sell hosting, virtual servers and domains. It takes the order and the payment, makes the account on your dPanel or Proxmox server, and renews, reminds and suspends by itself.

## What it does

- A store with your own name, logo, colour and domain, in any currency
- Invoices with tax by country, coupons, customer credit and refunds
- Payments through SSLCommerz (also bKash and Nagad), PayPal, or by hand
- dPanel hosting and Proxmox virtual servers, on as many servers as you have; the limits of a plan are set here
- Domains through ResellerClub (LogicBoxes) or by hand, and a DNS editor
- One hosting package for each customer, with what they use of it; others can help with their websites through Shared access in dPanel
- Taking over accounts, websites and packages that were made on a dPanel server, and removing those you do not want
- Moving hosting from one dPanel server to another, with mail and DNS records
- Support tickets, an income report, an activity log, and staff who only answer tickets

## What you need

- PHP 8.4.1 or newer with `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl` and `pdo_mysql`
- MySQL 8 or MariaDB, with an empty database
- Composer 2, and Node.js 20.19 or newer to build the pages
- A web server whose root is the folder `public`, and a certificate for https
- Cron

On Ubuntu or Debian the PHP part is `php8.4-fpm php8.4-cli php8.4-curl php8.4-xml php8.4-gd php8.4-intl php8.4-mbstring php8.4-mysql php8.4-zip`.

`php -v` must show 8.4.1 or newer: Composer and the build of the pages use that command. If it shows an older one, run `sudo update-alternatives --config php`.

## Install

Run everything as the user that runs the website, not as root.

```bash
git clone <address of this repository> billing
cd billing
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan billing:install
```

`billing:install` checks the server, asks for the address and the database, writes `.env`, makes the tables and the first administrator, and shows the cron line.

1. **Cron.** Add the line that the installer shows. It is the only one needed: it also sends the mail and works through the queue.

    ```cron
    * * * * * cd /path/to/billing && php artisan schedule:run >/dev/null 2>&1
    ```

2. **Web server.** For nginx:

    ```nginx
    server {
        listen 443 ssl;
        server_name billing.example.com;
        root /path/to/billing/public;
        index index.php;
        client_max_body_size 25m;
        # ssl_certificate and ssl_certificate_key

        location / { try_files $uri $uri/ /index.php?$query_string; }
        location ~ ^/index\.php$ {
            fastcgi_pass unix:/run/php/php8.4-fpm.sock;
            fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
            include fastcgi_params;
        }
        location ~ /\.(?!well-known) { deny all; }
    }
    ```

    For Apache, `public/.htaccess` is enough when `AllowOverride All` and `mod_rewrite` are on.

3. **Mail.** Fill in the `MAIL_` lines in `.env` with `MAIL_MAILER=smtp`. Until then mail only goes to `storage/logs`.

4. **Log in** with the administrator. Staff must turn on two-factor authentication before the admin pages open.

Keep a copy of `.env` in a safe place. Without its `APP_KEY` the saved passwords of servers, payment accounts and registrars cannot be read.

## First settings

1. **Settings**: your company, logo, currencies and tax.
2. **Servers**: see below.
3. **Plans**: the limits, the servers and the prices.
4. **Settings → Payments**: turn on a way to pay and fill in its account.
5. **Domain prices**, when you sell domains.

Try it first with the sandbox of the payment account and an order of your own.

### Connect a dPanel server

In `.env` on the dPanel server:

```env
WHMCS_API_CLIENT_ID=billing
WHMCS_API_SECRET=<output of: openssl rand -hex 32>
WHMCS_ALLOWED_IPS=<IP address of this system>
WHMCS_ALLOWED_DOMAINS=billing.example.com
```

Run `php artisan config:cache` there. Then add the server here with the same ID and secret, and an API token that a dPanel administrator made. The form says what the token must be allowed to do.

The limits of a plan go from here to dPanel, which shows them but does not let anyone change them. This needs a dPanel whose billing API has `save_plan`. On an older one, make the package in dPanel, press **Sync packages** on the server page, and choose that package in the plan.

### Connect a Proxmox server

Add it with an API token. On its page, add the packages, the IP addresses and the cloud-init templates that customers can choose.

## Update

Make a copy of the database and `.env` first.

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan billing:install
php artisan up
```

## Commands

| Command                         | What it does                                                             |
| ------------------------------- | ------------------------------------------------------------------------ |
| `billing:install`               | Sets up a new server, or finishes an update                              |
| `billing:admin you@example.com` | Makes an administrator, also when nobody can log in any more             |
| `billing:sync-packages`         | Sends the limits of plans to the dPanel servers and reads their packages |
| `schedule:list`                 | Shows what cron runs, and when                                           |

## When something is wrong

- **An order is paid but there is no hosting**: open the hosting in the admin pages. It is tried again every ten minutes.
- **Nothing happens by itself**: cron does not run. Try `php artisan schedule:run` by hand.
- **dPanel answers "Source IP is not allowed"**: the address in `WHMCS_ALLOWED_IPS` is not the one that this server uses to go out.
- **Letters are not joined in the PDF of an invoice** (Bangla, Hindi, Arabic): use **Print** on the invoice and save it as PDF there.
- The rest is in `storage/logs/laravel.log`.

## Develop

```bash
composer setup
composer dev
composer test && npm run check && npm run types:check
```

The tests need the SQLite extension of PHP.
