// js/consent.js: loaded first on every DogPic page.
// 1. Cookie consent: Google Analytics and AdSense wait for a choice in Europe (Google Consent Mode).
//    A small banner asks once; the choice is remembered for a year. If Google's own consent message
//    (from AdSense → Privacy & messaging) is turned on, it asks instead and this banner stays hidden.
// 2. Page views for DogPic's own statistics (admin page → 📈 Traffic).
(function () {
  "use strict";
  var KEY = "dp_consent";
  var EUROPE = ["AT", "BE", "BG", "HR", "CY", "CZ", "DK", "EE", "FI", "FR", "DE", "GR", "HU", "IE", "IT", "LV", "LT", "LU", "MT", "NL",
    "PL", "PT", "RO", "SK", "SI", "ES", "SE", "IS", "LI", "NO", "GB", "CH"];
  window.dataLayer = window.dataLayer || [];
  window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
  var denied = { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied" };
  var granted = { ad_storage: "granted", ad_user_data: "granted", ad_personalization: "granted", analytics_storage: "granted" };
  gtag("consent", "default", Object.assign({ region: EUROPE, wait_for_update: 500 }, denied));
  gtag("consent", "default", granted);

  function getChoice() {
    try { return localStorage.getItem(KEY); } catch (e) { return null; }
  }
  function cookie(name, value, days) {
    document.cookie = name + "=" + value + "; Max-Age=" + days * 86400 + "; Path=/; SameSite=Lax" + (location.protocol === "https:" ? "; Secure" : "");
  }
  function apply(choice) {
    if (choice === "granted") {
      gtag("consent", "update", granted);
      if (!/(?:^|; )dp_vid=/.test(document.cookie)) {
        var b = new Uint8Array(12);
        (window.crypto || window.msCrypto).getRandomValues(b);
        cookie("dp_vid", Array.prototype.map.call(b, function (x) { return ("0" + x.toString(16)).slice(-2); }).join(""), 365);
      }
    } else if (choice === "denied") {
      gtag("consent", "update", denied);
      cookie("dp_vid", "", 0);
    }
  }
  function save(choice) {
    try { localStorage.setItem(KEY, choice); } catch (e) { /* private mode */ }
    cookie(KEY, choice, 365);
    apply(choice);
    var bar = document.getElementById("cookieBar");
    if (bar) bar.remove();
  }
  apply(getChoice());

  function inEurope() {
    try { return /^(Europe|Atlantic\/(Reykjavik|Canary|Madeira|Azores|Faroe))/.test(Intl.DateTimeFormat().resolvedOptions().timeZone); }
    catch (e) { return true; }
  }
  function googleAsks() {
    return typeof window.__tcfapi === "function" || !!document.querySelector(".fc-consent-root");
  }
  function showBar() {
    if (document.getElementById("cookieBar")) return;
    var bar = document.createElement("div");
    bar.id = "cookieBar";
    bar.className = "cookie-bar";
    bar.setAttribute("role", "dialog");
    bar.setAttribute("aria-label", "Cookies");
    bar.innerHTML = '<p><strong>🍪 Cookies</strong> We use cookies to show ads, count visits and remember your choices. ' +
      'You can say no and still use DogPic. <a href="/privacy.html">Privacy policy</a></p>' +
      '<div class="cookie-actions"><button type="button" class="btn" data-c="denied">No thanks</button>' +
      '<button type="button" class="btn primary" data-c="granted">Accept</button></div>';
    bar.addEventListener("click", function (e) {
      var c = e.target.getAttribute && e.target.getAttribute("data-c");
      if (c) save(c);
    });
    document.body.appendChild(bar);
  }
  // "Cookie settings" link (privacy page and footers).
  window.dpCookieSettings = function () { showBar(); };

  document.addEventListener("DOMContentLoaded", function () {
    if (getChoice() || !inEurope()) return;
    // Give Google's own consent message (if it's turned on in AdSense) a moment to appear first.
    setTimeout(function () { if (!getChoice() && !googleAsks()) showBar(); }, 1200);
  });

  // ---------- Invite links ----------
  // dogpic.net/?ref=username: remember who invited this visitor for 30 days, so a sign-up can thank them.
  try {
    var ref = new URLSearchParams(location.search).get("ref");
    if (ref && /^@?[A-Za-z0-9_]{3,20}$/.test(ref) && !localStorage.getItem("dp_token")) {
      localStorage.setItem("dp_ref", JSON.stringify({ u: ref.replace(/^@/, "").toLowerCase(), t: Date.now() }));
    }
  } catch (e) { /* private mode */ }

  // ---------- Page views ----------
  var sent = {}, firstView = true;
  window.dpTrack = function (path) {
    path = path || location.pathname + (/^#\//.test(location.hash) ? location.hash : "");
    if (/^\/adminaccess/.test(location.pathname) || sent[path + "|" + Math.floor(Date.now() / 2000)]) return;
    sent[path + "|" + Math.floor(Date.now() / 2000)] = 1;
    var q = new URLSearchParams(location.search);
    var wasFirst = firstView;
    firstView = false;
    var headers = { "Content-Type": "application/json" };
    try { var t = localStorage.getItem("dp_token"); if (t) headers["X-Auth-Token"] = t; } catch (e) { /* ignore */ }
    try {
      fetch("/api/index.php?r=track", {
        method: "POST", keepalive: true, credentials: "same-origin", headers: headers,
        body: JSON.stringify({ path: path.slice(0, 255), ref: wasFirst ? document.referrer || "" : "", utm: q.get("utm_source") || q.get("ref") || "" }),
      }).catch(function () {});
    } catch (e) { /* very old browser */ }
  };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { window.dpTrack(); });
  else window.dpTrack();
})();
