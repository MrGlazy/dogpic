// js/config.js
// Front-end settings. Server passwords go in api/config.php instead (see README.md).

export const CONFIG = {
  siteName: "DogPic",
  siteUrl: "https://dogpic.net", // used for share links

  // "api"  = the real site: accounts, posts and photos are stored on your Hostinger server.
  // "demo" = try the site with no server: posts stay in your own browser only.
  backend: "api",
  apiUrl: "api/index.php",

  // Google AdSense. Slots left empty show DogPic promos; Auto ads (turned on in AdSense) still work.
  // adsenseClient looks like "ca-pub-1234567890123456".
  // Each slot id comes from AdSense → Ads → By ad unit → Display ads.
  adsenseClient: "ca-pub-9238066736593356",
  adSlots: {
    feed: "8098512986",    // shown after every 6th post in the feed
    sidebar: "8098512986", // desktop sidebar
    post: "8098512986",    // under a single post
  },

  // Feed: an ad (or a house promo) after every N posts.
  adEvery: 6,
};
