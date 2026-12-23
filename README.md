# DogPic · [dogpic.net](https://dogpic.net)

Share your dog with the world. DogPic is a free social site for dog photos: post your pup, like and comment, filter by breed, collect badges, and enter the daily photo challenge.

It runs on ordinary **Hostinger web hosting** (PHP + MySQL). There's nothing to install and no build step.

## Features

- **Real accounts:** sign up with username, email and password; a 6-digit code is emailed to verify the address. Log in with email or username. “Forgot password?” emails a reset code. Codes expire after 15 minutes and lock after 5 wrong tries; passwords are stored hashed.
- **Feed** with infinite scroll, sorted by *New*, *Top this week* or *All-time*
- **Breed filters** and **search** (by dog name, breed, caption or username)
- **Likes**, **comments**, and a **share** button. Shared links show the dog's photo as the preview on WhatsApp, Facebook, X and other apps.
- **Profiles** with stats and **13 badges** that show progress bars until unlocked
- **Daily photo challenge** (new theme every day), **Dog of the Day**, a 🔥 **visit streak** and a weekly **Top dogs** page
- **Moderation:** a report button, posts hidden automatically after 3 reports, and an **admin page** to approve, hide or delete posts and ban users
- **Privacy:** "Delete my account" on the profile page; photos are re-saved on the server, which removes hidden data such as GPS location
- **Protection against abuse:** limits on login attempts, email codes, posts, comments, likes and reports; only real photos are accepted
- **Ad slots** (Google AdSense) in the feed, the sidebar and under posts
- Works on phones (bottom tab bar, add to home screen)
- **Follow** other dog lovers, with a **👣 Following** feed tab and a 🔔 when someone follows you
- **Sponsored contests** (admin page → 🏆 Contests): dates, prize, sponsor; the most-liked entry wins
- **Money** (admin page → 💰 Money): Amazon affiliate links on `/shop` and breed pages, a "Buy us a treat" donation button, and **⭐ DogPic Plus**, a monthly supporter subscription through Stripe (star badge, no ads, golden profile). Plus stays "coming soon" until the three Stripe keys are in `api/config.php` (see `config.sample.php`).
- **Printable QR poster** (`#/poster`) for the vet, groomer or dog park
- **Can dogs eat it?** (`/can-dogs-eat`): 70 foods with a page each (safe, careful or dangerous), searchable, and in the sitemap
- **Winner alerts:** yesterday's challenge winner and each contest winner get a 🔔 (and email)
- **Weekly top dogs email** for people who haven't visited in a week (its own switch in Settings, unsubscribe link)
- 🎲 **Random pup** button and **Reply** on comments
- **🐶 Dog profiles:** every dog gets its own page (`#/d/ID` in the app, `/dogs/ID-name-breed` for Google) with all its photos, breed, age, birthday and a short bio the owner can edit. Photos are linked to dogs by name automatically, owners pick their dog when posting, and owners get a 🎂 reminder on their dog's birthday (`api/dogs.php`)
- **📈 Traffic tab** on the admin page: visitors, page views, people on the site now, top pages, where visitors come from, devices, browsers, languages, busiest hours, most active IP addresses and a searchable log of recent visits. Robots aren't counted; IP addresses are deleted after 30 days, everything else after 90 (`api/analytics.php`)
- **🍪 Cookie banner** for visitors in Europe, wired to Google Consent Mode (`js/consent.js`). If you turn on Google's own consent message in AdSense, it takes over and this banner stays hidden
- **Guides:** 12 articles in `guides/` (photo tips, safety, Christmas, fireworks, heatstroke, exercise, puppy biting, body language, teeth, new puppy checklist)
- **More pages for Google:** owner profiles (`/u/name`), `/top`, `/challenge`, a guide for every breed (`data/breeds.php`), new guides (Christmas dangers, new puppy checklist), all in the sitemap
- **IndexNow:** new photos are sent to Bing (and DuckDuckGo, Yahoo…) as soon as they're posted (`api/indexnow.php`, key file in the site root)

## Put it live on Hostinger

You need a Hostinger **web hosting** plan (Premium, Business or similar) with dogpic.net added to it. About 30 minutes. The menu names below are from hPanel, Hostinger's control panel.

### 1. Domain and HTTPS
1. If dogpic.net was bought somewhere else, change its nameservers to the ones hPanel shows under **Domains**, then wait for it to connect (can take a few hours).
2. **Security → SSL:** install the free SSL certificate for dogpic.net. (The site sends visitors to `https://` by itself.)
3. **Advanced → PHP Configuration:** pick PHP **8.1 or newer**.

### 2. Put the files on the server (auto-updates from GitHub)
1. **Files → File Manager → public_html:** delete the default files (such as `default.php`). The folder must be empty.
2. **Advanced → Git:** add a repository:
   - Repository: `https://github.com/MrGlazy/dogpic.git`
   - Branch: `main`
   - Directory: leave empty (installs into `public_html`)
3. Click **Deploy**. Then turn on **Auto deployment** and add the webhook URL it shows to GitHub (repo **Settings → Webhooks → Add webhook**, paste the URL, keep the defaults). From now on, every change merged into `main` goes live by itself.

### 3. Database
**Databases → Management:** create a new MySQL database and user. Write down the **database name**, **username** and **password**. You don't need to create any tables: DogPic creates them itself the first time it runs.

### 4. Email account for verification codes
**Emails:** create a mailbox such as `contact@dogpic.net` and write down its password. DogPic sends verification and password-reset codes from it, and the About, Privacy and Terms pages tell people to contact you there.

### 5. Settings: open the setup page
Open **https://dogpic.net/setup.php** and fill in:
- the database name, user and password from step 3
- the mailbox address and password from step 4
- your own email (you'll be the admin)

Click **Test and save**. The page checks the database, sends you a test email, creates the tables and saves `api/config.php` on your server. Then it locks itself for good.

`config.php` stays only on your server. It's never uploaded to GitHub, and the server refuses to show it to visitors. To change a setting later, edit `api/config.php` in File Manager (`api/config.sample.php` explains each one).

### 6. Check it works
1. Open `https://dogpic.net/api/index.php?r=ping`. You should see `{"ok":true}`.
2. Open `https://dogpic.net`, tap **Log in**, enter your email and type in the code you get.
3. Post a photo. On your profile you'll see a **🛡️ Admin** button.
4. Send a test login to [mail-tester.com](https://www.mail-tester.com) to check your emails won't land in spam. If the score is low, check that **Emails → DNS settings** shows SPF, DKIM and DMARC as set up. Hostinger sets them automatically when the domain uses its nameservers.

### If something doesn't work
| What you see | What to do |
|---|---|
| "DogPic is not set up yet: api/config.php is missing" | Do step 5 (open `/setup.php`). |
| "We couldn't reach the database" | Check the database name, user and password in `config.php`. |
| "We couldn't send the email" | Check the mailbox address and password in `config.php`. If port 465 is blocked, try `'smtp_port' => 587, 'smtp_secure' => 'tls'`. |
| Photos won't upload | **File Manager:** make sure the `uploads` folder exists and its permissions are `755`. |

Error details go to the PHP error log (**Advanced → PHP Configuration**, or the `error_log` file inside `public_html/api`).

## Moderation
- On any post, people can tap **⋯ → Report**. Once 3 different people report a post, it's hidden automatically (change this with `auto_hide_reports` in `config.php`).
- Open **your profile → 🛡️ Admin** to see reported and hidden posts. From there: **Approve** (show it again), **Hide**, **Delete post**, or **Ban user** (logs them out, blocks them, and deletes all their posts).
- To add more admins, add their emails to `admin_emails`.

## Ads (Google AdSense)
1. Apply at [adsense.google.com](https://adsense.google.com) once the site has real posts. Google rejects empty sites.
2. Once approved:
   - put your publisher id (`ca-pub-…`) into `adsenseClient` in `js/config.js`
   - create three **Display** ad units and put their slot ids into `adSlots`
   - replace the contents of `ads.txt` with the line AdSense gives you
3. In AdSense, go to **Privacy & messaging** and turn on the GDPR consent message (free). Google requires it for visitors in Europe and the UK.

## If an update doesn't show up
Hostinger normally copies each change from GitHub within a minute. If the site still looks old:
1. hPanel → **Websites → dogpic.net → Advanced → GIT** → press **Deploy** and open the deployment log.
2. If the log says a file "would be overwritten", delete only that file in **File Manager → public_html** (never `api/config.php` or `uploads/`) and press **Deploy** again.

## Backups
Hostinger makes automatic backups (**Files → Backups**). Photos live in `public_html/uploads`, and everything else is in the database. Download a copy of both now and then.

## Try it without a server
Set `backend: "demo"` in `js/config.js`, then run `python3 -m http.server 8000` and open http://localhost:8000. Everything works, but posts stay in your own browser. Set it back to `"api"` before going live.

## Files
```
index.html                 the app shell
food.php, food/foods.php   /can-dogs-eat pages and their answers
pages.php                  /u/<name>, /top and /challenge pages
shop.php                   /shop: dog gear ideas with Amazon affiliate links
api/extras.php             Plus (Stripe), contests, follows, money settings
js/extras.js               Plus, contests and poster pages
js/vendor/qrcode.js        QR code generator (MIT, by Kazuhiko Arase)
index.php                  serves the homepage with the newest dogs already in the page (for Google)
thumb.php                  makes 400/800 px copies of photos in uploads/t/ the first time they're needed
guides/                    original dog-photo articles
css/styles.css             all styles
js/config.js               front-end settings (AdSense, demo/live)
js/app.js                  pages and interactions
js/store-api.js            talks to the PHP API
js/store-local.js          demo mode (browser storage)
js/badges.js, challenge.js badge rules and the 30 daily challenge themes
js/ads.js                  ad slots and house promos
api/index.php              the API: login, posts, likes, comments, profiles, moderation
api/lib.php                database, security, photo processing and email sending
api/schema.sql             database tables (created automatically)
api/config.sample.php      template for api/config.php (your passwords)
share.php                  link previews for shared posts
setup.php                  one-time setup page (locks itself once done)
uploads/                   photos people post (kept on the server, not in GitHub)
about/privacy/terms.html   pages AdSense requires
contact.html               contact form (sends to the site's mailbox)
docs/GROWTH.md             how to get daily users without paying for ads
```
