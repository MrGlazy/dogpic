# DogPic · [dogpic.net](https://dogpic.net)

Share your dog with the world. DogPic is a free social site for dog photos: post your pup, like and comment, filter by breed, collect badges, and enter the daily photo challenge.

## Features

- **Feed** with infinite scroll, sorted by *New*, *Top this week* or *All-time*
- **Breed filters** (popular-breed chips and a full breed list) and **search**
- **Likes** (one per person), **comments**, **share** button (native share on phones, copy link elsewhere)
- **Profiles** with stats and **13 badges** that show progress bars until unlocked
- **Daily photo challenge**: a new theme every day (UTC), with yesterday's winner crowned
- **Dog of the Day**: yesterday's most-liked photo, shown in the sidebar
- **Visit streak** 🔥 in the header, which rewards people for coming back daily
- **Top dogs** leaderboard: top pups, most-loved breeds and top dog parents this week
- **Report** button and server-side rules for moderation
- **Ad slots** (Google AdSense) in the feed, the sidebar and under posts. Until AdSense is set up, they show promos for DogPic's own features.
- Works on phones (bottom tab bar, add to home screen), and photos are shrunk before upload to save data and storage

No framework and no build step: plain HTML, CSS and JavaScript modules.

## Try it locally

```bash
python3 -m http.server 8000
```

Then open http://localhost:8000. With no backend configured, the site runs in **demo mode**: everything works, but posts live only in your own browser.

## Go live

Everything below has a free tier that's plenty to start.

### 1. Database, logins and photo storage (Supabase)

1. Create a project at [supabase.com](https://supabase.com).
2. Open **SQL Editor → New query**, paste all of [`supabase/schema.sql`](supabase/schema.sql), then click **Run**.
3. Under **Authentication → URL Configuration**, set **Site URL** to `https://dogpic.net`. Add `http://localhost:8000` to **Redirect URLs** if you want to test locally.
4. Under **Project Settings → API**, copy the **Project URL** and the **anon public** key into `js/config.js`:
   ```js
   supabaseUrl: "https://xxxx.supabase.co",
   supabaseAnonKey: "eyJ...",
   ```
   The anon key is designed to be public. The security rules in `schema.sql` decide what each user can do.
5. (Recommended) Supabase's built-in email sender is limited to a few emails an hour. Under **Authentication → SMTP Settings**, plug in a free sender such as [Resend](https://resend.com) or Brevo before you launch.

People log in with a magic link sent to their email (no passwords), then pick a username.

### 2. Hosting on dogpic.net (free)

**GitHub Pages:** go to the repo's **Settings → Pages**, choose *Deploy from a branch*, pick `main` and `/ (root)`. The `CNAME` file already says `dogpic.net`. At your domain registrar, add the DNS records GitHub lists (four `A` records for the bare domain, plus a `CNAME` for `www` pointing to `<your-username>.github.io`), then tick **Enforce HTTPS**.

**Cloudflare Pages** works too (connect the repo, no build command, output directory `/`). Cloudflare can also give you a free `hello@dogpic.net` inbox forward via *Email Routing*. The About, Privacy and Terms pages use that address.

### 3. Ads (Google AdSense)

1. Apply at [adsense.google.com](https://adsense.google.com) once the site is live with real posts. Google rejects empty sites, so get some activity first.
2. Once approved:
   - paste your publisher id (`ca-pub-…`) into `adsenseClient` in `js/config.js`
   - create three **Display** ad units and paste their slot ids into `adSlots`
   - replace the contents of `ads.txt` with the line AdSense gives you
3. In AdSense, go to **Privacy & messaging** and turn on the GDPR consent message (free). Google requires it for visitors in Europe and the UK.

How often feed ads appear is set by `adEvery` in `js/config.js` (default: after every 6 posts). Don't go much denser than that, or people will leave.

### Moderation

Reports land in the `reports` table (Supabase → Table Editor). To remove a post, delete its row from `posts`; its likes, comments and reports go with it.

## Files

```
index.html              the app shell
css/styles.css          all styles
js/app.js               pages and interactions
js/config.js            ← your settings (Supabase, AdSense)
js/store-supabase.js    live backend
js/store-local.js       demo backend (browser storage)
js/badges.js            badge rules
js/challenge.js         the 30 daily challenge themes
js/ads.js               ad slots and house promos
supabase/schema.sql     database tables and security rules
about/privacy/terms.html  pages AdSense requires
docs/GROWTH.md          how to get daily users without paying for ads
```

## Growing the site

See [docs/GROWTH.md](docs/GROWTH.md).
