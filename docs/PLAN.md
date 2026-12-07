# Hosting billing system: build plan

নিজের server-এ চালানোর billing system, যা দিয়ে hosting ও domain বিক্রি করা যাবে।
WHMCS-এর মূল feature থাকবে, তার ওপর dPanel-এর জন্য বাড়তি feature। এক বা একাধিক
dPanel server-এর account এখান থেকেই তৈরি ও নিয়ন্ত্রণ হবে।

**অবস্থা (6 ডিসেম্বর 2026):** Phase 0 থেকে 4-এর code হয়েছে: role, admin পাতা, dPanel
server ও health check, package sync, plan ও দাম, store, branding, order, coupon,
invoice ও PDF, manual payment, SSLCommerz ও PayPal, এবং payment-এর পর নিজে থেকে hosting
account তৈরি, suspend, restore, upgrade, terminate ও dPanel-এ এক click-এ login। Gateway
দুটো ও dPanel-এর account API শুধু নকল উত্তর দিয়ে test করা; আসল sandbox account ও আসল
dPanel server দিয়ে এখনো চালানো হয়নি। Live server-এ cron, queue worker, mail ও credential
বসানো বাকি।

Phase 5 (domain, registrar, DNS editor) ও Phase 6-এর code হয়েছে: due-র আগে নিজে থেকে
renewal invoice, reminder, বকেয়া hosting suspend ও payment-এ আবার চালু, terminate-এর
তালিকা (admin নিশ্চিত করলে তবেই), domain auto-renew, এবং admin থেকে বদলানো যায় এমন
email template। দিনগুলো admin-এর Automation পাতা থেকে বদলানো যায়।

Transfer (7 ডিসেম্বর 2026), শুধু admin-এর জন্য:

- **Hosting ও data transfer:** এক dPanel server থেকে আরেকটায় website, database, DNS
  record ও mailbox (mail সহ) copy।
  Admin দেখে confirm করলে service নতুন server-এ যায় ও পুরোনো account বন্ধ হয়
  (`app/Services/Provisioning/ServiceMover.php`)। দুই server-এর API token dPanel admin-এর
  হতে হবে, scope `websites:read` এবং পুরোনোটায় `migration:read`, নতুনটায়
  `migration:write`। FTP, cron, SSL ও Node/Python/Docker app copy হয় না; এক website-এর
  একটাই database যায়। VPS সরানো যায় না।
- **DNS ও mail copy:** দুই server-এই নতুন dPanel ও dRust লাগে (migration API-র `dns` ও
  `mail` package)। পুরোনো হলে website যায়, বাকিটা তালিকায় "Not copied" দেখায়। নতুন server
  DNS zone বানিয়ে পুরোনো server-এর IP ও mail host-এর জায়গায় নিজেরটা বসায়; nameserver ও
  DKIM key নিজের রাখে। Mailbox-এর password-এর শুধু hash যায়: mail app-এ password একই
  থাকে, dPanel-এর webmail-এর জন্য একবার password দিতে হয়। DNS বদলের পরে পুরোনো server-এ
  আসা mail "Copy new mail" দিয়ে আনা যায়; তাতে website বদলায় না।
- **User transfer:** hosting আরেক customer-এর নামে দেওয়া। Domain সাথে যায় না।
- **Server revoke:** নতুন order বন্ধ, সব hosting সরানো, তারপর credential মুছে server বাদ।

এগুলোও শুধু নকল dPanel দিয়ে test করা।

Phase 7 (8 ডিসেম্বর 2026), LICENSE ও product-এর নাম বাদে code হয়েছে:

- **Support:** ticket, এবং `staff` role, যে শুধু ticket দেখে ও উত্তর দেয়।
- **Login:** admin এক click-এ customer-এর account বা তার dPanel-এ ঢুকতে পারে, সব
  Activity-তে লেখা থাকে। Email-এ পাঠানো এক বারের login link আছে, শুরুতে বন্ধ। Customer-এর
  জন্য API token নেই।
- **Refund ও credit:** gateway-তে, credit-এ বা বাইরে হাতে। Renewal invoice আগে credit
  থেকে টাকা নেয়। SSLCommerz-এ refund শুধু BDT-তে, আর ওদের কাছে server-এর IP অনুমোদন লাগে।
- **Tax:** দেশ ধরে আলাদা হার। **Report:** মাস ও currency ধরে আয়, tax, CSV।
- **Plan-এর সীমা billing থেকে:** storage, website, CPU, email ইত্যাদি plan-এ লিখলে billing
  নিজে dPanel-এ package বানায় ও বদলায় (`POST /api/whmcs/v1/plans/save`, slug `billing_…`)।
  dPanel শুধু দেখায়, বদলাতে দেয় না। আগের dPanel package দিয়েও বিক্রি চলে।
- **বাংলা invoice:** PDF-এর library যুক্তাক্ষর বসাতে পারে না, তাই invoice-এ Print আছে।
- **Installer:** `php artisan billing:install`, নিয়ম [README](../README.md)-তে।

Refund ও plan-এর সীমা পাঠানোও শুধু নকল উত্তর দিয়ে test করা।

## 1. কী কী থাকবে

### WHMCS-এর মতো মূল feature

| Area      | Customer                                             | Admin                                                         |
| --------- | ---------------------------------------------------- | ------------------------------------------------------------- |
| Plan      | Plan দেখা, order, upgrade                             | Plan বানানো, billing cycle ধরে দাম, dPanel package-এর সাথে যুক্ত করা |
| Domain    | নাম search, register, transfer, renew, nameserver বদল | TLD ধরে দাম, registrar বাছাই                                     |
| Billing   | Invoice দেখা, payment, PDF                            | Payment লেখা, refund, credit, বকেয়া তালিকা                        |
| Hosting   | নিজের service দেখা, এক click-এ dPanel-এ login         | Create, suspend, restore, terminate, ব্যর্থ job আবার চালানো        |
| Support   | Ticket খোলা ও উত্তর                                    | উত্তর, assign, বন্ধ করা                                          |
| Promotion | Coupon ব্যবহার                                         | Coupon বানানো, মেয়াদ ও সীমা                                       |

### বাড়তি feature (extended)

| Feature             | কী করবে                                                              |
| ------------------- | -------------------------------------------------------------------- |
| DNS editor          | Customer billing থেকেই নিজের domain-এর record যোগ, বদল ও delete করবে |
| Multi-server health | সব dPanel server-এর অবস্থা এক পাতায়, সমস্যা হলে alert                      |
| Server বাছাই          | নতুন order সুস্থ ও জায়গা আছে এমন server-এ যাবে                             |
| Package sync        | Plan-এর সীমা dPanel-এ পাঠানো, আর dPanel-এর package তালিকা billing-এ আনা    |
| Custom branding     | নাম, logo, রং, email ও invoice-এর চেহারা settings থেকে বদলানো            |
| স্থানীয় payment       | বাংলাদেশি gateway ও manual payment                                     |

**License system থাকবে না।** License key, activation বা call home নেই, টাকা দিয়ে
খোলা লাগে এমন feature-ও নেই। Source সবাই পড়তে পারবে।

WHMCS-এর code proprietary। তাই feature-এর ধারণা নেওয়া যাবে, কিন্তু code, template,
logo বা নাম নেওয়া যাবে না।

## 2. dPanel-এর সাথে সংযোগ

dPanel-এ বেশিরভাগ API আগেই আছে। দুই API-র credential আলাদা, তাই billing প্রতিটা
server-এর জন্য দুটোই encrypt করে রাখবে।

| API             | Credential                                                 | কাজ                                                                           |
| --------------- | ---------------------------------------------------------- | ---------------------------------------------------------------------------- |
| `/api/whmcs/v1` | Client ID + secret (HMAC signature), IP ও domain allowlist | Handshake, plans, provision, change plan, suspend, unsuspend, terminate, SSO |
| `/api/v1`       | `dp-api-` token, scope `websites:write` ও `dns:write`      | Website ও DNS record                                                         |

প্রতিটা dPanel server-এ billing server-এর IP ও hostname দিয়ে
`integrations/whmcs/configure.sh` চালাতে হবে, তারপর API token বানাতে হবে।

### dPanel-এর code পড়ে পাওয়া নিয়ম

1. **এক server-এ এক email-এ একটাই account।** একই customer একই server-এ দ্বিতীয়
   plan কিনলে `409` আসে। তাই _payment-এর আগেই_ দেখতে হবে: অন্য server-এ দিন, না হয়
   upgrade দেখান।
2. **Terminate করার পর অন্তত 30 দিন email আটকে থাকে।** পুরোনো customer ফিরলে
   নতুন account নয়, আগেরটা restore করতে হবে।
3. **Restore হবে `unsuspend` দিয়ে, `provision` দিয়ে নয়।** Terminated account-এ
   `provision` চালালে account active হয়, কিন্তু `purge_after` মোছে না। ফলে 30 দিন
   শেষে চালু customer-এর data delete হয়ে যেতে পারে।
4. **`provision` suspension-ও তুলে দেয়।** দেরিতে চলা retry বকেয়া account খুলে দিতে
   পারে। তাই প্রতিবার call-এর আগে service-এর বর্তমান status দেখতে হবে।
5. **Admin token সব DNS zone দেখে।** প্রতিটা read ও write-এ মেলাতে হবে যে zone-এর
   `owner_id` ওই customer-এর service-এর dPanel `user_id`।
6. **প্রতি token-এ মিনিটে 120 request** (default)। তাই cache ও queue লাগবে।

### dPanel-এ যা যোগ করতে হবে

এগুলো `/var/www`-এর আলাদা dPanel repository-র কাজ। আগের API একই থাকবে, যাতে এখনকার
WHMCS integration না ভাঙে।

| কাজ                                                | কেন                                                       | না করলে                                             |
| ------------------------------------------------- | --------------------------------------------------------- | -------------------------------------------------- |
| `provision`-এ `purge_after` ও `terminated_at` মোছা | ওপরের 3 নম্বর নিয়ম                                         | Billing-কে সবসময় ওই পথ এড়াতে হবে                    |
| `GET /api/v1/health`, scope `health:read`         | CPU, memory, disk ও service-এর অবস্থা এখন শুধু Monitoring পাতায় | শুধু up/down, response time ও SSL মেয়াদ দেখা যাবে       |
| API দিয়ে DNS zone তৈরি                            | এখন শুধু আগে থেকে থাকা zone-এর record বদলানো যায়                | শুধু domain কেনা customer-এর DNS registrar-এ রাখতে হবে |
| Account-এর usage API                              | Billing-এ disk ও bandwidth দেখানো                          | Usage দেখতে dPanel-এ login লাগবে                    |
| এক customer-এর একাধিক account                      | 1 নম্বর নিয়মের সীমা তোলা                                     | এক server-এ এক customer-এর একটাই plan               |

## 3. গঠন

```text
app/
  Models/                  Plan, PlanPrice, Order, Service, Domain, Invoice, ...
  Services/
    Billing/               invoice, payment, renewal, tax
    Provisioning/          ServerDriver interface, DpanelDriver
    Domains/               RegistrarDriver interface, প্রতি registrar-এ এক class
    Payments/              PaymentGateway interface, প্রতি gateway-তে এক class
    Monitoring/            health check ও alert
    Branding/
  Jobs/                    ProvisionService, SuspendService, CheckServer, ...
  Http/Controllers/        Admin/, Client/, Store/, Webhooks/
resources/js/pages/        admin/, client/, store/
```

Server, registrar ও payment gateway interface-এর পেছনে থাকবে। নতুন একটা যোগ করা
মানে নতুন class, billing-এর মূল code বদলানো নয়।

### Database

| Table                       | মূল field                                                                 |
| --------------------------- | ------------------------------------------------------------------------ |
| `users` (আছে)               | নতুন: role (`admin`, `staff`, `client`), currency                         |
| `client_profiles`           | company, phone, ঠিকানা, দেশ, tax number                                    |
| `servers`                   | নাম, URL, credential (encrypted), ধারণক্ষমতা, status                         |
| `server_checks`             | server, up/down, response ms, metric, সময়                                |
| `plans`, `plan_prices`      | dPanel package slug, সীমা; cycle ধরে দাম, main currency-তে                 |
| `plan_server`               | কোন plan কোন server-এ চলবে                                               |
| `orders`, `order_items`     | Order করার সময়ের দাম                                                       |
| `coupons`                   | code, ছাড়, মেয়াদ, ব্যবহারের সীমা                                              |
| `services`                  | client, plan, server, external ID, dPanel user ID, status, পরের due date |
| `domains`, `tld_prices`     | নাম, registrar, মেয়াদ, auto-renew; register/renew/transfer-এর দাম           |
| `invoices`, `invoice_items` | নম্বর, মোট, due date, status                                              |
| `payments`, `credits`       | gateway, transaction ID (unique), পরিমাণ                                  |
| `tickets`, `ticket_replies` | বিষয়, status, message                                                    |
| `settings`                  | branding, tax, invoice prefix, grace days                                |
| `activity_logs`             | কে, কী, কখন, কোন IP থেকে                                                 |

টাকা float-এ নয়, পূর্ণসংখ্যায় (paisa, cent) currency-সহ থাকবে।

### Order থেকে চালু hosting

```text
order → server ও email যাচাই → invoice → gateway থেকে payment নিশ্চিত
      → queue job → dPanel provision → service active → email
```

- Invoice paid হবে শুধু যাচাই করা gateway callback বা admin-এর হাতে। Browser
  ফিরে এলেই paid নয়।
- একই callback দুবার এলে দ্বিতীয়বার কিছু হবে না।
- Provision ব্যর্থ হলে payment লেখা থাকবে, service `failed` দেখাবে, admin খবর পাবে
  এবং job আবার চালানো যাবে।

### বকেয়া হলে (default, settings থেকে বদলানো যাবে)

| কখন                 | কী হবে                                     |
| ------------------- | ------------------------------------------ |
| Due-র 14 দিন আগে    | Renewal invoice তৈরি                       |
| Due-র 7 ও 1 দিন আগে | Reminder                                   |
| Due-র 3 দিন পরে     | Suspend; payment এলে নিজে থেকেই চালু         |
| Due-র 30 দিন পরে    | Terminate-এর তালিকায়; admin নিশ্চিত করলে তবেই |

## 4. কাজের ক্রম

| Phase                | কাজ                                                               | শেষ হয়েছে বোঝার উপায়                                      |
| -------------------- | ---------------------------------------------------------------- | ------------------------------------------------------- |
| 0. ভিত্তি             | Test setup ঠিক করা, git, role, admin layout, settings             | Test পাস; client admin পাতা খুলতে পারে না                     |
| 1. Server            | Server তালিকা, dPanel client, connection test, নিয়মিত check, alert | দুই server-এর ঠিক অবস্থা দেখায়; একটা বন্ধ করলে একটাই alert আসে |
| 2. Plan ও store      | Plan, দাম, package sync, public plan পাতা, branding                 | Plan পাতায় নিজের brand ও দাম দেখা যায়                        |
| 3. Billing           | Order, coupon, invoice, PDF, manual payment, প্রথম gateway        | Order-এর টাকা দেওয়া যায়; একই callback দুবার এলে সমস্যা নেই      |
| 4. Hosting           | Provision, suspend, restore, upgrade, terminate, SSO             | Payment-এর পর admin ছাড়াই dPanel account চালু হয়            |
| 5. Domain ও DNS      | Search, প্রথম registrar, register/renew/transfer, DNS editor      | Customer নিজের zone বদলাতে পারে, অন্যেরটায় `404` পায়         |
| 6. Automation        | Renewal, reminder, suspend, email template                       | Test-এ সময় এগিয়ে দিলে ওপরের তালিকা মতো কাজ হয়              |
| 7. Support ও release | Ticket, report, installer, documentation, LICENSE                | শুধু README দেখে নতুন server-এ বসানো যায়                     |

Phase 0-4 শেষ হলেই hosting বিক্রি শুরু করা যাবে।

## 5. নিরাপত্তা

- Server, registrar ও gateway-র credential encrypted থাকবে, browser-এ যাবে না।
  `APP_KEY` হারালে এগুলো আর পড়া যাবে না, তাই backup রাখুন।
- Admin-এর জন্য 2FA বাধ্যতামূলক।
- Client শুধু নিজের data পাবে। অন্যের invoice, service, domain ও ticket খোলার
  চেষ্টা test-এ থাকবে।
- Gateway callback signature দিয়ে বা gateway-কে জিজ্ঞেস করে যাচাই হবে।
- Domain search ও login-এ rate limit থাকবে।
- Logo শুধু PNG, JPG বা WebP; SVG-র ভেতরে script থাকতে পারে।

## 6. শুরুর আগে যা ঠিক করতে হবে

| সমস্যা                                                       | সমাধান                                           |
| ---------------------------------------------------------- | ---------------------------------------------- |
| Command line-এর `php` 8.3, কিন্তু package-এর 8.4.1 বা নতুন লাগে | artisan, cron ও queue worker-এ `php8.4`        |
| PHP-র SQLite driver নেই, তাই 42টা test-এর সবগুলো error দেয়    | `sudo apt install php8.4-sqlite3`              |
| `.env`-এ `APP_ENV=production` ও MySQL database             | Development-এ `local`; migration-এর আগে backup |
| Project git repository নয়                                  | প্রথম বদলের আগে `git init`                      |
| Project folder সবার জন্য writable (`777`)                    | Live করার আগে permission কমানো, `.env` দিয়ে শুরু   |

## 7. যে সিদ্ধান্ত লাগবে

| সিদ্ধান্ত           | পরামর্শ                                                                                                                                                                                            | কখন     |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------- |
| Currency         | ঠিক হয়েছে: যেকোনো currency। দাম শুধু main currency-তে, বাকিগুলো admin-এর দেওয়া rate থেকে (`app/Support/Currencies.php`)। একটাই থাকলে store-এ বাছাই দেখায় না                                                  | Phase 2 |
| Payment gateway  | ঠিক হয়েছে: SSLCommerz (bKash ও Nagad এর ভেতর দিয়ে), PayPal ও manual। কোনটা কোন currency নেবে তা admin ঠিক করে। নতুন gateway মানে `app/Services/Payments`-এ এক class ও `config/billing.php`-এ এক line | হয়েছে   |
| Domain registrar | যেখানে আপনার reseller account ও API access আছে                                                                                                                                                     | Phase 5 |
| License-এর লেখা   | dPanel-এর মতো source-available, তবে custom branding-এর অনুমতিসহ। dPanel-এর license rebrand নিষেধ করে, তাই হুবহু copy করা যাবে না                                                                        | Phase 7 |
| Product-এর নাম    | এমন নাম যাতে "WHMCS" নেই                                                                                                                                                                           | Phase 7 |
