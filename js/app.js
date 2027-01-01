// js/app.js
// DogPic single-page app. Routes live in the URL hash: #/, #/p/12, #/u/name, #/breed/Corgi …
import { CONFIG } from "./config.js?v=26";
import { createStore } from "./store.js?v=26";
import { BREEDS, POPULAR_BREEDS } from "./breeds.js?v=26";
import { $, esc, timeAgo, avatar, sized, toast, resizeImage, checkIn, dayKey, utcDayStart, copyText } from "./utils.js?v=26";
import { todayChallenge, challengeFor } from "./challenge.js?v=26";
import { computeBadges } from "./badges.js?v=26";
import { adSlot, initAds, setAdFree } from "./ads.js?v=26";

const PAGE_SIZE = 12;
const view = $("#view");
const enc = encodeURIComponent;
// The admin page lives at its own address (/adminaccess/1); everything else is on the home page.
const ADMIN_PATH = "/adminaccess/1";
const onAdminPath = () => location.pathname.replace(/\/$/, "") === ADMIN_PATH;
const go = path => {
  if (location.pathname !== "/") location.href = "/#/" + path;
  else location.hash = "#/" + path;
};
const loading = `<div class="loading" role="status"><span class="spinner"></span>Fetching pups…</div>`;
// Live posts share their own page (/dog/12): Google can index it, and Facebook, WhatsApp, etc. show the photo in the preview.
const postUrl = id => store?.mode === "live" ? `${CONFIG.siteUrl}/dog/${enc(id)}` : `${CONFIG.siteUrl}/#/p/${enc(id)}`;
// Shown in place of any photo that fails to load.
const BROKEN_IMG = "data:image/svg+xml," + encodeURIComponent(
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#ffe8dc"/>` +
  `<g fill="#f6b796"><ellipse cx="50" cy="60" rx="12" ry="9.5"/><ellipse cx="35" cy="47" rx="5" ry="6.5"/>` +
  `<ellipse cx="44" cy="38" rx="5" ry="6.5"/><ellipse cx="56" cy="38" rx="5" ry="6.5"/><ellipse cx="65" cy="47" rx="5" ry="6.5"/></g></svg>`);
const DEFAULT_TITLE = "DogPic · Share your dog with the world";

let store;
let me = null;
let renderId = 0; // bumps on each page render so slow, outdated loads don't overwrite the page
let feedState = null;
let feedObserver = null;

boot();

async function boot() {
  // Broken image → friendly placeholder instead of a broken icon.
  document.addEventListener("error", e => {
    const img = e.target;
    if (img.tagName === "IMG" && img.src !== BROKEN_IMG) img.src = BROKEN_IMG;
  }, true);
  initAds();
  try {
    store = await createStore();
    await store.init();
    me = await store.getSession();
    setAdFree(me?.plus);
    lastUnreadCheck = Date.now(); // the session already told us the unread count
  } catch (e) {
    console.error(e);
    view.innerHTML = errorBox(e.message && !/fetch|network/i.test(e.message)
      ? e.message : "We couldn't connect to DogPic. Please refresh in a moment.");
    return;
  }
  if (store.mode === "demo") $("#demoBanner").hidden = false;
  const visits = checkIn();
  $("#streakPill").textContent = `🔥 ${visits.streak}`;
  $("#streakPill").title = `${visits.streak}-day visit streak (best ${visits.best}). Come back tomorrow!`;
  renderUserSlot();
  $("#searchForm").addEventListener("submit", e => {
    e.preventDefault();
    const q = $("#searchInput").value.trim();
    go(q ? "search/" + enc(q) : "");
  });
  renderSidebar();
  setInterval(refreshUnread, 60000);
  document.addEventListener("visibilitychange", () => refreshUnread());
  window.addEventListener("hashchange", route);
  route();
}

async function route() {
  const [path, query = ""] = location.hash.replace(/^#\/?/, "").split("?");
  const [page = "", arg = ""] = path.split("/").map(s => {
    try { return decodeURIComponent(s); } catch { return s; }
  });
  feedObserver?.disconnect();
  window.scrollTo(0, 0);
  document.title = DEFAULT_TITLE;
  setActiveNav(page);
  if (me?.needsUsername && page !== "login") return go("login");
  if (onAdminPath()) {
    try { return await renderAdmin(); }
    catch (e) { console.error(e); view.innerHTML = errorBox(e.message || "Something went wrong."); return; }
    finally { trackView(); }
  }
  document.body.classList.toggle("auth-page", ["login", "signup", "forgot"].includes(page));
  try {
    switch (page) {
      case "breed": return await renderFeed({ breed: arg });
      case "search": return await renderFeed({ q: arg });
      case "p": return await renderPost(arg);
      case "u": return await renderProfile(arg);
      case "new": return renderUpload(arg, new URLSearchParams(query).get("dog") || "");
      case "challenge": return await renderChallenge();
      case "top": return await renderLeaderboard();
      case "login": return renderLogin();
      case "signup": return renderSignup();
      case "forgot": return renderForgot();
      case "admin": location.href = ADMIN_PATH; return;
      case "settings": return await renderSettings();
      case "notifications": return await renderNotifications();
      case "plus": return await extrasPage("renderPlusPage", new URLSearchParams(query));
      case "contests": return await extrasPage("renderContestsPage");
      case "contest": return await extrasPage("renderContestPage", arg);
      case "poster": return await extrasPage("renderPosterPage", arg);
      case "invite": return store.listInvites ? await extrasPage("renderInvitePage") : await renderFeed({});
      case "d": return store.getDog ? await extrasPage("renderDogPage", arg) : await renderFeed({});
      default: return await renderFeed({});
    }
  } catch (e) {
    console.error(e);
    view.innerHTML = errorBox(e.message || "Something went wrong.");
  } finally {
    trackView();
    syncSideAd();
    if (page !== "notifications") refreshUnread();
  }
}

// The app changes screens without loading a new page, so tell Google Analytics about each one.
// (The first screen is counted by the Google tag itself when the page loads.)
let firstView = true;
function trackView() {
  if (firstView) { firstView = false; return; }
  const path = "/" + location.hash.replace(/^#\/?/, "");
  window.dataLayer?.push({ event: "page_view_spa", page_path: path, page_location: location.origin + path, page_title: document.title });
  window.dpTrack?.("/#" + path);
}

function setActiveNav(page) {
  const key = { "": "feed", breed: "feed", search: "feed", new: "new", challenge: "challenge", contests: "challenge", contest: "challenge", top: "top", login: "me", signup: "me", forgot: "me", u: "me", settings: "me", notifications: "me", plus: "me" }[page];
  document.querySelectorAll("[data-nav]").forEach(a => {
    if (a.dataset.nav === key) a.setAttribute("aria-current", "page");
    else a.removeAttribute("aria-current");
  });
}

function renderUserSlot() {
  const slot = $("#userSlot");
  if (me?.username) {
    slot.innerHTML = (store.listNotifications ? `<a class="bell" href="#/notifications" aria-label="Notifications" title="Notifications">🔔<span id="bellCount" class="bell-count" hidden></span></a>` : "")
      + `<a class="me-link" href="#/u/${enc(me.username)}" title="Your profile">${avatar(me.username, 34, me.avatar)}</a>`;
    showUnread(store.unread || 0);
    $("#navMe").href = `#/u/${enc(me.username)}`;
  } else {
    slot.innerHTML = `<a class="btn ghost" href="#/login">Log in</a><a class="btn primary signup-btn" href="#/signup">Sign up</a>`;
    $("#navMe").href = "#/login";
  }
}

// ---------- 🔔 Notifications badge ----------
function showUnread(n) {
  const b = $("#bellCount");
  if (!b) return;
  b.hidden = !n;
  b.textContent = n > 99 ? "99+" : String(n);
  b.closest(".bell").setAttribute("aria-label", n ? `Notifications (${n} new)` : "Notifications");
}

let lastUnreadCheck = 0;
async function refreshUnread(force = false) {
  if (!me?.username || !store?.unreadCount || document.visibilityState !== "visible") return;
  if (!force && Date.now() - lastUnreadCheck < 45000) return;
  lastUnreadCheck = Date.now();
  try { showUnread(await store.unreadCount()); } catch { /* offline: try again later */ }
}

// AdSense rule: no ads on screens without real content (log in, settings, admin…).
// The sidebar ad is only added on pages that show dogs, and removed elsewhere.
const AD_PAGES = new Set(["", "breed", "search", "p", "u", "challenge", "top", "contests", "contest"]);
function syncSideAd() {
  const box = $("#sideAd");
  if (!box) return;
  const page = location.hash.replace(/^#\/?/, "").split("/")[0];
  const wanted = !onAdminPath() && AD_PAGES.has(page);
  if (wanted && !box.firstChild) box.append(adSlot("sidebar"));
  if (!wanted && box.firstChild) box.replaceChildren();
}

function needLogin() {
  sessionStorage.setItem("dp_after", location.hash || "#/");
  toast("Log in or create a free account first 🐶");
  go("login");
}

function errorBox(msg) {
  return `<section class="card center"><p class="big-emoji">🐕</p><p>${esc(msg)}</p><a class="btn" href="#/">Back to the feed</a></section>`;
}

// ---------- Dialog ----------
function ask({ title, html = "", actions }) {
  const d = $("#dlg");
  d.innerHTML = `<form method="dialog" class="dlg"><h2>${esc(title)}</h2>${html}
    <div class="dlg-actions">${actions.map(a =>
      `<button value="${esc(a.value)}" class="btn ${a.kind || ""}">${esc(a.label)}</button>`).join("")}</div></form>`;
  d.returnValue = "";
  d.showModal();
  return new Promise(resolve => d.addEventListener("close", () =>
    resolve({ value: d.returnValue, form: d.querySelector("form") }), { once: true }));
}

// ---------- Sidebar (desktop) ----------
async function renderSidebar() {
  const side = $("#sidebar");
  const c = todayChallenge();
  side.innerHTML = `
    <section class="card side-card">
      <h2>🏅 Dog of the Day</h2>
      <div id="dotd">${loading}</div>
    </section>
    <section class="card side-card challenge-card">
      <h2>🎯 Today's challenge</h2>
      <p class="challenge-theme">${c.emoji} ${esc(c.theme)}</p>
      <p class="muted">${esc(c.hint)} The most-liked entry is crowned tomorrow.</p>
      <a class="btn primary block" href="#/new">Enter the challenge</a>
    </section>
    <div id="sideContest"></div>
    <a class="card side-card food-card" href="/can-dogs-eat">
      <h2>🍽️ Can dogs eat it?</h2>
      <p class="muted">Chocolate, cheese, bananas, grapes… Quick answers for 70 foods.</p>
      <span class="go">Check a food →</span>
    </a>
    <section class="card side-card tools-card">
      <h2>🧰 Free dog tools</h2>
      <p><a href="/dog-age-calculator">🎂 How old is my dog in human years?</a></p>
      <p><a href="/dog-names">🏷️ Hundreds of dog name ideas</a></p>
    </section>
    <section class="card side-card support-card">
      <h2>💛 Support DogPic</h2>
      <p class="muted">DogPic is free. The best way to help: invite a friend with a dog! Supporters get a ⭐, no ads and a golden profile.</p>
      ${me?.username && store.listInvites ? `<a class="btn primary block" href="#/invite">🤝 Invite friends</a>` : ""}
      <a class="btn block" href="#/plus">⭐ DogPic Plus</a>
      ${store.money?.donateUrl ? `<a class="btn ghost block" href="${esc(store.money.donateUrl)}" target="_blank" rel="noopener">🦴 Buy us a treat</a>` : ""}
    </section>
    <div id="sideAd"></div>
    <footer class="side-foot">
      <a href="/breeds">Breeds</a> · <a href="/guides/">Guides</a> · <a href="/shop">Shop</a> · <a href="/can-dogs-eat">Can dogs eat…?</a> · <a href="/dog-names">Dog names</a> · <a href="/dog-age-calculator">Dog age calculator</a> · <a href="about.html">About</a> · <a href="contact.html">Contact</a> · <a href="privacy.html">Privacy</a> · <a href="terms.html">Terms</a>
      <p>© ${new Date().getFullYear()} DogPic.net</p>
    </footer>`;
  syncSideAd();
  if (store.listContests) {
    import("./extras.js?v=26").then(m => m.contestStrip(store)).then(html => { const box = $("#sideContest"); if (box) box.innerHTML = html; }).catch(() => {});
  }
  try {
    const dog = await dogOfTheDay();
    $("#dotd").innerHTML = dog
      ? `<a href="#/p/${enc(dog.id)}" class="dotd">
          <img src="${esc(sized(dog.image, 400))}" alt="${esc(dog.dogName)}, a ${esc(dog.breed)}">
          <strong>${esc(dog.dogName)}</strong>
          <span class="muted">${esc(dog.breed)} · ❤️ ${dog.likes} · @${esc(dog.username)}</span></a>`
      : `<p class="muted">No pups yet. Yours could be the first!</p>`;
  } catch {
    $("#dotd").innerHTML = `<p class="muted">Couldn't load right now.</p>`;
  }
}

// Yesterday's most-liked post; falls back to this week's, then all-time.
async function dogOfTheDay() {
  if (store.dogOfDay) return await store.dogOfDay(); // one request instead of up to three
  const [y] = await store.listPosts({ sort: "top", since: utcDayStart(-1), until: utcDayStart(0), limit: 1 });
  if (y) return y;
  const [w] = await store.listPosts({ sort: "top", since: utcDayStart(-7), limit: 1 });
  if (w) return w;
  const [any] = await store.listPosts({ sort: "top", limit: 1 });
  return any;
}

// The site's own account gets a small "Official" label.
const officialTag = name => name === "dogpic" ? ` <span class="official" title="DogPic's official account">✓ Official</span>` : "";
// DogPic Plus supporters get a ⭐ next to their name.
const plusTag = on => on ? ` <a class="plus-tag" href="#/plus" title="DogPic Plus supporter">⭐</a>` : "";

// ---------- Post card ----------
function postCard(p, liked, { big = false, first = false } = {}) {
  const a = document.createElement("article");
  a.className = "card post" + (big ? " big" : "");
  const srcset = sized(p.image, 800) !== p.image
    ? ` srcset="${esc(sized(p.image, 400))} 400w, ${esc(sized(p.image, 800))} 800w, ${esc(p.image)} 1600w" sizes="(max-width: 720px) 100vw, 640px"` : "";
  const img = `<img src="${esc(sized(p.image, 800))}"${srcset} alt="${esc(p.dogName)}, a ${esc(p.breed)}"${first || big ? ` fetchpriority="high"` : ` loading="lazy"`}>`;
  const ch = p.challengeDate ? challengeFor(p.challengeDate) : null;
  a.innerHTML = `
    <header class="post-head">
      <a class="user" href="#/u/${enc(p.username)}">${avatar(p.username, 32, p.avatar)}<span>${esc(p.username)}</span>${officialTag(p.username)}</a>${plusTag(p.plus)}
      <time datetime="${esc(p.createdAt)}">${timeAgo(p.createdAt)}</time>
      <button class="icon-btn more-btn" aria-label="More options for this post">⋯</button>
    </header>
    ${big ? `<div class="post-img" title="Double-tap to like">${img}</div>` : `<a class="post-img" href="#/p/${enc(p.id)}">${img}</a>`}
    <div class="post-actions">
      <button class="act like-btn${liked ? " on" : ""}" aria-pressed="${liked}" aria-label="Like">
        <span class="heart">${liked ? "❤️" : "🤍"}</span><span class="n">${p.likes}</span></button>
      <a class="act" href="#/p/${enc(p.id)}" aria-label="Comments">💬 <span class="c-n">${p.comments}</span></a>
      <button class="act share-btn" aria-label="Share">📤 Share</button>
    </div>
    <div class="post-body">
      <${big ? "h1" : "p"} class="post-title">${p.dogId ? `<a class="dog-link" href="#/d/${enc(p.dogId)}"><strong>${esc(p.dogName)}</strong></a>` : `<strong>${esc(p.dogName)}</strong>`}
        <a class="tag" href="#/breed/${enc(p.breed)}">${esc(p.breed)}</a>
        ${ch ? `<a class="tag challenge-tag" href="#/challenge" title="Challenge entry">${ch.emoji} ${esc(ch.theme)}</a>` : ""}
        ${p.contestId ? `<a class="tag challenge-tag" href="#/contest/${enc(p.contestId)}" title="Contest entry">🏆 ${esc(p.contestTitle || "Contest")}</a>` : ""}</${big ? "h1" : "p"}>
      ${p.caption ? `<p class="caption">${esc(p.caption)}</p>` : ""}
    </div>`;
  const likeBtn = a.querySelector(".like-btn");
  likeBtn.onclick = () => toggleLike(likeBtn, p);
  if (big) a.querySelector(".post-img").ondblclick = () => { if (!likeBtn.classList.contains("on")) toggleLike(likeBtn, p); };
  a.querySelector(".share-btn").onclick = () => share(p);
  a.querySelector(".more-btn").onclick = () => postMenu(p, a);
  return a;
}

async function toggleLike(btn, p) {
  if (!me?.username) return needLogin();
  if (btn.dataset.busy) return;
  btn.dataset.busy = "1";
  const was = btn.classList.contains("on");
  const n = +btn.querySelector(".n").textContent;
  setLike(btn, !was, n + (was ? -1 : 1));
  try {
    await store.toggleLike(p.id, was);
  } catch (e) {
    setLike(btn, was, n);
    toast(e.message);
  } finally {
    delete btn.dataset.busy;
  }
}

function setLike(btn, on, n) {
  btn.classList.toggle("on", on);
  btn.setAttribute("aria-pressed", on);
  btn.querySelector(".heart").textContent = on ? "❤️" : "🤍";
  btn.querySelector(".n").textContent = Math.max(0, n);
  if (on) { btn.classList.remove("pop"); void btn.offsetWidth; btn.classList.add("pop"); }
}

// Share opens the "share picture" maker (story/post image) with a copy-link button.
async function share(p, heading) {
  try {
    const { openShareDialog } = await import("./sharecard.js?v=26");
    await openShareDialog(p, { url: postUrl(p.id), heading, ref: me?.username || "" });
  } catch {
    const url = postUrl(p.id);
    const text = `Meet ${p.dogName} the ${p.breed} on DogPic 🐶`;
    if (navigator.share) {
      try { await navigator.share({ title: text, text, url }); } catch { /* user cancelled */ }
    } else {
      await copyText(url);
    }
  }
}

async function postMenu(p, card) {
  const mine = me && me.id === p.userId;
  const actions = [{ label: "Copy link", value: "copy" }];
  actions.push(mine ? { label: "Delete post", value: "delete", kind: "danger" } : { label: "Report", value: "report", kind: "danger" });
  actions.push({ label: "Cancel", value: "" });
  const { value } = await ask({ title: `${p.dogName} the ${p.breed}`, actions });

  if (value === "copy") await copyText(me?.username ? `${postUrl(p.id)}?ref=${enc(me.username)}` : postUrl(p.id));

  if (value === "delete") {
    const r = await ask({
      title: "Delete this post?",
      html: `<p>This can't be undone.</p>`,
      actions: [{ label: "Delete", value: "yes", kind: "danger" }, { label: "Keep it", value: "" }],
    });
    if (r.value !== "yes") return;
    try {
      await store.deletePost(p);
      toast("Post deleted");
      if (location.hash.startsWith("#/p/")) go(""); else card.remove();
    } catch (e) { toast(e.message); }
  }

  if (value === "report") {
    if (!me?.username) return needLogin();
    const r = await ask({
      title: "Report this post",
      html: `<label>What's wrong?<select name="reason">
        <option>Not a dog</option><option>Animal cruelty</option><option>Spam or scam</option>
        <option>Offensive content</option><option>Stolen photo</option><option>Something else</option></select></label>`,
      actions: [{ label: "Send report", value: "send", kind: "danger" }, { label: "Cancel", value: "" }],
    });
    if (r.value !== "send") return;
    try {
      await store.report(p.id, r.form.elements.reason.value);
      toast("Thanks. We'll take a look.");
    } catch (e) { toast(e.message); }
  }
}

// "3 years old" / "5 months old" from a YYYY-MM-DD birthday.
function dogAge(birthday) {
  const b = new Date(birthday + "T00:00:00Z"), n = new Date();
  let m = (n.getUTCFullYear() - b.getUTCFullYear()) * 12 + n.getUTCMonth() - b.getUTCMonth() - (n.getUTCDate() < b.getUTCDate() ? 1 : 0);
  m = Math.max(0, m);
  return m >= 12 ? `${Math.floor(m / 12)} year${m < 24 ? "" : "s"} old` : `${m} month${m === 1 ? "" : "s"} old`;
}

function thumbGrid(posts) {
  return posts.map(p => `<a class="thumb" href="#/p/${enc(p.id)}">
    <img src="${esc(sized(p.image, 400))}" alt="${esc(p.dogName)}, a ${esc(p.breed)}" loading="lazy">
    <span>❤️ ${p.likes}</span></a>`).join("");
}

// ---------- Feed ----------
async function renderFeed({ breed = "", q = "" }) {
  const t = ++renderId;
  const canFollow = !!(me?.username && store.follow);
  let sort = sessionStorage.getItem("dp_sort") || "new";
  if (sort === "following" && (!canFollow || breed || q)) sort = "new";
  const c = todayChallenge();
  $("#searchInput").value = q;
  if (breed) document.title = `${breed} pictures · DogPic`;
  const title = breed ? `${breed} pics` : q ? `Results for “${q}”` : "Fresh dog pics";
  view.innerHTML = `
    <a class="card challenge-strip mobile-only" href="#/challenge">
      <span>${c.emoji} Today's challenge: <strong>${esc(c.theme)}</strong></span><span class="go">Enter →</span></a>
    ${!breed && !q ? `<div id="welcomeBox"></div>` : ""}
    <div id="contestStrip"></div>
    <div class="feed-head">
      <div class="feed-title"><h1>${esc(title)}</h1>
        ${store.randomPostId && !breed && !q ? `<button id="randomPup" class="btn small" title="Show me a random dog">🎲 Random pup</button>` : ""}</div>
      <div class="chips" aria-label="Filter by breed">
        <a class="chip${!breed ? " on" : ""}" href="#/">All dogs</a>
        ${POPULAR_BREEDS.map(b => `<a class="chip${b === breed ? " on" : ""}" href="#/breed/${enc(b)}">${esc(b)}</a>`).join("")}
        <select id="breedSelect" class="chip chip-select" aria-label="More breeds">
          <option value="">More breeds…</option>
          ${BREEDS.map(b => `<option${b === breed ? " selected" : ""}>${esc(b)}</option>`).join("")}
        </select>
      </div>
      <div class="tabs" role="tablist" aria-label="Sort">
        ${[["new", "🆕 New"], ...(canFollow && !breed && !q ? [["following", "👣 Following"]] : []), ["week", "🔥 Top this week"], ["all", "🏆 All-time"]].map(([k, l]) =>
          `<button role="tab" data-sort="${k}" aria-selected="${k === sort}">${l}</button>`).join("")}
      </div>
    </div>
    <div id="feed" class="feed"></div>
    <div id="feedMore" class="more"></div>`;
  $("#breedSelect").onchange = e => go(e.target.value ? "breed/" + enc(e.target.value) : "");
  if (!breed && !q) renderWelcome(t);
  $("#randomPup")?.addEventListener("click", async e => {
    e.currentTarget.disabled = true;
    try { const id = await store.randomPostId(); if (id) go("p/" + enc(id)); else toast("No pups yet!"); }
    catch (err) { toast(err.message); e.currentTarget.disabled = false; }
  });
  view.querySelectorAll("[data-sort]").forEach(b => {
    b.onclick = () => { sessionStorage.setItem("dp_sort", b.dataset.sort); feedObserver?.disconnect(); renderFeed({ breed, q }); };
  });
  feedState = { t, breed, q, sort, offset: 0, count: 0, done: false, loading: false };
  if (!breed && !q && store.listContests) {
    import("./extras.js?v=26").then(m => m.contestStrip(store)).then(html => {
      if (t === renderId && $("#contestStrip")) $("#contestStrip").innerHTML = html;
    }).catch(() => {});
  }
  feedObserver = new IntersectionObserver(es => { if (es.some(e => e.isIntersecting)) loadMore(); }, { rootMargin: "800px" });
  feedObserver.observe($("#feedMore"));
  await loadMore();
}

async function loadMore() {
  const s = feedState;
  if (!s || s.loading || s.done || s.t !== renderId) return;
  s.loading = true;
  $("#feedMore").innerHTML = loading;
  try {
    const posts = await store.listPosts({
      breed: s.breed, q: s.q,
      sort: s.sort === "new" || s.sort === "following" ? "new" : "top",
      following: s.sort === "following",
      since: s.sort === "week" ? utcDayStart(-7) : null,
      limit: PAGE_SIZE, offset: s.offset,
    });
    const liked = await store.likedSet(posts.map(p => p.id));
    if (s !== feedState || s.t !== renderId) return;
    const feed = $("#feed");
    for (const p of posts) {
      feed.append(postCard(p, liked.has(p.id), { first: s.count === 0 }));
      if (++s.count % CONFIG.adEvery === 0) feed.append(adSlot("feed"));
    }
    s.offset += posts.length;
    s.done = posts.length < PAGE_SIZE;
    if (!s.count) {
      feed.innerHTML = `<section class="card center empty">
        <p class="big-emoji">🐶</p>
        ${s.sort === "following"
          ? `<p>Follow other dog lovers to see their pups here. Tap a name on any photo, then <strong>Follow</strong>.</p>
             <a class="btn primary" href="#/top">Find dogs to follow</a>`
          : `<p>${s.q || s.breed ? "No pups match that yet." : "No pups here yet."} Be the first to share one!</p>
             <a class="btn primary" href="#/new">Share a dog pic</a>`}</section>`;
    }
    $("#feedMore").innerHTML = s.done && s.count > PAGE_SIZE ? `<p class="muted">You've seen every pup 🐾 Come back tomorrow for more!</p>` : "";
  } catch (e) {
    $("#feedMore").innerHTML = `<p class="muted">${esc(e.message)}</p>`;
    s.done = true;
  } finally {
    s.loading = false;
  }
  // Short page? Keep filling until the screen is full.
  if (!s.done && s === feedState) {
    requestAnimationFrame(() => {
      const r = $("#feedMore")?.getBoundingClientRect();
      if (r && r.top < innerHeight + 800) loadMore();
    });
  }
}

// ---------- Single post ----------
async function renderPost(id) {
  const t = ++renderId;
  view.innerHTML = loading;
  const p = await store.getPost(id);
  if (t !== renderId) return;
  if (!p) { view.innerHTML = errorBox("This pup has wandered off. The post doesn't exist anymore."); return; }
  const liked = (await store.likedSet([p.id])).has(p.id);
  if (t !== renderId) return;
  document.title = `${p.dogName} the ${p.breed} · DogPic`;
  view.innerHTML = `
    <a class="back" href="#/">← Back to the feed</a>
    <div id="postSlot"></div>
    <section class="card comments">
      <h2>Comments</h2>
      <ul id="commentList" class="comment-list">${loading}</ul>
      ${me?.username
        ? `<form id="commentForm" class="comment-form">
            <input name="body" maxlength="500" required autocomplete="off" aria-label="Write a comment"
              placeholder="Say something nice about ${esc(p.dogName)}…">
            <button class="btn primary">Send</button></form>`
        : `<p class="muted"><a href="#/login" id="loginToComment">Log in</a> or <a href="#/signup">sign up</a> to comment.</p>`}
    </section>
    <div id="postAd"></div>
    <section class="more-breed"><h2>More ${esc(p.breed)} pics</h2><div id="moreBreed" class="grid"></div></section>`;
  const card = postCard(p, liked, { big: true });
  $("#postSlot").append(card);
  $("#postAd").append(adSlot("post"));
  $("#loginToComment")?.addEventListener("click", () => sessionStorage.setItem("dp_after", location.hash));

  const form = $("#commentForm");
  if (form) form.onsubmit = async e => {
    e.preventDefault();
    const btn = form.querySelector("button");
    btn.disabled = true;
    try {
      const c = await store.addComment(p.id, form.body.value);
      const ul = $("#commentList");
      ul.querySelector(".empty-c")?.remove();
      ul.append(commentItem(c, p));
      form.reset();
      const n = card.querySelector(".c-n");
      n.textContent = +n.textContent + 1;
    } catch (err) { toast(err.message); }
    btn.disabled = false;
  };

  const [comments, more] = await Promise.all([
    store.listComments(p.id),
    store.listPosts({ breed: p.breed, sort: "top", limit: 7 }),
  ]);
  if (t !== renderId) return;
  const ul = $("#commentList");
  ul.innerHTML = comments.length ? "" : `<li class="muted empty-c">No comments yet. Be the first!</li>`;
  comments.forEach(c => ul.append(commentItem(c, p)));
  const others = more.filter(x => x.id !== p.id).slice(0, 6);
  if (others.length) $("#moreBreed").innerHTML = thumbGrid(others);
  else $(".more-breed").remove();
}

// "@sam" in a comment links to Sam's profile (and Sam gets a 🔔).
const linkMentions = html => html.replace(/(^|[^a-z0-9_&])@([a-z0-9_]{3,20})\b/gi,
  (m, pre, name) => `${pre}<a class="mention" href="#/u/${enc(name.toLowerCase())}">@${name}</a>`);

function commentItem(c, p) {
  const li = document.createElement("li");
  li.innerHTML = `${avatar(c.username, 30, c.avatar)}
    <div class="c-body"><a href="#/u/${enc(c.username)}"><strong>${esc(c.username)}</strong></a>
      <span class="muted small">${timeAgo(c.createdAt)}</span><p>${linkMentions(esc(c.body))}</p></div>`;
  // "Reply" starts a comment with @their-name (they get a 🔔 for the mention).
  if (me?.username && c.username !== me.username) {
    const rep = document.createElement("button");
    rep.className = "icon-btn reply-btn";
    rep.textContent = "Reply";
    rep.setAttribute("aria-label", `Reply to ${c.username}`);
    rep.onclick = () => {
      const input = document.querySelector("#commentForm input[name=body]");
      if (!input) return;
      const tag = `@${c.username} `;
      if (!input.value.includes(tag)) input.value = tag + input.value;
      input.focus();
      input.setSelectionRange(input.value.length, input.value.length);
    };
    li.querySelector(".c-body").append(rep);
  }
  if (me && (me.id === c.userId || me.id === p.userId)) {
    const del = document.createElement("button");
    del.className = "icon-btn";
    del.setAttribute("aria-label", "Delete comment");
    del.textContent = "✕";
    del.onclick = async () => {
      try { await store.deleteComment(c.id); li.remove(); } catch (e) { toast(e.message); }
    };
    li.append(del);
  }
  return li;
}

// ---------- Profile ----------
async function renderProfile(username) {
  const t = ++renderId;
  view.innerHTML = loading;
  const prof = await store.getProfile(username);
  if (t !== renderId) return;
  if (!prof) { view.innerHTML = errorBox("We couldn't find anyone with that name."); return; }
  const { user, stats } = prof;
  let followers = prof.followers || 0;
  const badges = computeBadges(stats);
  const earned = badges.filter(b => b.earned);
  const isMe = me?.id === user.id;
  document.title = `@${user.username} · DogPic`;
  view.innerHTML = `
    <section class="card profile-head${user.plus ? " is-plus" : ""}">
      ${avatar(user.username, 76, user.avatar)}
      <div class="ph-main">
        ${user.displayName ? `<h1>${esc(user.displayName)}${officialTag(user.username)}${plusTag(user.plus)}</h1><p class="ph-handle">@${esc(user.username)}</p>`
          : `<h1>@${esc(user.username)}${officialTag(user.username)}${plusTag(user.plus)}</h1>`}
        ${user.founderNo ? `<p><span class="founder-pill" title="One of the first 100 members to share a dog on DogPic">🏅 Founding Pack #${user.founderNo}</span></p>` : ""}
        ${user.bio ? `<p class="ph-bio">${esc(user.bio)}</p>` : ""}
        <p class="muted">${user.location ? `📍 ${esc(user.location)} · ` : ""}Joined ${new Date(user.createdAt).toLocaleDateString(undefined, { month: "long", year: "numeric" })}</p>
        ${store.follow ? `<p class="follow-counts"><button type="button" class="link-btn" data-follows="followers"><strong id="followerN">${followers}</strong> follower${followers === 1 ? "" : "s"}</button>
          · <button type="button" class="link-btn" data-follows="following"><strong>${prof.following}</strong> following</button></p>` : ""}
        <p class="badge-row" aria-label="Badges earned">${earned.map(b => `<span title="${esc(b.name)}">${b.emoji}</span>`).join("")}</p>
      </div>
      <div class="ph-actions">
        ${!isMe && store.follow ? `<button id="followBtn" class="btn small ${prof.isFollowing ? "" : "primary"}" aria-pressed="${prof.isFollowing}">${prof.isFollowing ? "✓ Following" : "＋ Follow"}</button>` : ""}
        <button id="shareProfile" class="btn small">📤 Share</button>
        ${isMe && store.follow ? `<a class="btn small" href="#/poster/${enc(user.username)}">📄 Poster</a>` : ""}
        ${isMe && store.listInvites ? `<a class="btn small" href="#/invite">🤝 Invite friends</a>` : ""}
        ${isMe && store.getMe ? `<a class="btn small" href="#/settings">⚙️ Settings</a>` : ""}
        ${isMe && me.isAdmin ? `<a class="btn small" href="${ADMIN_PATH}">🛡️ Admin</a>` : ""}
        ${isMe ? `<button id="signOut" class="btn small ghost">Log out</button>` : ""}
      </div>
    </section>
    <section class="stats">
      ${[["Posts", stats.posts], ["Likes", stats.likes], ["Comments", stats.comments], ["Best streak", `${stats.bestStreak}d`]]
        .map(([l, v]) => `<div class="card stat"><strong>${v}</strong><span>${l}</span></div>`).join("")}
    </section>
    <div id="userDogs"></div>
    <section class="card">
      <h2>Badges <span class="muted">${earned.length}/${badges.length}</span></h2>
      <div class="badges">${badges.map(b => `
        <div class="badge${b.earned ? " earned" : ""}">
          <span class="b-emoji" aria-hidden="true">${b.emoji}</span>
          <strong>${esc(b.name)}</strong>
          <span class="muted small">${esc(b.desc)}</span>
          ${b.earned ? `<span class="small got">Unlocked</span>`
            : `<span class="bar"><span style="width:${Math.round(b.progress * 100)}%"></span></span>
               <span class="muted small">${b.current} / ${b.goal}</span>`}
        </div>`).join("")}</div>
    </section>
    <h2>${isMe ? "Your pups" : `@${esc(user.username)}'s pups`}</h2>
    <div id="userGrid" class="grid">${loading}</div>
    ${isMe && store.deleteAccount && !store.getMe ? `<p class="danger-zone"><button id="deleteAccount" class="btn small ghost danger">Delete my account</button></p>` : ""}`;
  $("#deleteAccount")?.addEventListener("click", async () => {
    const r = await ask({
      title: "Delete your account?",
      html: `<p>Your profile, photos, likes and comments will be permanently deleted. This can't be undone.</p>`,
      actions: [{ label: "Delete everything", value: "yes", kind: "danger" }, { label: "Keep my account", value: "" }],
    });
    if (r.value !== "yes") return;
    try {
      await store.deleteAccount();
      me = null;
      renderUserSlot();
      toast("Your account has been deleted.");
      go("");
    } catch (e) { toast(e.message); }
  });
  $("#shareProfile").onclick = () => copyText(`${CONFIG.siteUrl}/u/${enc(user.username)}${me?.username ? `?ref=${enc(me.username)}` : ""}`);
  view.querySelectorAll("[data-follows]").forEach(b => b.onclick = async () => {
    try { (await import("./extras.js?v=26")).showFollows(pageContext(), user.username, b.dataset.follows); } catch (e) { toast(e.message); }
  });
  const fb = $("#followBtn");
  if (fb) fb.onclick = async () => {
    if (!me?.username) return needLogin();
    const on = fb.getAttribute("aria-pressed") !== "true";
    fb.disabled = true;
    try {
      followers = await store.follow(user.id, on);
      fb.setAttribute("aria-pressed", String(on));
      fb.textContent = on ? "✓ Following" : "＋ Follow";
      fb.classList.toggle("primary", !on);
      const n = $("#followerN");
      if (n) { n.textContent = followers; n.parentElement.lastChild.textContent = ` follower${followers === 1 ? "" : "s"}`; }
      if (on) toast(`You'll see @${user.username}'s pups in your Following feed 🐾`);
    } catch (e) { toast(e.message); }
    fb.disabled = false;
  };
  $("#signOut")?.addEventListener("click", async () => {
    await store.signOut();
    me = null;
    setAdFree(false);
    renderUserSlot();
    toast("Logged out. See you tomorrow! 👋");
    go("");
  });
  if (store.listDogs) {
    store.listDogs(user.username).then(dogs => {
      if (t !== renderId || !dogs.length) return;
      $("#userDogs").innerHTML = `<h2>${dogs.length === 1 ? "Dog" : "Dogs"}</h2><div class="dog-cards">${dogs.map(d => `
        <a class="card dog-card" href="#/d/${enc(d.id)}">
          ${d.cover ? `<img src="${esc(sized(d.cover, 400))}" alt="" loading="lazy">` : `<span class="dog-card-blank">🐶</span>`}
          <strong>${esc(d.name)}</strong><span class="muted small">${esc(d.breed)}${d.birthday ? ` · ${esc(dogAge(d.birthday))}` : ""}</span>
          <span class="muted small">${d.photos} photo${d.photos === 1 ? "" : "s"} · ❤️ ${d.likes}</span></a>`).join("")}</div>`;
    }).catch(() => {});
  }
  const posts = await store.listPosts({ userId: user.id, limit: 60 });
  if (t !== renderId) return;
  $("#userGrid").innerHTML = posts.length ? thumbGrid(posts)
    : `<p class="muted">No posts yet.${isMe ? ` <a href="#/new">Share your first pup →</a>` : ""}</p>`;
}

// ---------- Upload ----------
function renderUpload(contestId = "", dogId = "") {
  const t = ++renderId;
  document.title = "Share a dog pic · DogPic";
  const guest = !me?.username;
  const c = todayChallenge();
  view.innerHTML = `
    <section class="card form-card">
      <h1>${guest ? "Share your dog 📸" : "Share a dog pic"}</h1>
      ${guest ? `<p class="muted">Free and quick: pick a photo, then make your account in one step (or <a href="#/login" id="guestLogin">log in</a>).</p>` : ""}
      <div id="draftNote"></div>
      <form id="postForm" novalidate>
        <label class="drop" id="drop">
          <input type="file" name="photo" accept="image/*" class="visually-hidden">
          <span id="dropText">📷 <strong>Tap to choose a photo</strong><br><span class="muted small">or drag it here</span></span>
          <img id="preview" alt="Preview of your photo" hidden>
        </label>
        <div id="dogPick"></div>
        <label>Dog's name<input name="dogName" maxlength="40" required placeholder="e.g. Biscuit"></label>
        <label>Breed<input name="breed" list="breedList" maxlength="60" required placeholder="Start typing, or pick “Mixed breed”">
          <datalist id="breedList">${BREEDS.map(b => `<option value="${esc(b)}">`).join("")}</datalist></label>
        <label>Caption <span class="muted">(optional)</span>
          <textarea name="caption" maxlength="300" rows="3" placeholder="What's the story?"></textarea></label>
        <label class="check"><input type="checkbox" name="challenge" checked>
          <span>Enter today's challenge: <strong>${c.emoji} ${esc(c.theme)}</strong></span></label>
        <div id="contestPick"></div>
        <button class="btn primary block" id="postBtn">${guest ? "Next: create my free account →" : "Post"}</button>
        <p class="muted small">By posting you agree to the <a href="terms.html">Terms</a>. Only post photos you took or have the right to share.</p>
      </form>
    </section>`;
  const form = $("#postForm");
  const input = form.photo;
  let draftBlob = null; // a photo chosen before signing up, kept while they made their account
  $("#guestLogin")?.addEventListener("click", () => sessionStorage.setItem("dp_after", "#/new"));
  loadDraft().then(d => {
    if (!d || t !== renderId) return;
    draftBlob = d.blob;
    const img = $("#preview");
    img.src = URL.createObjectURL(d.blob);
    img.hidden = false;
    $("#dropText").hidden = true;
    if (!form.dogName.value) form.dogName.value = d.dogName || "";
    if (!form.breed.value) form.breed.value = d.breed || "";
    if (!form.caption.value) form.caption.value = d.caption || "";
    if (!guest) $("#draftNote").innerHTML = `<p class="draft-note">🎉 You're in! Your photo is ready: check the details and tap <strong>Post</strong>.</p>`;
  });
  if (guest) { /* dog list and contests need an account */ } else if (store.listDogs) {
    store.listDogs(me.username).then(dogs => {
      if (t !== renderId || !dogs.length) return;
      const pick = d => {
        form.dogName.value = d.name;
        form.breed.value = d.breed;
        $("#dogPick").querySelectorAll("button").forEach(b => b.setAttribute("aria-pressed", String(b.dataset.dog === d.id)));
      };
      $("#dogPick").innerHTML = `<p class="dog-pick"><span class="muted small">Which dog?</span>
        ${dogs.map(d => `<button type="button" class="chip" data-dog="${esc(d.id)}" aria-pressed="false">${esc(d.name)}</button>`).join("")}
        <button type="button" class="chip" data-dog="" aria-pressed="false">＋ Another dog</button></p>`;
      $("#dogPick").onclick = e => {
        const b = e.target.closest("[data-dog]");
        if (!b) return;
        const d = dogs.find(x => x.id === b.dataset.dog);
        if (d) pick(d);
        else { form.dogName.value = ""; form.breed.value = ""; form.dogName.focus(); $("#dogPick").querySelectorAll("button").forEach(x => x.setAttribute("aria-pressed", String(x === b))); }
      };
      const first = dogs.find(x => x.id === dogId) || (dogs.length === 1 ? dogs[0] : null);
      if (first && !form.dogName.value) pick(first);
    }).catch(() => {});
  }
  if (!guest && store.listContests) {
    store.listContests().then(({ active }) => {
      if (t !== renderId || !active.length) return;
      $("#contestPick").innerHTML = `<label>Enter a contest <span class="muted">(optional)</span><select name="contestId">
        <option value="">No thanks</option>
        ${active.map(x => `<option value="${esc(x.id)}"${x.id === contestId ? " selected" : ""}>🏆 ${esc(x.title)}${x.prize ? ` (prize: ${esc(x.prize)})` : ""}</option>`).join("")}
      </select></label>`;
    }).catch(() => {});
  }
  const showPreview = () => {
    const f = input.files[0];
    if (!f) return;
    draftBlob = null;
    const img = $("#preview");
    img.src = URL.createObjectURL(f);
    img.hidden = false;
    $("#dropText").hidden = true;
  };
  input.onchange = showPreview;
  const drop = $("#drop");
  drop.ondragover = e => { e.preventDefault(); drop.classList.add("over"); };
  drop.ondragleave = () => drop.classList.remove("over");
  drop.ondrop = e => {
    e.preventDefault();
    drop.classList.remove("over");
    if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; showPreview(); }
  };

  form.onsubmit = async e => {
    e.preventDefault();
    const f = input.files[0];
    if (!f && !draftBlob) return toast("Choose a photo first 📷");
    if (f && !f.type.startsWith("image/")) return toast("That file isn't a photo.");
    if (f && f.size > 30e6) return toast("That photo is too big (max 30 MB).");
    const btn = $("#postBtn");
    if (guest) {
      if (!form.dogName.value.trim() || !form.breed.value.trim()) return toast("Add your dog's name and breed 🐶");
      btn.disabled = true;
      try {
        const blob = f ? await resizeImage(f, store.maxImageSize) : draftBlob;
        await saveDraft({ blob, dogName: form.dogName.value.trim(), breed: form.breed.value.trim(), caption: form.caption.value.trim() });
        window.dataLayer?.push({ event: "guest_draft" });
      } catch { /* private browsing: they'll pick the photo again after signing up */ }
      sessionStorage.setItem("dp_after", "#/new");
      toast(`Almost there! Make your free account and ${form.dogName.value.trim() || "your dog"} goes live 🐾`);
      return go("signup");
    }
    btn.disabled = true;
    btn.textContent = "Posting…";
    try {
      const before = await myBadges();
      const blob = f ? await resizeImage(f, store.maxImageSize) : draftBlob;
      const p = await store.createPost({
        blob,
        dogName: form.dogName.value.trim(),
        breed: form.breed.value.trim(),
        caption: form.caption.value.trim(),
        challengeDate: form.challenge.checked ? c.date : null,
        contestId: form.contestId?.value || "",
      });
      clearDraft();
      toast("Posted! 🎉");
      const fresh = (await myBadges()).filter(b => !before.some(x => x.id === b.id));
      fresh.forEach((b, i) => setTimeout(() => toast(`New badge unlocked: ${b.emoji} ${b.name}!`), 600 + i * 900));
      go("p/" + enc(p.id));
      renderSidebar();
      setTimeout(() => share(p, `Posted! Now show off ${p.dogName}`), 900);
    } catch (err) {
      toast(err.message);
      btn.disabled = false;
      btn.textContent = "Post";
    }
  };
}

// ---------- Guest drafts ----------
// A photo picked before signing up is kept in the browser (IndexedDB) until it's posted, for up to a day.
function draftDb() {
  return new Promise((resolve, reject) => {
    const r = indexedDB.open("dogpic", 1);
    r.onupgradeneeded = () => r.result.createObjectStore("drafts");
    r.onsuccess = () => resolve(r.result);
    r.onerror = () => reject(r.error);
  });
}
async function draftOp(mode, fn) {
  const db = await draftDb();
  return new Promise((resolve, reject) => {
    const tx = db.transaction("drafts", mode);
    const req = fn(tx.objectStore("drafts"));
    tx.oncomplete = () => { db.close(); resolve(req?.result); };
    tx.onerror = () => { db.close(); reject(tx.error); };
  });
}
const saveDraft = d => draftOp("readwrite", s => s.put({ ...d, at: Date.now() }, "post"));
const clearDraft = () => draftOp("readwrite", s => s.delete("post")).catch(() => {});
async function loadDraft() {
  try {
    const d = await draftOp("readonly", s => s.get("post"));
    if (d && Date.now() - d.at < 864e5 && d.blob) return d;
    if (d) clearDraft();
  } catch { /* no IndexedDB */ }
  return null;
}

// ---------- Welcome box at the top of the feed ----------
// Visitors: what DogPic is and one big button. Members who haven't posted yet: a nudge to share their first dog.
async function renderWelcome(t) {
  const box = $("#welcomeBox");
  if (!box || (me?.username && me.hasPosted !== false)) return;
  const f = store.foundingLeft ? await store.foundingLeft() : null;
  if (t !== renderId) return;
  const founding = f && f.left > 0
    ? `<p class="founding-line">🏅 <strong>${f.left} of ${f.total}</strong> Founding Pack spots left: the first ${f.total} members to share a dog get a numbered badge forever.</p>` : "";
  if (me?.username) {
    box.innerHTML = `<section class="card welcome nudge">
      <div><h2>Your dog's spot is waiting 🐾</h2>
      <p>Share your first photo and enter today's challenge${f && f.left > 0 ? " to join the Founding Pack" : ""}.</p>${founding}</div>
      <a class="btn primary" href="#/new">📸 Share my dog</a></section>`;
    return;
  }
  const c = todayChallenge();
  box.innerHTML = `<section class="card welcome">
    <h2>Show off your dog 🐶</h2>
    <p class="welcome-sub">Share a photo, collect ❤️ from other dog lovers and try to win today's challenge: <strong>${c.emoji} ${esc(c.theme)}</strong>.</p>
    ${founding}
    <p class="welcome-cta"><a class="btn primary" href="#/new">📸 Share your dog, it's free</a> <a class="btn" href="#/challenge">See the challenge</a></p>
    <ul class="welcome-points"><li>📸 Post in 30 seconds</li><li>🏆 A new challenge every day</li><li>🏅 Badges and Top Dog rankings</li></ul>
  </section>`;
}

async function myBadges() {
  try {
    const prof = await store.getProfile(me.username);
    return prof ? computeBadges(prof.stats).filter(b => b.earned) : [];
  } catch { return []; }
}


// ---------- Sign in with Google ----------
// Shows Google's own button when the site has a Google Client ID set up (see api/index.php).
let googleScript;
function loadGoogle() {
  googleScript ??= new Promise((resolve, reject) => {
    const s = document.createElement("script");
    s.src = "https://accounts.google.com/gsi/client";
    s.async = true;
    s.onload = resolve;
    s.onerror = () => { googleScript = null; reject(new Error("Couldn't load Google sign-in.")); };
    document.head.append(s);
  });
  return googleScript;
}

function googleBlock() {
  return store.googleClientId ? `<div class="google-wrap"><div id="googleBtn" class="google-btn"></div></div>
    <p class="or-line"><span>or</span></p>` : "";
}

async function wireGoogle(text) {
  const slot = $("#googleBtn");
  if (!slot) return;
  try {
    await loadGoogle();
    if (!document.body.contains(slot)) return;
    google.accounts.id.initialize({
      client_id: store.googleClientId,
      callback: async ({ credential }) => {
        try {
          const { user } = await store.googleSignIn(credential);
          if (user.needsUsername) { me = user; renderUserSlot(); return renderPickUsername(); }
          await afterLogin();
        } catch (err) { toast(err.message); }
      },
    });
    google.accounts.id.renderButton(slot, { theme: "outline", size: "large", shape: "pill", text, width: Math.min(360, slot.clientWidth || 360) });
  } catch {
    slot.closest(".google-wrap")?.nextElementSibling?.remove();
    slot.closest(".google-wrap")?.remove();
  }
}

// ---------- Sign up / Log in / Verify / Forgot password ----------
async function afterLogin() {
  me = await store.getSession();
  setAdFree(me?.plus);
  renderUserSlot();
  toast(`Welcome, @${me.username}! 🐾`);
  refreshUnread(true);
  const next = sessionStorage.getItem("dp_after") || "#/";
  sessionStorage.removeItem("dp_after");
  location.hash = /^#\/(login|signup|forgot)/.test(next) ? "#/" : next;
}

function authShell(title, sub, inner) {
  return `<section class="card form-card auth">
    <h1>${title}</h1>${sub ? `<p class="muted">${sub}</p>` : ""}${inner}</section>`;
}

function passwordField(name = "password", label = "Password", autocomplete = "current-password") {
  return `<label>${label}<span class="pw-wrap"><input name="${name}" type="password" required minlength="8" maxlength="100"
    autocomplete="${autocomplete}" placeholder="At least 8 characters"><button type="button" class="pw-toggle" aria-label="Show password">👁</button></span></label>`;
}

function wirePasswordToggles() {
  view.querySelectorAll(".pw-toggle").forEach(b => b.onclick = () => {
    const input = b.previousElementSibling;
    input.type = input.type === "password" ? "text" : "password";
    b.setAttribute("aria-label", input.type === "password" ? "Show password" : "Hide password");
  });
}

// Runs a form's async action with the button disabled; shows any error as a toast.
function onSubmit(form, busyLabel, action) {
  form.onsubmit = async e => {
    e.preventDefault();
    const btn = form.querySelector("button.primary");
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = busyLabel;
    try {
      await action(form.elements);
    } catch (err) {
      toast(err.message);
      if (document.body.contains(btn)) { btn.disabled = false; btn.textContent = label; }
    }
  };
}

function renderDemoLogin() {
  view.innerHTML = authShell("Join DogPic", "Demo mode: just pick a username. Your account stays in this browser.",
    `<form id="loginForm"><label>Username<input name="name" required minlength="3" maxlength="20"
      pattern="[A-Za-z0-9_]{3,20}" placeholder="e.g. biscuits_mom" autocomplete="username"></label>
    <button class="btn primary block">Let's go</button></form>`);
  onSubmit($("#loginForm"), "…", async f => { await store.signIn(f.name.value); await afterLogin(); });
}

function renderLogin() {
  ++renderId;
  document.title = "Log in · DogPic";
  if (me?.username) return go("u/" + enc(me.username));
  if (me?.needsUsername) return renderPickUsername();
  if (store.mode === "demo") return renderDemoLogin();
  view.innerHTML = authShell("Log in", "Welcome back! 🐾", `
    ${googleBlock()}
    <form id="loginForm">
      <label>Email or username<input name="login" required autocomplete="username" placeholder="you@example.com"></label>
      ${passwordField()}
      <p class="auth-aside"><a href="#/forgot">Forgot password?</a></p>
      <button class="btn primary block">Log in</button>
    </form>
    <p class="auth-switch">New to DogPic? <a href="#/signup">Create an account</a></p>`);
  wirePasswordToggles();
  wireGoogle("signin_with");
  $("#loginForm").login.focus();
  onSubmit($("#loginForm"), "Logging in…", async f => {
    const r = await store.logIn(f.login.value, f.password.value);
    if (r.needsVerification) {
      toast("Please verify your email first. We sent you a new code 📬");
      return renderVerify(r.email);
    }
    await afterLogin();
  });
}

function renderSignup() {
  ++renderId;
  document.title = "Sign up · DogPic";
  if (me?.username) return go("u/" + enc(me.username));
  if (store.mode === "demo") return renderDemoLogin();
  const posting = sessionStorage.getItem("dp_after") === "#/new";
  view.innerHTML = authShell("Create your account", posting ? "Last step! Your photo is saved: make your free account and we'll take you straight back to post it."
    : "Join the friendliest dog community online. It's free!", `
    ${googleBlock()}
    <form id="signupForm">
      <label>Username<input name="username" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}"
        autocomplete="username" placeholder="e.g. biscuits_mom"><span class="hint">3–20 letters, numbers or _ . This is how others see you.</span></label>
      <label>Email<input name="email" type="email" required autocomplete="email" placeholder="you@example.com">
        <span class="hint">We'll send a code to check it's really you.</span></label>
      ${passwordField("password", "Password", "new-password")}
      <button class="btn primary block">Create account</button>
      <p class="muted small center">By signing up you agree to the <a href="terms.html">Terms</a> and <a href="privacy.html">Privacy Policy</a>.</p>
    </form>
    <p class="auth-switch">Already have an account? <a href="#/login">Log in</a></p>`);
  wirePasswordToggles();
  wireGoogle("signup_with");
  $("#signupForm").username.focus();
  onSubmit($("#signupForm"), "Creating account…", async f => {
    const r = await store.signUp({ username: f.username.value, email: f.email.value, password: f.password.value });
    renderVerify(r.email);
  });
}

// Step 2 of sign up: type the 6-digit code from the email.
function renderVerify(email) {
  ++renderId;
  document.title = "Verify your email · DogPic";
  view.innerHTML = authShell(`📬 Check your email`, `We sent a 6-digit code to <strong>${esc(email)}</strong>.<br>
      <span class="small">Can't find it? Check your spam folder.</span>`, `
    <form id="verifyForm">
      ${codeField()}
      <button class="btn primary block">Verify email</button>
    </form>
    <p class="center code-links"><button id="resend" class="btn small ghost" disabled>Send a new code</button>
      <a class="btn small ghost" href="#/signup">Use a different email</a></p>`);
  const form = $("#verifyForm");
  const submit = async () => {
    const code = form.code.value.replace(/\D/g, "");
    if (code.length !== 6) return toast("The code has 6 digits.");
    const btn = form.querySelector("button.primary");
    btn.disabled = true;
    try {
      await store.verifyEmail(email, code);
      toast("Email verified ✅");
      await afterLogin();
    } catch (err) {
      toast(err.message);
      btn.disabled = false;
      form.code.select();
    }
  };
  form.onsubmit = e => { e.preventDefault(); submit(); };
  form.code.oninput = () => { if (form.code.value.replace(/\D/g, "").length === 6) submit(); };
  form.code.focus();
  wireResend(() => store.resendCode(email));
}

function codeField() {
  return `<label>6-digit code<input name="code" class="code-input" inputmode="numeric" autocomplete="one-time-code"
    pattern="[0-9 ]{6,7}" maxlength="7" required placeholder="123456"></label>`;
}

// "Send a new code" unlocks after 30 seconds.
function wireResend(send) {
  const resend = $("#resend");
  let wait = 30;
  const tick = setInterval(() => {
    if (!document.body.contains(resend)) return clearInterval(tick);
    wait--;
    resend.textContent = wait > 0 ? `Send a new code (${wait}s)` : "Send a new code";
    if (wait <= 0) { resend.disabled = false; clearInterval(tick); }
  }, 1000);
  resend.onclick = async () => {
    resend.disabled = true;
    try {
      await send();
      toast("New code sent 📬");
      wait = 31;
      const again = setInterval(() => {
        if (!document.body.contains(resend)) return clearInterval(again);
        wait--;
        resend.textContent = wait > 0 ? `Send a new code (${wait}s)` : "Send a new code";
        if (wait <= 0) { resend.disabled = false; clearInterval(again); }
      }, 1000);
    } catch (err) { toast(err.message); resend.disabled = false; }
  };
}

function renderForgot() {
  ++renderId;
  document.title = "Reset your password · DogPic";
  if (store.mode === "demo") return renderDemoLogin();
  view.innerHTML = authShell("Forgot your password?", "No problem. Enter your email and we'll send you a code to choose a new one.", `
    <form id="forgotForm">
      <label>Email<input name="email" type="email" required autocomplete="email" placeholder="you@example.com"></label>
      <button class="btn primary block">Send me a code</button>
    </form>
    <p class="auth-switch"><a href="#/login">← Back to log in</a></p>`);
  $("#forgotForm").email.focus();
  onSubmit($("#forgotForm"), "Sending…", async f => {
    const email = f.email.value.trim();
    await store.forgotPassword(email);
    renderReset(email);
  });
}

function renderReset(email) {
  ++renderId;
  view.innerHTML = authShell("Choose a new password", `If <strong>${esc(email)}</strong> has a DogPic account, we've sent it a 6-digit code.
      <br><span class="small">Can't find it? Check your spam folder.</span>`, `
    <form id="resetForm">
      ${codeField()}
      ${passwordField("password", "New password", "new-password")}
      <button class="btn primary block">Save new password</button>
    </form>
    <p class="center code-links"><button id="resend" class="btn small ghost" disabled>Send a new code</button>
      <a class="btn small ghost" href="#/forgot">Use a different email</a></p>`);
  wirePasswordToggles();
  $("#resetForm").code.focus();
  onSubmit($("#resetForm"), "Saving…", async f => {
    const code = f.code.value.replace(/\D/g, "");
    if (code.length !== 6) throw new Error("The code has 6 digits.");
    await store.resetPassword(email, code, f.password.value);
    toast("Password changed ✅");
    await afterLogin();
  });
  wireResend(() => store.forgotPassword(email));
}

// Older accounts made before usernames were required.
function renderPickUsername() {
  view.innerHTML = authShell("Pick your username", "This is how other dog lovers will see you.",
    `<form id="nameForm"><label>Username<input name="name" required minlength="3" maxlength="20"
      pattern="[A-Za-z0-9_]{3,20}" placeholder="e.g. biscuits_mom" autocomplete="username"></label>
    <button class="btn primary block">Continue</button></form>`);
  onSubmit($("#nameForm"), "…", async f => { await store.setUsername(f.name.value); await afterLogin(); });
}

// ---------- Admin: review reported posts ----------
// Settings and admin pages live in their own files, loaded only when opened.
function pageContext() {
  return {
    view, store, loading, ADMIN_PATH,
    get me() { return me; },
    setMe(u) { me = u; renderUserSlot(); },
    go, ask, errorBox, thumbGrid, dogAge, onSubmit, passwordField, wirePasswordToggles, officialTag, postCard,
    async reloadSession() { await store.init(); me = await store.getSession(); setAdFree(me?.plus); renderUserSlot(); renderSidebar(); },
    newRender: () => ++renderId, isCurrent: t => t === renderId,
  };
}

async function renderSettings() {
  const { renderSettingsPage } = await import("./settings.js?v=26");
  return renderSettingsPage(pageContext());
}

async function extrasPage(name, arg) {
  const m = await import("./extras.js?v=26");
  return m[name](pageContext(), arg);
}

async function renderNotifications() {
  const { renderNotificationsPage } = await import("./notifications.js?v=26");
  return renderNotificationsPage({ ...pageContext(), showUnread });
}

async function renderAdmin() {
  document.title = "Admin · DogPic";
  if (!document.querySelector('meta[name="robots"][content^="noindex"]')) {
    document.head.insertAdjacentHTML("beforeend", '<meta name="robots" content="noindex, nofollow">');
  }
  const { renderAdminPage } = await import("./admin.js?v=26");
  return renderAdminPage(pageContext());
}

// ---------- Daily challenge ----------
async function renderChallenge() {
  const t = ++renderId;
  document.title = "Daily photo challenge · DogPic";
  const c = todayChallenge();
  const y = challengeFor(dayKey(new Date(Date.now() - 864e5)));
  const msLeft = Date.parse(utcDayStart(1)) - Date.now();
  const h = Math.floor(msLeft / 36e5), m = Math.floor((msLeft % 36e5) / 6e4);
  view.innerHTML = `
    <section class="card challenge-hero">
      <p class="eyebrow">Today's photo challenge</p>
      <h1>${c.emoji} ${esc(c.theme)}</h1>
      <p>${esc(c.hint)}</p>
      <p class="muted">Ends in ${h}h ${m}m · a new theme every day</p>
      <a class="btn primary" href="#/new">Enter now</a>
    </section>
    <h2>🏆 Yesterday's winner: ${y.emoji} ${esc(y.theme)}</h2>
    <div id="winner">${loading}</div>
    <h2>Today's entries</h2>
    <div id="entries" class="feed">${loading}</div>`;
  const [[winner], entries] = await Promise.all([
    store.listPosts({ challengeDate: y.date, sort: "top", limit: 1 }),
    store.listPosts({ challengeDate: c.date, sort: "top", limit: 30 }),
  ]);
  const liked = await store.likedSet([winner, ...entries].filter(Boolean).map(p => p.id));
  if (t !== renderId) return;
  const w = $("#winner");
  w.innerHTML = winner ? "" : `<p class="muted">No entries yesterday. Today's winner could be you!</p>`;
  if (winner) w.append(postCard(winner, liked.has(winner.id)));
  const box = $("#entries");
  box.innerHTML = entries.length ? "" : `<section class="card center"><p>No entries yet. Be the first!</p></section>`;
  entries.forEach((p, i) => {
    box.append(postCard(p, liked.has(p.id)));
    if ((i + 1) % CONFIG.adEvery === 0) box.append(adSlot("feed"));
  });
}

// ---------- Leaderboard ----------
async function renderLeaderboard() {
  const t = ++renderId;
  document.title = "Top dogs this week · DogPic";
  view.innerHTML = `<h1>🏆 Top dogs this week</h1>${loading}`;
  const posts = await store.listPosts({ sort: "top", since: utcDayStart(-7), limit: 100 });
  if (t !== renderId) return;
  const sum = key => Object.entries(posts.reduce((acc, p) => {
    acc[p[key]] = (acc[p[key]] || 0) + p.likes;
    return acc;
  }, {})).sort((a, b) => b[1] - a[1]);
  const medal = i => ["🥇", "🥈", "🥉"][i] || `#${i + 1}`;
  view.innerHTML = `
    <h1>🏆 Top dogs this week</h1>
    ${posts.length ? "" : `<section class="card center"><p>No posts this week yet. Get in early!</p><a class="btn primary" href="#/new">Share a pic</a></section>`}
    <ol class="card rank-list">${posts.slice(0, 10).map((p, i) => `
      <li><span class="rank">${medal(i)}</span>
        <a href="#/p/${enc(p.id)}" class="rank-main"><img src="${esc(sized(p.image, 400))}" alt="" loading="lazy">
          <span><strong>${esc(p.dogName)}</strong><span class="muted small">${esc(p.breed)} · @${esc(p.username)}</span></span></a>
        <span class="rank-score">❤️ ${p.likes}</span></li>`).join("")}</ol>
    <div class="two-col">
      <section class="card"><h2>Most-loved breeds</h2><ol class="mini-list">${sum("breed").slice(0, 8).map(([b, n]) =>
        `<li><a href="#/breed/${enc(b)}">${esc(b)}</a><span>❤️ ${n}</span></li>`).join("")}</ol></section>
      <section class="card"><h2>Top dog parents</h2><ol class="mini-list">${sum("username").slice(0, 8).map(([u, n]) =>
        `<li><a href="#/u/${enc(u)}">${avatar(u, 24, posts.find(p => p.username === u)?.avatar)} @${esc(u)}</a><span>❤️ ${n}</span></li>`).join("")}</ol></section>
    </div>`;
  if (posts.length) view.querySelector(".rank-list").after(adSlot("feed"));
}
