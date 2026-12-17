# Growing DogPic without paying for ads

The goal: people who open DogPic **every day**, and who bring their friends. Paid ads are the expensive way to get there. Dog photos are among the most shared content on the internet, which gives you a free way instead.

## What's already built in to bring people back

| Feature | Why it works |
|---|---|
| **Daily photo challenge** (new theme at midnight UTC) | Gives a reason to post *today*, not "someday". |
| **Dog of the Day** (yesterday's most-liked post) | People come back to see if they won, and ask friends to like their post. |
| **Visit streak** 🔥 in the header | Breaking a streak feels bad, so people check in daily. |
| **Badges with progress bars** | "4 / 7 days" nudges people to finish the set. |
| **Share button** on every post and profile | Each share is a free ad for DogPic, pointing at someone's own dog. |
| **Weekly leaderboard** | Competition, plus a fresh reason to visit every week. |

## The plan

### Weeks 1–2: don't launch empty
An empty social site looks dead, and nobody posts on a dead site.
1. Post 30–50 great photos yourself: your dog, friends' dogs, family dogs (with permission). Spread them across several breeds.
2. Personally invite 20 dog owners you know. Ask each one to post **one** photo and enter the challenge.
3. Then apply for AdSense. Google approves sites with real content much more readily.

### Weeks 2–8: go where dog people already are (free)
- **Instagram and TikTok:** make an account named @dogpic. Every day, post the **Dog of the Day** with "Dog of the Day from dogpic.net. Post yours for tomorrow's crown 👑". Always tag the owner; they'll repost it to *their* followers. This is your #1 channel.
- **Reddit:** be a real member of r/dogpictures, r/rarepuppers, r/aww and the breed subreddits (r/corgi, r/goldenretrievers and so on). Share your own dog photos, and only occasionally mention DogPic when it fits. Read each subreddit's self-promotion rules first.
- **Facebook groups:** breed groups and local dog-owner groups. Offer the group a weekly "group challenge" on DogPic.
- **Local:** dog parks, vets, groomers, pet shops and dog-walkers. A small printed card with a QR code saying "Is your dog the cutest in town? Prove it on dogpic.net" costs a few dollars for hundreds.
- **Partner with small dog accounts** (1k–20k followers): offer to feature their dog as Dog of the Day. They share it, and their followers come over.

### Ongoing: free traffic from Google (SEO)
- Breed pages (`dogpic.net/#/breed/Corgi`) are the seed. A good next step is giving each breed a real, crawlable page with a short write-up ("Corgi pictures: 1,240 photos from real owners") so Google can send searches like "corgi pictures" to you.
- Write a few simple guides that dog owners search for: "how to take a good photo of your dog", "best dog photo ideas". Link them to the daily challenge.
- Submit `sitemap.xml` in [Google Search Console](https://search.google.com/search-console) (free).

## Making money from ads, honestly
- AdSense pays per view and per click, so traffic is everything. Expect very little until you have a few thousand daily visitors. Build the habit first, then optimize ads.
- Keep ads at roughly one per 6 posts. A spammy feed kills the daily habit, and that habit is the whole business.
- Later, better money options than banner ads:
  - **Pet brand sponsorships:** "Today's challenge is sponsored by [treat brand]", with a prize. This pays far more than AdSense and doesn't annoy anyone.
  - **Affiliate links** for dog products in guides (Amazon Associates, Chewy).
  - **DogPic merch / prints:** turn a dog's photo into a mug or a print.

## What to build next (in order)
1. **Notifications:** "Your dog got 10 likes" and "You're winning today's challenge". This is the strongest daily-return feature missing today. Start with email; add web push later.
2. **Crawlable breed pages** for Google. Shared posts already get proper link previews through `share.php`; the same PHP trick can give each breed a real page ("Corgi pictures: 1,240 photos from real owners").
3. **Follow** other users, with a "Following" feed.
4. **Dog profiles:** several dogs per person, each with their own name, breed and birthday ("Happy birthday Maple!" posts).
5. **Email digests:** a weekly "your dog's week on DogPic" email, using the mail setup that already sends verification codes.

## Numbers to watch each week
- **Daily active users**, and the share of them who **also came yesterday** (aim for 20%+)
- **Posts per day** and **challenge entries per day**
- **Shares per post**
- Where new visitors come from: add free analytics such as Cloudflare Web Analytics or Plausible's free trial, both of which are cookie-free
