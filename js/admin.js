// js/admin.js
// Admin dashboard at dogpic.net/adminaccess/1: overview numbers, every user, photo and comment,
// reports and tools. Only DogPic admins (the emails in api/config.php) get any data: the server checks every request.
import { $, esc, avatar, toast, timeAgo, sized } from "./utils.js?v=24";

const TABS = [
  ["overview", "📊 Overview"], ["traffic", "📈 Traffic"], ["users", "👥 Users"], ["photos", "📸 Photos"],
  ["comments", "💬 Comments"], ["reports", "🚩 Reports"], ["money", "💰 Money"], ["contests", "🏆 Contests"], ["social", "📣 Social"], ["tools", "🧰 Tools"],
];
const enc = encodeURIComponent;
const day = iso => iso ? new Date(iso).toLocaleDateString(undefined, { day: "numeric", month: "short", year: "numeric" }) : "—";
const seen = iso => iso ? timeAgo(iso) : "never";
const num = n => Number(n || 0).toLocaleString();
const open = path => `href="/#/${path}" target="_blank" rel="noopener"`;

let ctx;
let tab = "overview";

export async function renderAdminPage(context) {
  ctx = context;
  const { view, store } = ctx;
  ctx.newRender();
  if (!ctx.me) {
    view.innerHTML = `<section class="card center"><p class="big-emoji">🛡️</p><h1>DogPic admin</h1>
      <p>Log in with your admin account to open this page.</p><a class="btn primary" href="/#/login">Log in</a></section>`;
    sessionStorage.setItem("dp_after", "#/admin");
    return;
  }
  if (!ctx.me.isAdmin || !store.adminStats) {
    view.innerHTML = ctx.errorBox("This page is only for DogPic admins.");
    return;
  }
  const fromHash = location.hash.replace(/^#\/?/, "");
  if (TABS.some(([k]) => k === fromHash)) tab = fromHash;
  view.innerHTML = `
    <div class="admin-head"><h1>🛡️ DogPic admin</h1><span class="muted small">Logged in as @${esc(ctx.me.username)}</span></div>
    <nav class="seg admin-tabs" role="tablist">${TABS.map(([k, label]) =>
      `<button type="button" class="seg-btn" role="tab" data-tab="${k}" aria-selected="${k === tab}">${label}</button>`).join("")}</nav>
    <div id="adminBody"></div>`;
  view.querySelectorAll(".admin-tabs .seg-btn").forEach(b => b.onclick = () => {
    tab = b.dataset.tab;
    history.replaceState(null, "", "#" + tab);
    view.querySelectorAll(".admin-tabs .seg-btn").forEach(x => x.setAttribute("aria-selected", String(x === b)));
    showTab();
  });
  showTab();
}

async function showTab() {
  const body = $("#adminBody");
  const t = ctx.newRender();
  body.innerHTML = ctx.loading;
  try {
    await { overview, traffic, users, photos, comments, reports, money, contests, social, tools }[tab](body, t);
  } catch (e) {
    if (ctx.isCurrent(t)) body.innerHTML = ctx.errorBox(e.message || "Something went wrong.");
  }
}

// ---------- Overview ----------
async function overview(body, t) {
  const s = await ctx.store.adminStats();
  if (!ctx.isCurrent(t)) return;
  const tiles = [
    ["👥", "Users", s.users, `${num(s.usersVerified)} with a finished account`],
    ["🟢", "Online now", s.onlineNow, "Last 15 minutes"],
    ["📅", "Active today", s.active24h, `${num(s.active7d)} this week`],
    ["✨", "New users", s.usersToday, `today · ${num(s.users7d)} this week`],
    ["📸", "Photos", s.posts, `${num(s.postsToday)} today`],
    ["❤️", "Likes", s.likes, ""],
    ["💬", "Comments", s.comments, ""],
    ["🚩", "Reported photos", s.postsReported, `${num(s.postsHidden)} hidden`],
    ["⛔", "Banned users", s.usersBanned, ""],
  ];
  body.innerHTML = `
    <section class="admin-tiles">${tiles.map(([e, label, n, sub]) => `
      <div class="card admin-tile"><span class="muted small">${e} ${label}</span><strong>${num(n)}</strong>
        ${sub ? `<span class="muted small">${sub}</span>` : ""}</div>`).join("")}</section>
    <section class="card">
      <h2>Last 14 days</h2>
      <div class="table-wrap"><table class="admin-table">
        <thead><tr><th>Day (UTC)</th><th>New users</th><th>Photos</th><th>Comments</th><th>Likes</th></tr></thead>
        <tbody>${s.days.slice().reverse().map(d => `<tr><td>${esc(new Date(d.date + "T12:00:00Z")
          .toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" }))}</td>
          <td>${d.users}</td><td>${d.posts}</td><td>${d.comments}</td><td>${d.likes}</td></tr>`).join("")}</tbody>
      </table></div>
    </section>
    <div class="two-col">
      <section class="card"><h2>Top breeds</h2><ol class="mini-list">${s.topBreeds.map(b =>
        `<li><span>${esc(b.breed)}</span><span>${num(b.n)} photo${b.n == 1 ? "" : "s"}</span></li>`).join("") || "<li class='muted'>No photos yet</li>"}</ol></section>
      <section class="card"><h2>Top members</h2><ol class="mini-list">${s.topUsers.map(u =>
        `<li><a ${open("u/" + enc(u.username))}>@${esc(u.username)}</a><span>📸 ${num(u.posts)} · ❤️ ${num(u.likes)}</span></li>`).join("") || "<li class='muted'>No photos yet</li>"}</ol></section>
    </div>
    <p class="muted small">Visitor numbers (people who don't log in) are in <a href="https://analytics.google.com/" target="_blank" rel="noopener">Google Analytics</a>.</p>`;
}

// ---------- Users ----------
async function users(body, t) {
  body.innerHTML = `
    <form class="admin-search" id="userSearch">
      <input name="q" type="search" placeholder="Search email, username or name">
      <select name="filter"><option value="">Everyone</option><option value="online">Online now</option>
        <option value="unverified">Unfinished sign-ups</option><option value="banned">Banned</option></select>
      <button class="btn small">Search</button>
    </form>
    <div id="userList" class="admin-list"></div>
    <button id="moreUsers" class="btn small block" hidden>Load more</button>`;
  const list = $("#userList");
  const more = $("#moreUsers");
  const form = $("#userSearch");
  let offset = 0;
  const load = async reset => {
    if (reset) { offset = 0; list.innerHTML = ctx.loading; }
    const rows = await ctx.store.adminUsers({ q: form.q.value.trim(), filter: form.filter.value, offset });
    if (!ctx.isCurrent(t)) return;
    if (reset) list.innerHTML = rows.length ? "" : `<section class="card center"><p>No users found.</p></section>`;
    rows.forEach(u => list.append(userRow(u, () => load(true))));
    offset += rows.length;
    more.hidden = rows.length < 50;
  };
  form.onsubmit = e => { e.preventDefault(); load(true).catch(err => toast(err.message)); };
  form.filter.onchange = form.onsubmit;
  more.onclick = () => load(false).catch(err => toast(err.message));
  await load(true);
}

function userRow(u, reload) {
  const row = document.createElement("section");
  row.className = "card admin-user";
  const tags = [
    u.isAdmin && `<span class="status">Admin</span>`,
    u.isOfficial && `<span class="status">Official</span>`,
    u.banned && `<span class="status hidden">Banned</span>`,
    !u.verified && `<span class="status warn">Email not verified</span>`,
    !u.username && `<span class="status warn">No username yet</span>`,
    !u.hasPassword && u.verified && !u.isOfficial && `<span class="status">Google sign-in</span>`,
    u.plus && `<span class="status plus">⭐ Plus until ${day(u.plusUntil)}${u.plusPaid ? " (paid)" : ""}</span>`,
  ].filter(Boolean).join(" ");
  const safe = u.isAdmin || u.isOfficial;
  row.innerHTML = `
    ${avatar(u.username || u.email, 48, u.avatar)}
    <div class="admin-info">
      <strong>${u.username ? `<a ${open("u/" + enc(u.username))}>@${esc(u.username)}</a>` : "<em>no username</em>"}</strong>
      ${u.displayName ? `<span class="muted">${esc(u.displayName)}</span>` : ""}
      <p class="small"><a href="mailto:${esc(u.email)}">${esc(u.email)}</a> ${tags}</p>
      <p class="muted small">Joined ${day(u.createdAt)} · last seen ${seen(u.lastSeen)} ·
        📸 ${u.posts} · 💬 ${u.comments} · ❤️ given ${u.likesGiven}</p>
      <div class="admin-actions">
        ${!u.verified ? `<button class="btn small" data-a="verify">✅ Mark verified</button>` : ""}
        ${u.banned ? `<button class="btn small" data-a="unban">↩️ Unban</button>`
          : safe ? "" : `<button class="btn small danger" data-a="ban">⛔ Ban</button>`}
        ${u.username && !u.banned ? `<button class="btn small" data-a="plus">⭐ ${u.plus ? "Change Plus" : "Give Plus"}</button>` : ""}
        ${safe ? "" : `<button class="btn small danger" data-a="delete">🗑️ Delete account</button>`}
      </div>
    </div>`;
  row.querySelectorAll("[data-a]").forEach(b => b.onclick = async () => {
    const a = b.dataset.a;
    const who = u.username ? "@" + u.username : u.email;
    if (a === "plus") {
      const r = await ctx.ask({
        title: `DogPic Plus for ${who}`,
        html: `<p>Give free Plus, for example as a contest prize or a thank-you.${u.plusPaid ? " <strong>They pay through Stripe:</strong> to stop a paid subscription, cancel it in your Stripe dashboard." : ""}</p>
          <label>How long?<select name="months"><option value="1">1 month</option><option value="3">3 months</option>
          <option value="12" selected>1 year</option>${u.plus ? `<option value="0">Remove Plus now</option>` : ""}</select></label>`,
        actions: [{ label: "Save", value: "yes", kind: "primary" }, { label: "Cancel", value: "" }],
      });
      if (r.value !== "yes") return;
      try {
        const m = +r.form.elements.months.value;
        await ctx.store.adminPlus(u.id, m);
        toast(m ? "Plus given ⭐" : "Plus removed");
        reload();
      } catch (e) { toast(e.message); }
      return;
    }
    if (a === "ban" || a === "delete") {
      const r = await ctx.ask({
        title: a === "ban" ? `Ban ${who}?` : `Delete ${who}'s account?`,
        html: a === "ban" ? "<p>They're logged out, can't log in again, and all their photos are deleted. You can unban them later.</p>"
          : "<p>Their account, photos, likes and comments are deleted forever. They could sign up again with the same email.</p>",
        actions: [{ label: a === "ban" ? "Ban" : "Delete forever", value: "yes", kind: "danger" }, { label: "Cancel", value: "" }],
      });
      if (r.value !== "yes") return;
    }
    try {
      await ctx.store.adminUser(u.id, a);
      toast({ ban: "User banned", unban: "User unbanned", delete: "Account deleted", verify: "Marked as verified" }[a]);
      reload();
    } catch (e) { toast(e.message); }
  });
  return row;
}

// ---------- Photos ----------
async function photos(body, t) {
  body.innerHTML = `
    <form class="admin-search" id="postSearch">
      <input name="q" type="search" placeholder="Search dog name, breed, caption or @user">
      <select name="filter"><option value="">All photos</option><option value="reported">Reported</option><option value="hidden">Hidden</option></select>
      <button class="btn small">Search</button>
    </form>
    <div id="postList" class="admin-photos"></div>
    <button id="morePosts" class="btn small block" hidden>Load more</button>`;
  const list = $("#postList");
  const more = $("#morePosts");
  const form = $("#postSearch");
  let offset = 0;
  const load = async reset => {
    if (reset) { offset = 0; list.innerHTML = ctx.loading; }
    const rows = await ctx.store.adminPosts({ q: form.q.value.trim(), filter: form.filter.value, offset });
    if (!ctx.isCurrent(t)) return;
    if (reset) list.innerHTML = rows.length ? "" : `<section class="card center"><p>No photos found.</p></section>`;
    rows.forEach(p => list.append(photoCard(p, () => load(true))));
    offset += rows.length;
    more.hidden = rows.length < 48;
  };
  form.onsubmit = e => { e.preventDefault(); load(true).catch(err => toast(err.message)); };
  form.filter.onchange = form.onsubmit;
  more.onclick = () => load(false).catch(err => toast(err.message));
  await load(true);
}

function photoCard(p, reload) {
  const card = document.createElement("section");
  card.className = "card admin-photo";
  card.innerHTML = `
    <a ${open("p/" + enc(p.id))}><img src="/${esc(sized(p.image, 400))}" alt="" loading="lazy"></a>
    <div class="admin-info">
      <strong>${esc(p.dogName)}</strong> <span class="muted small">${esc(p.breed)}</span>
      <p class="small"><a ${open("u/" + enc(p.username))}>@${esc(p.username)}</a> · ${timeAgo(p.createdAt)}</p>
      <p class="small">❤️ ${p.likes} · 💬 ${p.comments}${p.reports ? ` · 🚩 ${p.reports}` : ""}
        ${p.hidden ? `<span class="status hidden">Hidden</span>` : ""}</p>
      <div class="admin-actions">
        ${p.hidden || p.reports ? `<button class="btn small" data-a="unhide">✅ ${p.hidden ? "Show again" : "Clear reports"}</button>`
          : `<button class="btn small" data-a="hide">🙈 Hide</button>`}
        <button class="btn small danger" data-a="delete">🗑️ Delete</button>
      </div>
    </div>`;
  card.querySelectorAll("[data-a]").forEach(b => b.onclick = async () => {
    const a = b.dataset.a;
    if (a === "delete") {
      const r = await ctx.ask({ title: `Delete ${p.dogName}'s photo?`, html: "<p>The photo, its likes and comments are deleted forever.</p>",
        actions: [{ label: "Delete", value: "yes", kind: "danger" }, { label: "Cancel", value: "" }] });
      if (r.value !== "yes") return;
    }
    try {
      await ctx.store.adminAction(p.id, a);
      toast({ hide: "Hidden", unhide: "Visible again", delete: "Deleted" }[a]);
      reload();
    } catch (e) { toast(e.message); }
  });
  return card;
}

// ---------- Comments ----------
async function comments(body, t) {
  body.innerHTML = `
    <form class="admin-search" id="commentSearch">
      <input name="q" type="search" placeholder="Search comments or @user"><button class="btn small">Search</button>
    </form>
    <div id="commentList" class="admin-list"></div>
    <button id="moreComments" class="btn small block" hidden>Load more</button>`;
  const list = $("#commentList");
  const more = $("#moreComments");
  const form = $("#commentSearch");
  let offset = 0;
  const load = async reset => {
    if (reset) { offset = 0; list.innerHTML = ctx.loading; }
    const rows = await ctx.store.adminComments({ q: form.q.value.trim(), offset });
    if (!ctx.isCurrent(t)) return;
    if (reset) list.innerHTML = rows.length ? "" : `<section class="card center"><p>No comments found.</p></section>`;
    for (const c of rows) {
      const row = document.createElement("section");
      row.className = "card admin-comment";
      row.innerHTML = `
        <a ${open("p/" + enc(c.postId))}><img src="/${esc(sized(c.image, 400))}" alt="" loading="lazy"></a>
        <div class="admin-info">
          <p>${esc(c.body)}</p>
          <p class="muted small"><a ${open("u/" + enc(c.username))}>@${esc(c.username)}</a> on ${esc(c.dogName)} · ${timeAgo(c.createdAt)}</p>
        </div>
        <button class="btn small danger" title="Delete comment">🗑️</button>`;
      row.querySelector("button").onclick = async () => {
        try { await ctx.store.deleteComment(c.id); row.remove(); toast("Comment deleted"); }
        catch (e) { toast(e.message); }
      };
      list.append(row);
    }
    offset += rows.length;
    more.hidden = rows.length < 50;
  };
  form.onsubmit = e => { e.preventDefault(); load(true).catch(err => toast(err.message)); };
  more.onclick = () => load(false).catch(err => toast(err.message));
  await load(true);
}

// ---------- Reports ----------
async function reports(body, t) {
  const posts = await ctx.store.adminReports();
  if (!ctx.isCurrent(t)) return;
  body.innerHTML = `<p class="muted">Photos are hidden automatically once enough people report them. Approve to show a photo again.</p>
    <div id="reportList" class="admin-list">${posts.length ? "" : `<section class="card center"><p>Nothing to review. 🎉</p></section>`}</div>`;
  const list = $("#reportList");
  for (const p of posts) {
    const row = document.createElement("section");
    row.className = "card admin-row";
    row.innerHTML = `
      <a ${open("p/" + enc(p.id))}><img src="/${esc(sized(p.image, 400))}" alt="" loading="lazy"></a>
      <div class="admin-info">
        <strong>${esc(p.dogName)}</strong> <span class="muted">${esc(p.breed)} · @${esc(p.username)} · ${timeAgo(p.createdAt)}</span>
        ${p.caption ? `<p class="caption">${esc(p.caption)}</p>` : ""}
        <p class="small">${p.hidden ? `<span class="status hidden">Hidden</span>` : `<span class="status">Visible</span>`}
          ${p.reports} report${p.reports === 1 ? "" : "s"}: ${p.reasons.map(esc).join(", ") || "none"}</p>
        <div class="admin-actions">
          <button class="btn small" data-a="approve">✅ Approve</button>
          ${p.hidden ? "" : `<button class="btn small" data-a="hide">🙈 Hide</button>`}
          <button class="btn small danger" data-a="delete">🗑️ Delete photo</button>
          ${p.username === "dogpic" ? "" : `<button class="btn small danger" data-a="ban">⛔ Ban user</button>`}
        </div>
      </div>`;
    row.querySelectorAll("[data-a]").forEach(b => b.onclick = async () => {
      const a = b.dataset.a;
      if (a === "ban") {
        const r = await ctx.ask({
          title: `Ban @${p.username}?`,
          html: "<p>They'll be logged out, can't log in again, and all their photos are deleted.</p>",
          actions: [{ label: "Ban", value: "yes", kind: "danger" }, { label: "Cancel", value: "" }],
        });
        if (r.value !== "yes") return;
      }
      try {
        await ctx.store.adminAction(p.id, a);
        toast({ approve: "Approved", hide: "Hidden", delete: "Deleted", ban: "User banned" }[a]);
        showTab();
      } catch (e) { toast(e.message); }
    });
    list.append(row);
  }
}

// ---------- Tools ----------
// ---------- Traffic: DogPic's own visitor statistics ----------
let trafficDays = 7;
async function traffic(body, t) {
  const a = await ctx.store.adminAnalytics(trafficDays);
  if (!ctx.isCurrent(t)) return;
  const pct = (n, total) => total ? Math.round(n / total * 100) + "%" : "0%";
  const label = k => k === "" ? "—" : k;
  const table = (title, rows, first, linkFn) => `
    <section class="card"><h2>${title}</h2>${rows.length ? `<div class="table-wrap"><table class="admin-table">
      <tr><th>${first}</th><th>Views</th><th>Visitors</th></tr>
      ${rows.map(r => `<tr><td>${linkFn ? linkFn(r.k) : esc(label(r.k))}</td><td>${num(r.views)}</td><td>${num(r.visitors)}</td></tr>`).join("")}
    </table></div>` : `<p class="muted">Nothing yet.</p>`}</section>`;
  const share = (title, rows) => {
    const total = rows.reduce((s, r) => s + +r.visitors, 0);
    return `<section class="card"><h2>${title}</h2>${rows.length ? `<ul class="share-list">${rows.map(r => `
      <li><span>${esc(label(r.k))}</span><span class="share-bar"><span style="width:${pct(+r.visitors, total)}"></span></span><span class="muted small">${pct(+r.visitors, total)}</span></li>`).join("")}</ul>`
      : `<p class="muted">Nothing yet.</p>`}</section>`;
  };
  const maxDay = Math.max(1, ...a.series.map(d => d.visitors));
  const maxHour = Math.max(1, ...a.hours);
  const bars = (items, max, labelFn, titleFn) => `<div class="bars">${items.map((v, i) =>
    `<span class="bar-col" title="${esc(titleFn(i))}"><span class="bar-fill" style="height:${Math.round(v / max * 100)}%"></span><span class="bar-x">${labelFn(i)}</span></span>`).join("")}</div>`;
  const pageLink = p => {
    const href = p.startsWith("/#/") ? p.slice(1) : p;
    return `<a href="${esc(href)}" target="_blank" rel="noopener">${esc(p)}</a>`;
  };
  body.innerHTML = `
    <div class="seg traffic-range">${[[1, "Today"], [7, "7 days"], [30, "30 days"], [90, "90 days"]].map(([d, l]) =>
      `<button type="button" class="seg-btn" data-days="${d}" aria-pressed="${d === trafficDays}">${l}</button>`).join("")}</div>
    <section class="admin-tiles">${[
      ["🟢", "On the site now", a.liveNow, "Last 5 minutes"],
      ["👀", "Visitors", a.visitors, `${num(a.visitorsToday)} today`],
      ["📄", "Page views", a.views, `${num(a.viewsToday)} today`],
      ["📚", "Pages per visitor", a.pagesPerVisitor, ""],
      ["🔑", "Logged-in members", a.loggedIn, "who visited"],
    ].map(([e, l, n, sub]) => `<div class="card admin-tile"><span class="muted small">${e} ${l}</span><strong>${typeof n === "number" && n % 1 ? n : num(n)}</strong>${sub ? `<span class="muted small">${sub}</span>` : ""}</div>`).join("")}</section>
    ${a.days > 1 ? `<section class="card"><h2>Visitors per day</h2>${bars(a.series.map(d => d.visitors), maxDay,
      i => a.series.length <= 14 || i % Math.ceil(a.series.length / 10) === 0 ? a.series[i].date.slice(5) : "",
      i => `${a.series[i].date}: ${a.series[i].visitors} visitors, ${a.series[i].views} page views`)}</section>` : ""}
    <section class="card"><h2>Busiest hours <span class="muted small">(page views, UTC; France is UTC+1)</span></h2>${bars(a.hours, maxHour,
      i => i % 3 === 0 ? String(i) : "", i => `${i}:00–${i}:59 UTC: ${a.hours[i]} page views`)}</section>
    <div class="two-col">${table("Top pages", a.pages, "Page", pageLink)}${table("Where visitors come from", a.referrers, "Website", k => k ? esc(k) : `<span class="muted">Direct or unknown</span>`)}</div>
    <div class="two-col">${share("Devices", a.devices)}${share("Browsers", a.browsers)}</div>
    <div class="two-col">${share("Systems", a.os)}${share("Languages", a.langs)}</div>
    ${a.countries.some(c => c.k) ? share("Countries", a.countries) : ""}
    ${a.campaigns.some(c => c.k) ? table("Campaigns (?ref= or utm_source= links)", a.campaigns, "Source") : ""}
    <section class="card"><h2>Most active IP addresses</h2>
      <p class="muted small">IP addresses are kept for 30 days, then deleted automatically. Click one to see its visits.</p>
      ${a.ips.length ? `<div class="table-wrap"><table class="admin-table"><tr><th>IP address</th><th>Views</th><th>Last visit</th><th>Accounts</th></tr>
      ${a.ips.map(r => `<tr><td><button type="button" class="link-btn" data-ip="${esc(r.ip)}">${esc(r.ip)}</button></td><td>${num(r.views)}</td>
        <td>${seen(String(r.last).replace(" ", "T") + "Z")}</td><td>${r.users ? r.users.split(",").map(u => `<a ${open("u/" + enc(u))}>@${esc(u)}</a>`).join(", ") : "—"}</td></tr>`).join("")}
      </table></div>` : `<p class="muted">Nothing yet.</p>`}</section>
    <section class="card"><h2>Recent visits</h2>
      <form id="visitFilter" class="admin-search"><input name="ip" placeholder="IP address"><input name="path" placeholder="Page contains…">
        <button class="btn small">Filter</button><button type="button" id="visitClear" class="btn small ghost">Clear</button></form>
      <div class="table-wrap"><table class="admin-table visits"><thead><tr><th>When</th><th>Page</th><th>From</th><th>Device</th><th>IP address</th><th>Who</th></tr></thead>
        <tbody id="visitRows"></tbody></table></div>
      <button id="moreVisits" class="btn small block" hidden>Load more</button></section>
    <p class="muted small">These are DogPic's own statistics; search engine robots aren't counted. For more detail (where in the world, how long people stay), see Google Analytics in the Tools tab.</p>`;
  body.querySelectorAll("[data-days]").forEach(b => b.onclick = () => { trafficDays = +b.dataset.days; traffic(body, ctx.newRender()); });
  const f = $("#visitFilter");
  const rows = $("#visitRows");
  const more = $("#moreVisits");
  let offset = 0;
  const load = async reset => {
    if (reset) { offset = 0; rows.innerHTML = `<tr><td colspan="6">${ctx.loading}</td></tr>`; }
    const list = await ctx.store.adminVisits({ ip: f.ip.value.trim(), path: f.path.value.trim(), offset });
    if (reset) rows.innerHTML = list.length ? "" : `<tr><td colspan="6" class="muted">No visits found.</td></tr>`;
    rows.insertAdjacentHTML("beforeend", list.map(v => `<tr>
      <td title="${esc(v.time)}">${seen(v.time)}</td><td>${pageLink(v.path)}</td>
      <td>${v.referrerHost ? `<a href="${esc(v.referrer)}" target="_blank" rel="noopener noreferrer">${esc(v.referrerHost)}</a>` : v.utm ? esc(v.utm) : "—"}</td>
      <td>${esc(v.device)} · ${esc(v.browser)} · ${esc(v.os)}${v.lang ? ` · ${esc(v.lang)}` : ""}${v.country ? ` · ${esc(v.country)}` : ""}</td>
      <td>${v.ip ? `<button type="button" class="link-btn" data-ip="${esc(v.ip)}">${esc(v.ip)}</button>` : `<span class="muted">deleted</span>`}</td>
      <td>${v.username ? `<a ${open("u/" + enc(v.username))}>@${esc(v.username)}</a>` : `<span class="muted small">${esc(v.visitor.slice(0, 6))}</span>`}</td></tr>`).join(""));
    offset += list.length;
    more.hidden = list.length < 100;
  };
  f.onsubmit = e => { e.preventDefault(); load(true).catch(err => toast(err.message)); };
  $("#visitClear").onclick = () => { f.reset(); load(true).catch(err => toast(err.message)); };
  more.onclick = () => load(false).catch(err => toast(err.message));
  body.addEventListener("click", e => {
    const ip = e.target.closest("[data-ip]")?.dataset.ip;
    if (!ip) return;
    f.ip.value = ip;
    load(true).catch(err => toast(err.message));
    f.scrollIntoView({ behavior: "smooth" });
  });
  await load(true);
}

// ---------- Social: the weekly "top dogs" picture for DogPic's own social media ----------
async function social(body, t) {
  const r = await ctx.store.adminSocial();
  if (!ctx.isCurrent(t)) return;
  const { makeWeeklyCard, weeklyCaption } = await import("./sharecard.js?v=24");
  const posts = r.posts.slice(0, 3);
  body.innerHTML = `
    <section class="card">
      <h2>📣 This week's top dogs picture</h2>
      <p class="muted">A ready-to-post picture of the week's 3 most-loved dogs, for DogPic's Instagram, Facebook or TikTok.
        Only photos from members who turned on <em>“Let DogPic feature my photos”</em> in Settings are used
        (${num(r.optedIn)} member${r.optedIn === 1 ? "" : "s"} so far${r.skipped ? `; ${num(r.skipped)} liked photo${r.skipped === 1 ? "" : "s"} this week left out` : ""}).</p>
      ${posts.length ? `
      <div class="seg weekly-format"><button type="button" class="seg-btn" data-f="post" aria-pressed="true">Post (4:5)</button><button type="button" class="seg-btn" data-f="story" aria-pressed="false">Story (9:16)</button></div>
      <div class="share-preview weekly-preview"><span class="spinner"></span></div>
      <p><button id="weeklyDownload" class="btn primary" disabled>⬇️ Download picture</button></p>
      <label>Caption <textarea id="weeklyCaption" rows="9">${esc(weeklyCaption(posts))}</textarea></label>
      <p><button id="weeklyCopy" class="btn">📋 Copy caption</button></p>
      <p class="muted small">Tip: post it on Monday, and mention the winners in the app too. The caption leaves out "@" so Instagram doesn't tag strangers with the same names.</p>`
      : `<p>No liked photos this week from members who agreed to be featured. Ask members to turn it on in Settings, or try again later.</p>`}
    </section>`;
  if (!posts.length) return;
  let format = "post", blob = null;
  const preview = body.querySelector(".weekly-preview");
  const dl = $("#weeklyDownload");
  const draw = async () => {
    dl.disabled = true;
    preview.innerHTML = `<span class="spinner"></span>`;
    try {
      blob = await makeWeeklyCard(posts, format);
      const img = new Image();
      img.alt = "This week's top dogs picture";
      img.src = URL.createObjectURL(blob);
      preview.replaceChildren(img);
      dl.disabled = false;
    } catch (e) { preview.innerHTML = `<p class="muted">Couldn't draw the picture: ${esc(e.message)}</p>`; }
  };
  body.querySelectorAll("[data-f]").forEach(b => b.onclick = () => {
    format = b.dataset.f;
    body.querySelectorAll("[data-f]").forEach(x => x.setAttribute("aria-pressed", String(x === b)));
    draw();
  });
  dl.onclick = () => {
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = `dogpic-top-dogs-${new Date().toISOString().slice(0, 10)}-${format}.jpg`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
  };
  $("#weeklyCopy").onclick = async () => {
    try { await navigator.clipboard.writeText($("#weeklyCaption").value); toast("Caption copied 📋"); } catch { $("#weeklyCaption").select(); }
  };
  await draw();
}

// ---------- Money: affiliate links, donations, DogPic Plus ----------
async function money(body, t) {
  const m = await ctx.store.adminMoney();
  if (!ctx.isCurrent(t)) return;
  const s = m.settings;
  const st = m.stripe;
  const ready = st.secretKey && st.priceId && st.webhookSecret;
  const check = (ok, label) => `<li>${ok ? "✅" : "⬜"} ${label}</li>`;
  body.innerHTML = `
    <section class="card">
      <h2>🛍️ Amazon affiliate links</h2>
      <p class="muted">The <a href="/shop" target="_blank" rel="noopener">shop page</a> and breed pages link to Amazon. With your tracking ID,
        you earn a commission when someone buys. Sign up at <a href="https://partenaires.amazon.fr/" target="_blank" rel="noopener">partenaires.amazon.fr</a>
        (or the Associates programme of your Amazon store).</p>
      <form id="moneyForm" class="settings-form">
        <label>Tracking ID <span class="muted small">(looks like dogpic-21)</span><input name="amazonTag" maxlength="40" value="${esc(s.amazonTag)}" placeholder="dogpic-21"></label>
        <label>Amazon store<select name="amazonDomain">${m.amazonDomains.map(d => `<option${d === s.amazonDomain ? " selected" : ""}>${d}</option>`).join("")}</select></label>
        <h2>🦴 Donation button</h2>
        <p class="muted">A "Buy us a treat" button in the sidebar and on the Plus page. Make a free page at <a href="https://ko-fi.com/" target="_blank" rel="noopener">ko-fi.com</a> or buymeacoffee.com and paste its address.</p>
        <label>Donation page<input name="donateUrl" type="url" maxlength="300" value="${esc(s.donateUrl)}" placeholder="https://ko-fi.com/dogpic"></label>
        <h2>⭐ DogPic Plus price</h2>
        <label>Price shown on the button <span class="muted small">(must match your Stripe price)</span><input name="plusPrice" maxlength="30" value="${esc(s.plusPrice)}"></label>
        <button class="btn primary">Save</button>
      </form>
    </section>
    <section class="card">
      <h2>⭐ DogPic Plus (Stripe) ${ready ? `<span class="status">${st.testMode ? "Test mode" : "Live"}</span>` : `<span class="status warn">Not set up</span>`}</h2>
      <ul class="setup-list">
        ${check(st.secretKey, "Secret key in <code>api/config.php</code> as <code>stripe_secret_key</code>")}
        ${check(st.priceId, "Monthly price ID as <code>stripe_price_id</code>")}
        ${check(st.webhookSecret, "Webhook signing secret as <code>stripe_webhook_secret</code>")}
      </ul>
      <p class="muted small">Webhook address to add in Stripe (Developers → Webhooks), with the events <code>checkout.session.completed</code>,
        <code>customer.subscription.updated</code> and <code>customer.subscription.deleted</code>:<br><code class="copyable">${esc(st.webhookUrl)}</code></p>
      <h3>Supporters (${m.supporters.length})</h3>
      ${m.supporters.length ? `<ul class="admin-links">${m.supporters.map(u => `<li><a ${open("u/" + enc(u.username || ""))}><strong>@${esc(u.username || "?")}</strong></a>
        <span class="muted small">${esc(u.email)} · until ${day(u.until)} · ${u.paid ? "paid" : "free"}</span></li>`).join("")}</ul>`
        : `<p class="muted">No supporters yet. You can also give Plus for free from the Users tab.</p>`}
    </section>`;
  ctx.onSubmit($("#moneyForm"), "Saving…", async f => {
    await ctx.store.adminSaveMoney({ amazonTag: f.amazonTag.value.trim(), amazonDomain: f.amazonDomain.value, donateUrl: f.donateUrl.value.trim(), plusPrice: f.plusPrice.value.trim() });
    toast("Saved ✅ Reload the site to see the changes.");
    money(body, t);
  });
}

// ---------- Contests ----------
async function contests(body, t) {
  const { active, upcoming, past } = await ctx.store.listContests();
  if (!ctx.isCurrent(t)) return;
  const all = [...active, ...upcoming, ...past];
  const today = new Date().toISOString().slice(0, 10);
  const inWeek = new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 10);
  body.innerHTML = `
    <section class="card">
      <h2 id="contestFormTitle">➕ New contest</h2>
      <p class="muted">A contest runs between two dates (UTC). People enter by posting a photo and choosing the contest.
        The most-liked photo when it ends wins. A sponsor (a pet shop, groomer, brand…) can pay you or give the prize.</p>
      <form id="contestForm" class="settings-form">
        <input type="hidden" name="id">
        <label>Title<input name="title" maxlength="80" required placeholder="Cutest puppy of January"></label>
        <label>Description <span class="muted small">(optional)</span><textarea name="description" maxlength="600" rows="3" placeholder="Show us your puppy under 1 year old!"></textarea></label>
        <label>Prize <span class="muted small">(optional)</span><input name="prize" maxlength="120" placeholder="A €30 voucher from Happy Paws"></label>
        <label>Sponsor name <span class="muted small">(optional)</span><input name="sponsorName" maxlength="80" placeholder="Happy Paws pet shop"></label>
        <label>Sponsor website <span class="muted small">(optional)</span><input name="sponsorUrl" type="url" maxlength="300" placeholder="https://…"></label>
        <div class="two-inputs"><label>Starts<input name="startsOn" type="date" required value="${today}"></label>
          <label>Ends<input name="endsOn" type="date" required value="${inWeek}"></label></div>
        <p class="admin-actions"><button class="btn primary">Save contest</button> <button type="button" id="contestReset" class="btn ghost" hidden>Cancel editing</button></p>
      </form>
    </section>
    <h2>All contests</h2>
    <div class="admin-list">${all.length ? all.map(c => `
      <section class="card admin-user"><div class="admin-info">
        <strong><a ${open("contest/" + enc(c.id))}>🏆 ${esc(c.title)}</a></strong> <span class="status${c.status === "active" ? "" : " warn"}">${c.status}</span>
        <p class="muted small">${esc(c.startsOn)} → ${esc(c.endsOn)} · ${c.entries} entries${c.prize ? ` · 🎁 ${esc(c.prize)}` : ""}${c.sponsorName ? ` · sponsor: ${esc(c.sponsorName)}` : ""}</p>
        ${c.winner ? `<p class="small">👑 Winner: <a ${open("p/" + enc(c.winner.id))}>${esc(c.winner.dogName)}</a> by
          <a ${open("u/" + enc(c.winner.username))}>@${esc(c.winner.username)}</a> (❤️ ${c.winner.likes}). Contact them from the Users tab to send the prize.</p>` : ""}
        <div class="admin-actions"><button class="btn small" data-edit="${esc(c.id)}">✏️ Edit</button>
          <button class="btn small danger" data-del="${esc(c.id)}">🗑️ Delete</button></div>
      </div></section>`).join("") : `<section class="card center"><p>No contests yet.</p></section>`}</div>`;
  const form = $("#contestForm");
  const reset = () => { form.reset(); form.id.value = ""; form.startsOn.value = today; form.endsOn.value = inWeek; $("#contestFormTitle").textContent = "➕ New contest"; $("#contestReset").hidden = true; };
  $("#contestReset").onclick = reset;
  body.querySelectorAll("[data-edit]").forEach(b => b.onclick = () => {
    const c = all.find(x => x.id === b.dataset.edit);
    for (const k of ["id", "title", "description", "prize", "sponsorName", "sponsorUrl", "startsOn", "endsOn"]) form[k].value = c[k] || "";
    $("#contestFormTitle").textContent = "✏️ Edit contest";
    $("#contestReset").hidden = false;
    form.scrollIntoView({ behavior: "smooth" });
  });
  body.querySelectorAll("[data-del]").forEach(b => b.onclick = async () => {
    const r = await ctx.ask({ title: "Delete this contest?", html: "<p>The photos stay on DogPic; they just leave the contest.</p>",
      actions: [{ label: "Delete", value: "yes", kind: "danger" }, { label: "Cancel", value: "" }] });
    if (r.value !== "yes") return;
    try { await ctx.store.adminDeleteContest(b.dataset.del); toast("Contest deleted"); contests(body, t); } catch (e) { toast(e.message); }
  });
  ctx.onSubmit(form, "Saving…", async f => {
    await ctx.store.adminSaveContest(Object.fromEntries(["id", "title", "description", "prize", "sponsorName", "sponsorUrl", "startsOn", "endsOn"].map(k => [k, f[k].value.trim()])));
    toast("Contest saved 🏆");
    contests(body, t);
  });
}

async function tools(body) {
  const links = [
    ["Google Analytics", "https://analytics.google.com/", "Visitors, pages and where people come from"],
    ["Google Search Console", "https://search.google.com/search-console", "How DogPic shows up on Google"],
    ["Google AdSense", "https://adsense.google.com/", "Ad earnings"],
    ["Google Tag Manager", "https://tagmanager.google.com/", "Analytics tags"],
    ["Google Cloud (sign-in)", "https://console.cloud.google.com/auth/clients", "Sign in with Google settings"],
    ["Hostinger", "https://hpanel.hostinger.com/", "Hosting, database and email"],
    ["Stripe", "https://dashboard.stripe.com/", "DogPic Plus payments and payouts"],
    ["Amazon Associates", "https://partenaires.amazon.fr/", "Affiliate earnings"],
  ];
  body.innerHTML = `
    <section class="card admin-starter">
      <h2>🐶 Starter photos</h2>
      <p class="muted">Posts any new photos in the site's <code>starter</code> folder from the official <strong>@dogpic</strong> account.
        This also happens automatically, so you rarely need it.</p>
      <button id="starterBtn" class="btn primary">Post starter photos</button>
    </section>
    <section class="card">
      <h2>🔗 Your dashboards</h2>
      <ul class="admin-links">${links.map(([name, url, sub]) =>
        `<li><a href="${url}" target="_blank" rel="noopener"><strong>${name}</strong></a><span class="muted small">${sub}</span></li>`).join("")}</ul>
    </section>`;
  $("#starterBtn").onclick = async e => {
    const btn = e.currentTarget;
    btn.disabled = true;
    btn.textContent = "Posting…";
    try {
      const n = await ctx.store.adminStarter();
      toast(n === 1 ? "Starter photo posted 🎉" : `Posted ${n} starter photos 🎉`);
    } catch (err) { toast(err.message); }
    btn.disabled = false;
    btn.textContent = "Post starter photos";
  };
}
