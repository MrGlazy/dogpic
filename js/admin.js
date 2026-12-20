// js/admin.js
// Admin dashboard at dogpic.net/adminaccess/1: overview numbers, every user, photo and comment,
// reports and tools. Only DogPic admins (the emails in api/config.php) get any data: the server checks every request.
import { $, esc, avatar, toast, timeAgo, sized } from "./utils.js?v=18";

const TABS = [
  ["overview", "📊 Overview"], ["users", "👥 Users"], ["photos", "📸 Photos"],
  ["comments", "💬 Comments"], ["reports", "🚩 Reports"], ["tools", "🧰 Tools"],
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
      `<button type="button" class="seg-btn" data-tab="${k}" aria-selected="${k === tab}">${label}</button>`).join("")}</nav>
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
    await { overview, users, photos, comments, reports, tools }[tab](body, t);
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
        ${safe ? "" : `<button class="btn small danger" data-a="delete">🗑️ Delete account</button>`}
      </div>
    </div>`;
  row.querySelectorAll("[data-a]").forEach(b => b.onclick = async () => {
    const a = b.dataset.a;
    const who = u.username ? "@" + u.username : u.email;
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
async function tools(body) {
  const links = [
    ["Google Analytics", "https://analytics.google.com/", "Visitors, pages and where people come from"],
    ["Google Search Console", "https://search.google.com/search-console", "How DogPic shows up on Google"],
    ["Google AdSense", "https://adsense.google.com/", "Ad earnings"],
    ["Google Tag Manager", "https://tagmanager.google.com/", "Analytics tags"],
    ["Google Cloud (sign-in)", "https://console.cloud.google.com/auth/clients", "Sign in with Google settings"],
    ["Hostinger", "https://hpanel.hostinger.com/", "Hosting, database and email"],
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
