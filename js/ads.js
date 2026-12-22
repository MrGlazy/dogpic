// js/ads.js
// Google AdSense slots. Until AdSense is set up in config.js, each slot shows a
// "house promo" for DogPic itself, which pushes the daily habits instead.
import { CONFIG } from "./config.js?v=20";
import { esc } from "./utils.js?v=20";

let loaded = false;
let adFree = false;

// DogPic Plus supporters see no ads. Remembered in this browser so the next visit
// can pause AdSense before it loads (see the small script in index.html).
export function setAdFree(on) {
  adFree = !!on;
  try { on ? localStorage.setItem("dp_plus", "1") : localStorage.removeItem("dp_plus"); } catch { /* private mode */ }
  if (adFree) document.querySelectorAll(".ad-box:not(.house)").forEach(b => b.remove());
}
export function initAds() {
  if (loaded || !CONFIG.adsenseClient) return;
  loaded = true;
  // index.html already loads the AdSense script in <head>; don't load it twice.
  if (document.querySelector('script[src*="pagead2.googlesyndication.com"]')) return;
  const s = document.createElement("script");
  s.async = true;
  s.crossOrigin = "anonymous";
  s.src = `https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=${encodeURIComponent(CONFIG.adsenseClient)}`;
  document.head.append(s);
}

const HOUSE = [
  { icon: "🎯", title: "Today's photo challenge", text: "A new theme every day. Can your pup win?", href: "#/challenge", cta: "See the challenge" },
  { icon: "📲", title: "Put DogPic on your home screen", text: "Open the browser menu and pick “Add to Home Screen”. Daily dogs, one tap away.", href: "#/", cta: "Keep scrolling" },
  { icon: "🏅", title: "Collect every badge", text: "Post, get likes and keep your streak alive to unlock badges.", href: "#/new", cta: "Share a pic" },
  { icon: "🏆", title: "This week's top dogs", text: "See which pups everyone's loving right now.", href: "#/top", cta: "See the top dogs" },
];
let houseIndex = Math.floor(Math.random() * HOUSE.length);

export function adSlot(kind) {
  const box = document.createElement("div");
  box.className = `ad-box ad-${kind}`;
  if (adFree) { box.hidden = true; return box; }
  const slot = CONFIG.adSlots?.[kind];
  if (CONFIG.adsenseClient && slot) {
    box.innerHTML = `<span class="ad-label">Advertisement</span>
      <ins class="adsbygoogle" style="display:block" data-ad-client="${esc(CONFIG.adsenseClient)}"
        data-ad-slot="${esc(slot)}" data-ad-format="auto" data-full-width-responsive="true"></ins>`;
    // AdSense needs the <ins> in the page before push(), so wait a frame.
    requestAnimationFrame(() => {
      try { (window.adsbygoogle = window.adsbygoogle || []).push({}); } catch { /* blocked by an ad blocker */ }
    });
  } else {
    const h = HOUSE[houseIndex++ % HOUSE.length];
    box.classList.add("house");
    box.innerHTML = `<span class="house-icon" aria-hidden="true">${h.icon}</span>
      <div><strong>${esc(h.title)}</strong><p>${esc(h.text)}</p><a class="btn small" href="${h.href}">${esc(h.cta)}</a></div>`;
  }
  return box;
}
