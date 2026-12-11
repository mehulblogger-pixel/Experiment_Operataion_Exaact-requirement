# Go-live guide — for the platform owner

Plain steps to make self sign-up, e-mail and payments work on
**operations.mghaiapps.com**. Do them in this order. The **Platform setup** page
ticks each one green as it is done.

## Before all this: test on a test copy
Run the test book on a separate **test copy** first (`docs/testing-start-guide.md`). It shows a
red banner, e-mails only your testers, takes only Razorpay test payments, and keeps its own data
folder, so nothing done there can reach the live site or a customer.

## 0. Upload the latest code
Upload the latest version of the app to the server first (as usual).

## 1. Sign in as the platform owner
- Open **https://operations.mghaiapps.com/login**.
- Sign in with the **main site's Master Admin** account (the platform owner's
  account — not any company's account).
- In the left menu you will see **Owner home** and **Platform setup**. A company's
  own administrators never see these and are refused if they type the address.
- Once step 7 is done, sign in at the Super Admin address instead
  (e.g. **https://operations-admin.mghaiapps.com/login**).

## 2. Open Platform setup
Left menu → **Platform setup**. The **Go-live checklist** at the top shows what is
ready (✓) and what is still to do (!), each with an **Open →** link.

## 3. E-mail
On **Platform setup → Platform e-mail**. You need from your mail provider:

| Box | Microsoft 365 example |
|---|---|
| Mail server (SMTP host) | `smtp.office365.com` |
| Port | `587` |
| General — From address / Mailbox login | `noreply@your-domain` |
| General — Mailbox password | that mailbox's password |
| Account & password — From address | `accounts@your-domain` |
| Account & password — Mailbox login / password | blank if it is an alias the general mailbox may "send as"; otherwise its own login |

- Sign-up codes, temporary passwords and reset links go from the **account & password**
  address; everything else from the **general** address.
- Microsoft 365: "Authenticated SMTP" must be switched on for the mailbox (Microsoft 365
  admin centre → Users → the mailbox → Mail → Manage e-mail apps), and the general
  mailbox needs "Send as" on the account address if you leave its login blank.
- Press **Save platform e-mail**, then **Send a test e-mail** for each sender to your own
  address. "Sent" means your mail server accepted it — open your inbox (and spam) and
  check which address it came from.
- If a test fails, the reason is shown in plain words.

**Checking delivery later:** Platform setup → **Recent e-mails from the main site** lists
who, what, and Sent / Not sent with the reason. Sign-up codes, passwords and reset links
are never kept.

## 4. Payment (Razorpay)
1. Razorpay Dashboard → Account & Settings → **API Keys** → generate **Test** keys.
2. Super Admin → **Platform setup** → **Payment (Razorpay)** → paste Key ID and Key Secret → **Save payment keys**.
3. Platform setup → **Check payment keys** → "Razorpay accepted the keys — TEST keys".
4. Buy a plan as a test company with Razorpay's test card — no real money moves.
5. When ready for real customers, repeat with **Live** keys (`rzp_live_…`) and check again.

## 5. Your numbers (prices, GST, storage, trial)
Nothing is for sale until you set your prices. The app has no built-in price, and a box left
blank means "not for sale". Every box shows a suggested starting value from market research and
the reason for it (see `docs/pricing-research.md`). "Fill in the suggested values" puts them into
the empty boxes; check them, then press **Save**.

- **Owner home → Pricing** (or Platform setup → Open →) opens **Plans, pricing & usage**. It holds:
  - the price of each module (per company) and of each login, per month;
  - yearly prices, either typed in or left blank to use the **yearly discount**;
  - **GST**;
  - the AI top-up price;
  - the logins included in each console plan.

  Press **Save & push to all workspaces** to update existing companies at once.
- **GST:** switch it on only once you are GST-registered. Enter your GSTIN, legal name, address,
  rate (18%) and SAC code (997331; confirm with your accountant), and choose whether prices are
  before GST or include it. From then on the customer sees the GST before paying, pays the total,
  and gets a **tax invoice** (EX/2026-27/0001 …) under Subscription → Payment history.
- **Invoice logo:** Plans, pricing & usage → GST → **Logo on invoices**. Upload a PNG or JPG, or tick
  "Use the logo from your Company profile". Every invoice and receipt also shows "✓ PAID via
  Razorpay", the total in words and the Razorpay payment reference.
- **Customer's GSTIN:** at checkout the customer sees **Bill to** (name, GSTIN, state, address) and
  can enter their GSTIN. A mistyped GSTIN is refused before payment. If a customer paid without it
  and asks later, go to Owner home → **GST invoices** → **Correct**, enter the GSTIN and a reason.
- **Each month:** Owner home → **GST invoices** → choose the month → **Download for the
  accountant (CSV)**.
- **Companies → 💾 Storage allowance:** base GB per company, GB per login, and the extra pack's
  size and price.
- **Companies → 🚀 Self sign-up & free trial:** trial days (30), trial storage (MB), trial logins,
  the warning interval (15 days), and deletion after 90 days.

## 6. The nightly job
In the hosting panel (cPanel → **Cron Jobs**) add once a day, e.g. 02:30:

    php /home/USER/public_html/cron.php

(the exact path is shown on the checklist). It sends warnings, records last use and
storage, and removes unused free trials. The checklist shows when it last ran.

## 7. Super Admin on its own address
So that Super Admin has a completely separate sign-in, away from the address companies use:

1. **Platform setup → Super Admin address** → type e.g. `operations-admin.mghaiapps.com` → **Save address**.
   Use a **one-level** address (only one word before `mghaiapps.com`). A nested one such as
   `admin.operations.mghaiapps.com` never opens on MilesWeb: the panel creates its DNS record and
   certificate only for one-level sub-domains. The box suggests a suitable address.
2. Create the address in your hosting: press **Create it in cPanel for me** (shown when cPanel is
   connected), or by hand in cPanel → **Domains** (or **Subdomains**) → create
   `operations-admin.mghaiapps.com` with the **same folder** as the main site. cPanel adds the free
   security certificate (AutoSSL) within about an hour.
3. Open **https://operations-admin.mghaiapps.com/login** and sign in with the platform-owner account.
4. **Platform setup → Lock Super Admin to this address.** (The button only works on the new address,
   so you can never lock yourself out of an address that does not open yet.)

From then on: Super Admin opens only at the new address; on the main address the menu shows
**Super Admin ↗**; at the new address only the platform owner can sign in.

**If the new address ever stops working:** cPanel → File Manager → in the folder `exaact_data`
(next to the app folder) create an empty file named `superadmin-unlock`. Super Admin opens on the main
address again until you delete that file.

## 8. Switch on self sign-up — last
When every other line is green: Owner home → **Cloud workspaces & requests** → "How does a
new company get a workspace?" → choose **Companies sign themselves up at /start** → Save. (The
other two choices: only you add companies, or companies apply and you approve each one.) The
trial length and limits are under Companies → **🚀 Self sign-up & free trial**. Then try it
yourself in a private window at **/start** with an e-mail you can read.

## Before the first update: database password still in config.php?

If `/deploy-check.php` says the real database details are only in `config.php`, any update
would take the site down (every update replaces `config.php`). Move them once, with no editing:

1. Back up (mPanel → Backups, and Admin → Backup & restore).
2. Upload the one-file zip `EXAACT-move-settings-helper.zip` into the app folder → Extract.
3. Open `https://<site>/move-settings.php`, sign in with the administrator login, press
   **Move my settings**.
4. It copies the settings unchanged into `config.local.php`, checks the site still opens the
   same database with the same admin login, undoes itself if any check fails, and deletes itself.
5. Open `/deploy-check.php`: `config.local.php` → has real details: yes, read by the app: yes.

The helper (source: `deploy-helpers/move-settings.php`) never shows a password, never changes
`config.php`, the database or the admin password, and refuses to run if `config.local.php`
already exists. It is not part of the application or of any update zip.

## Updating the live site after testing

Test every change on the test copy (opstest.mghaiapps.com) first. When testing is complete,
ask Claude to **"prepare the live update"**: it builds one update zip from the final code.
The zip is the same for both sites and never contains `config.local.php`, `tenants.php`, the
`tests/` folder or any data — so the live site stays live and the test copy stays a test copy.
**Never copy files from the opstest folder to the live folder.**

1. **Back up live.** mPanel → **Backups** → full backup. Also on operations.mghaiapps.com:
   Admin → **Backup & restore** → **Take a backup now**.
2. **Find the live app folder.** mPanel → **Domains** → operations.mghaiapps.com → its
   **Document Root** (the folder holding `index.php` and `config.local.php`).
3. **Upload and extract.** mPanel → **File Manager** → that folder → upload the zip →
   right-click → **Extract** → overwrite. Delete the zip afterwards.
4. **Leave alone:** `config.local.php`, `tenants.php`, and the `exaact_data` and
   `exaact_backups` folders next to the app folder.
5. **Check the upload landed.** Sign in as admin → open `/deploy-check.php` → every file matches.
   The page also shows a **Time zone** line. Since 16 Nov 2026 the app sets India time
   itself (`lib/timezone.php`), whatever the server's own clock is, so the line should read
   "the app uses India time (Asia/Kolkata) … same as India time". The server clock shown
   beside it may say UTC; that is fine. If the line ever says the app does **not** use India
   time, every time the app records (for example the six-hour CERT-In clock) is off by the
   difference shown, so tell Claude before going further.
6. **Check it is live:** no red TEST COPY bar; Platform setup → send a test e-mail; Payment
   (Razorpay) → **live** keys (`rzp_live_…`) → Check payment keys; one small real payment,
   then refund it in Razorpay.
7. **Something wrong?** Restore the backup from step 1.

**One time only — after 2026.11.60 is live (security fix of 9 Dec 2026).** Versions up to
2026.11.59 let anyone download files from the app folder, `config.local.php` included, through a
special web address. 2026.11.60 closes it. Because the old version may already have leaked them,
change these on the live site, the test copy and the demo site (passwords never go in chat):

1. **Database password:** mPanel → **MySQL Databases** → the site's database user → change
   password → then put the same new password in that site's `config.local.php` (File Manager →
   Edit: the `'pass'` line inside the `'db'` part only) → open the site to check it still signs in.
2. **Master Admin password:** sign in → your name → change password.
3. **E-mail (SMTP) password:** change it at your e-mail provider, then in the app's e-mail settings.
4. **Razorpay keys:** Razorpay dashboard → regenerate the key secret → paste it in Payment settings
   → Check payment keys.
5. **Look for signs of use:** ask the hosting company (MilesWeb) for the access logs and search them
   for `r=assets/..`. Tell Claude if any line is found.

## The demo site — for showing clients (owner, 8 Dec 2026)

A **third** site, apart from the live site and the test copy. It holds only made-up
example records, so you can show EXAACT to a client without showing anyone's real data,
and put it back to the start after every showing. It runs the **same update zip** as the
test copy.

**Set it up once — the easy way (version 2026.11.59 and later, about 10 minutes, no file to edit):**

1. **Web address.** mPanel → **Domains** → add a sub-domain, for example
   `demo.mghaiapps.com`. Note the folder mPanel gives it.
2. **Upload.** mPanel → **File Manager** → open that folder → **Upload** the update zip →
   right-click it → **Extract**. If the files land in a folder called `exaact-2026.11.xx`,
   open it, select everything, **Move** it up one level into the sub-domain's folder, and
   delete the empty folder and the zip. **Never copy files or data from the live or
   opstest folders.**
3. **Open the site** (`https://demo.mghaiapps.com`) → the **Licence Agreement** page → type
   your name, tick the three boxes → **Accept**.
4. **Set up the system** page → click **🎬 Setting up a DEMO site for showing clients? Click
   here** → type an admin password of your own twice (10+ characters, a letter and a number,
   not containing "admin"; write it down) → **Make this the demo site**. Nothing to create in
   mPanel: it uses the built-in database, kept in its own protected folder
   (`exaact_data_demo`, beside the app folder).
5. **Sign in** as `admin` with that password → the short **welcome form** (company name,
   industry: Third-party inspection) → **Save**. It opens **Settings → Demo for clients**.
   The green **"DEMO — sample data"** bar is on every page.
6. Type one easy password for the example people twice → **Prepare demo** (step 7 below
   explains what it makes). Done.

The demo box appears only on a brand-new, empty install. It never appears, and the page
refuses it, on the live site or the test copy.

**Or by hand (the older way, if the folder cannot be written by the web server):**

1. **Sub-domain.** mPanel → **Domains** → add a sub-domain, for example
   `demo.mghaiapps.com`, with its own folder (for example `demo.mghaiapps.com/exaact_demo/app`).
2. **Database.** mPanel → **Databases** → **MySQL** → a new empty database and a new user
   with all rights on it (as you did for opstest). Note the three values: database, user,
   password.
3. **Code.** Upload the latest update zip into the demo app folder and extract it (as for the
   test copy). **Never copy files or data from the live or opstest folders.**
4. **Settings file.** In that folder copy `config.local.sample.php` → rename the copy to
   `config.local.php` → fill in the database values from step 2 and an admin password of
   your own → remove the two `//` in front of `'demo_copy' => true,` → save.
   (Leave `'test_copy'` as it is: the demo switch turns test-copy mode on by itself.)
5. **Open the site.** Sign in as `admin`. A calm green bar reads **"DEMO — sample data"**.
   It keeps its own folders `exaact_data_demo` and `exaact_backups_demo` beside the app
   folder — never the test copy's or the live site's.
6. **Your company.** Settings → set the company name and logo the client should see.
7. **Prepare demo.** Settings → **Demo for clients** → type one password for the demo
   logins twice (an easy one to type in front of a client — never a real password) →
   **Prepare demo**. It makes 12 example people in two offices — Ahmedabad (Director Anand,
   Operations Manager Sanjay, coordinator Neha, sales Pooja, engineers Vikram, Ravi and Amit,
   finance Kavita, Quality Head Kiran — added in 2026.11.73 so a nonconformity can be worked
   through and closed) and Mumbai (Branch Manager Rohit, coordinator Meera, engineer Imran) —
   the client *Sunrise EPC Projects* with its portal login, three more example companies,
   and today's work: a call to allocate, an engineer on site, an issued report, a site
   posting, a client request, a voucher, **a call Mumbai sends to Ahmedabad** (DEMO-C-201,
   credit already agreed) and **an engineer changed because of leave** (DEMO-J-104, Ravi →
   Vikram, changed by Neha with the reason). It also fills **every month since the year
   began** (or the last six months, whichever is longer) with finished jobs, issued
   reports, invoices, payments (one part-paid, one overdue), quotations won and lost, two
   complaints and paid vouchers — so the Director's, Operations Manager's and Branch
   Manager's dashboards are full. Every amount is an example.

   The demo site **never loads the built-in list of client and vendor names** — only the
   demo's own made-up companies. If Settings → Demo for clients shows a yellow warning that
   other names are present, the site was started from a copy of another database: make a
   new empty database for it (step 2). The warning deletes nothing.

   **Everyday agency problems (2026.11.55).** The demo also holds the situations a TPIA agency
   meets every day, so the app can be seen refusing or warning on its own: Amit's ultrasonic
   certificate has lapsed (he cannot be put on work), the ultrasonic gauge's calibration has
   lapsed and the report naming it (DEMO-IR-0105) will not issue — while Ravi's hydro test report
   (DEMO-IR-0106, 2026.11.68) is approved and ready for "📤 Issue & send" with two example documents —
   a client (Gulmohar) is on hold
   for an overdue invoice, Sunrise's stage inspection repeats every month, every person has a
   yearly impartiality declaration (one declared conflict with its safeguard), two internal
   audits cover the whole standard, three clients were asked for feedback, turnaround targets
   are set, and **example salaries** (engineers on their team-member record, the office team as
   a monthly salary on the Industrial business unit) feed the month-end cost run so the profit
   screens show real-looking figures. Every salary, rate and date is an example, not advice.
   The demo script's **Spotlights** section (A–K) says who to sign in as for each one.

**Before and after each showing:** Settings → Demo for clients → **↻ Reset demo**. Every
record goes back to the start and today's dates are put in again. Your Settings and your own
login are kept. Follow the demo script (about 40 minutes, 10 scenes, plus the Spotlights you pick) while you show.

**Updating it:** with the same zip as the test copy, the same way (back up, upload, extract,
leave `config.local.php` and the `exaact_*` folders alone). Then press Reset demo once. A demo
prepared on an older version is brought up to date by that Reset: people and companies added
since (for example the Mumbai branch in 2026.11.54) are made once, with the same demo password
as the others.

**Setup page safety (2026.11.59).** The first-time setup page (`/setup-db`) now takes new
database settings only on a brand-new install, or on a site whose own MySQL refuses its saved
user/password or database name (so that can still be corrected without a file). On a working
site it answers "already set up" — before this, a visitor who was not signed in could rewrite
a working site's settings file. When it does write the file, every other line (TEST COPY,
demo, data folder, testers' e-mail list) is kept.
