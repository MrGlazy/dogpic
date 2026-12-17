// js/config.js
// The only file you need to edit to take DogPic live. See README.md ("Go live").
//
// Leave supabaseUrl / supabaseAnonKey empty to run in DEMO MODE: everything works,
// but posts are stored only in the visitor's own browser.

export const CONFIG = {
  siteName: "DogPic",
  siteUrl: "https://dogpic.net", // used for share links

  // Supabase (free tier is plenty to start). Project Settings → API.
  // The anon key is meant to be public; security comes from the rules in supabase/schema.sql.
  supabaseUrl: "",
  supabaseAnonKey: "",

  // Google AdSense. Leave empty until your site is approved.
  // adsenseClient looks like "ca-pub-1234567890123456".
  // Each slot id comes from AdSense → Ads → By ad unit → Display ads.
  adsenseClient: "",
  adSlots: {
    feed: "",    // shown after every 6th post in the feed
    sidebar: "", // desktop sidebar
    post: "",    // under a single post
  },

  // Feed: an ad (or a house promo) after every N posts.
  adEvery: 6,
};
