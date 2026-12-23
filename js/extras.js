// js/extras.js
// Pages loaded only when opened: ⭐ DogPic Plus (#/plus), contests (#/contests, #/contest/3)
// and the printable QR poster (#/poster, #/poster/username).
import { CONFIG } from "./config.js?v=24";
import { $, esc, avatar, toast, sized } from "./utils.js?v=24";
import { adSlot } from "./ads.js?v=24";

const enc = encodeURIComponent;
const longDate = d => new Date(d + (d.length === 10 ? "T00:00:00Z" : "")).toLocaleDateString(undefined, { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });

// ---------- ⭐ DogPic Plus ----------
export async function renderPlusPage(ctx, query) {
  const { view, store } = ctx;
  const t = ctx.newRender();
  document.title = "DogPic Plus · Support DogPic";
  view.innerHTML = ctx.loading;
  if (!store.plusInfo) { view.innerHTML = ctx.errorBox("DogPic Plus is only available on the live site."); return; }
  let info = await store.plusInfo();
  // Back from the payment page: Stripe tells our server a few seconds later, so check again for a little while.
  if (query.get("welcome") && !info.isPlus) {
    view.innerHTML = `<section class="card center"><p class="big-emoji">⭐</p><h1>Thank you!</h1><p>We're confirming your payment…</p>${ctx.loading}</section>`;
    for (let i = 0; i < 10 && !info.isPlus; i++) {
      await new Promise(r => setTimeout(r, 2000));
      if (!ctx.isCurrent(t)) return;
      info = await store.plusInfo();
    }
  }
  if (info.isPlus && !ctx.me?.plus) await ctx.reloadSession();
  if (!ctx.isCurrent(t)) return;
  const donate = store.money?.donateUrl;
  const perks = [
    ["⭐", "A supporter star", "Shown next to your name on your photos and your profile."],
    ["🚫", "No ads", "Browse DogPic without any ads."],
    ["✨", "A golden profile", "Your profile photo gets a golden frame."],
    ["💛", "Keep DogPic free", "You help pay for the server and keep DogPic free for every dog lover."],
  ];
  let action;
  if (info.isPlus) {
    action = `<p class="plus-thanks">You're a DogPic Plus supporter${info.until ? ` until <strong>${esc(longDate(info.until))}</strong>` : ""}. Thank you! 💛</p>
      ${info.canManage ? `<p class="muted small">Your subscription renews automatically. You can cancel or change your card any time.</p>
        <button id="manage" class="btn">Manage my subscription</button>` : ""}`;
  } else if (info.enabled) {
    action = ctx.me?.username
      ? `<button id="subscribe" class="btn primary big-btn">Become a supporter · ${esc(info.price)}</button>
         <p class="muted small">Secure payment by Stripe. Cancel any time: Plus stays on until the end of the month you paid for.</p>`
      : `<a class="btn primary big-btn" href="#/signup">Create a free account to join</a>
         <p class="muted small">Already have one? <a href="#/login">Log in</a></p>`;
  } else {
    action = `<p class="plus-soon">DogPic Plus is coming soon.</p>`;
  }
  view.innerHTML = `
    <section class="card plus-hero">
      <p class="eyebrow">Support DogPic</p>
      <h1>⭐ DogPic Plus</h1>
      <p>DogPic is free and made by a small team. Supporters keep it running, and get a few nice extras.</p>
      <ul class="plus-perks">${perks.map(([e, h, p]) => `<li><span aria-hidden="true">${e}</span><div><strong>${h}</strong><p class="muted">${p}</p></div></li>`).join("")}</ul>
      <div class="plus-action">${action}</div>
      ${info.supporters > 2 ? `<p class="muted small">${info.supporters} dog lovers already support DogPic.</p>` : ""}
    </section>
    ${donate ? `<section class="card center">
      <h2>🦴 Prefer a one-off thank you?</h2>
      <p class="muted">Buy us a treat: any amount helps.</p>
      <a class="btn" href="${esc(donate)}" target="_blank" rel="noopener">Buy us a treat</a></section>` : ""}
    <section class="card center">
      <h2>🛍️ Shopping for your dog anyway?</h2>
      <p class="muted">Our shop page has gear ideas with a tip for each.</p>
      <a class="btn" href="/shop">See the gear we like</a></section>`;
  if (query.get("welcome") && info.isPlus) toast("Welcome to DogPic Plus! ⭐");
  const go = async (btn, getUrl) => {
    btn.disabled = true;
    try { location.href = await getUrl(); } catch (e) { toast(e.message); btn.disabled = false; }
  };
  $("#subscribe")?.addEventListener("click", e => go(e.currentTarget, () => store.plusCheckout()));
  $("#manage")?.addEventListener("click", e => go(e.currentTarget, () => store.plusPortal()));
}

// ---------- 🏆 Contests ----------
function contestCard(c) {
  const ends = c.status === "active" ? `Ends ${esc(longDate(c.endsOn))}` : c.status === "upcoming" ? `Starts ${esc(longDate(c.startsOn))}` : `Ended ${esc(longDate(c.endsOn))}`;
  return `<a class="card contest-card ${c.status}" href="#/contest/${enc(c.id)}">
    <span class="contest-status">${c.status === "active" ? "🟢 Open now" : c.status === "upcoming" ? "🗓️ Coming soon" : "🏁 Finished"}</span>
    <strong class="contest-title">🏆 ${esc(c.title)}</strong>
    ${c.prize ? `<span>🎁 Prize: ${esc(c.prize)}</span>` : ""}
    ${c.sponsorName ? `<span class="muted small">Sponsored by ${esc(c.sponsorName)}</span>` : ""}
    <span class="muted small">${ends} · ${c.entries} ${c.entries === 1 ? "entry" : "entries"}</span>
    ${c.winner ? `<span class="small">👑 Winner: ${esc(c.winner.dogName)} (@${esc(c.winner.username)})</span>` : ""}
  </a>`;
}

export async function renderContestsPage(ctx) {
  const { view, store } = ctx;
  const t = ctx.newRender();
  document.title = "Dog photo contests · DogPic";
  view.innerHTML = `<h1>🏆 Contests</h1>${ctx.loading}`;
  if (!store.listContests) { view.innerHTML = ctx.errorBox("Contests are only available on the live site."); return; }
  const { active, upcoming, past } = await store.listContests();
  if (!ctx.isCurrent(t)) return;
  const block = (title, list) => list.length ? `<h2>${title}</h2><div class="contest-grid">${list.map(contestCard).join("")}</div>` : "";
  view.innerHTML = `<h1>🏆 Contests</h1>
    <p class="muted">Special photo contests with prizes, often with a sponsor. The most-loved photo when the contest ends wins.</p>
    ${active.length + upcoming.length + past.length ? "" : `<section class="card center"><p class="big-emoji">🏆</p>
      <p>No contests right now. Meanwhile, there's a <a href="#/challenge">photo challenge every day</a>!</p></section>`}
    ${block("Open now", active)}${block("Coming soon", upcoming)}${block("Past winners", past)}
    <p class="muted small">Run a pet business and want to sponsor a contest? <a href="contact.html">Get in touch</a>.</p>`;
}

export async function renderContestPage(ctx, id) {
  const { view, store } = ctx;
  const t = ctx.newRender();
  view.innerHTML = ctx.loading;
  const c = store.getContest ? await store.getContest(id) : null;
  if (!ctx.isCurrent(t)) return;
  if (!c) { view.innerHTML = ctx.errorBox("We couldn't find that contest."); return; }
  document.title = `${c.title} · DogPic contest`;
  const sponsor = c.sponsorName
    ? `<p class="contest-sponsor">Sponsored by ${c.sponsorUrl
        ? `<a href="${esc(c.sponsorUrl)}" target="_blank" rel="sponsored noopener">${esc(c.sponsorName)}</a>` : `<strong>${esc(c.sponsorName)}</strong>`}</p>` : "";
  const when = c.status === "active" ? `Open until ${esc(longDate(c.endsOn))} (end of the day, UTC)`
    : c.status === "upcoming" ? `Opens ${esc(longDate(c.startsOn))}` : `Ended ${esc(longDate(c.endsOn))}`;
  view.innerHTML = `
    <a class="back" href="#/contests">← All contests</a>
    <section class="card challenge-hero contest-hero">
      <p class="eyebrow">${c.status === "active" ? "Photo contest · open now" : c.status === "upcoming" ? "Photo contest · coming soon" : "Photo contest · finished"}</p>
      <h1>🏆 ${esc(c.title)}</h1>
      ${c.description ? `<p class="contest-desc">${esc(c.description)}</p>` : ""}
      ${c.prize ? `<p class="contest-prize">🎁 Prize: <strong>${esc(c.prize)}</strong></p>` : ""}
      ${sponsor}
      <p class="muted">${when} · ${c.entries} ${c.entries === 1 ? "entry" : "entries"}</p>
      ${c.status === "active" ? `<a class="btn primary" href="#/new/${enc(c.id)}">Enter with a photo</a>` : ""}
      <p class="muted small">How it works: post a photo and pick this contest. The photo with the most likes when the contest ends wins. One prize per contest; we'll contact the winner by email.</p>
    </section>
    ${c.winner ? `<h2>👑 The winner</h2><div id="winner"></div>` : ""}
    <h2>${c.status === "ended" ? "All entries" : "Entries so far"} <span class="muted small">(most-loved first)</span></h2>
    <div id="entries" class="feed">${ctx.loading}</div>`;
  const entries = await store.listPosts({ contestId: c.id, sort: "top", limit: 60 });
  const liked = await store.likedSet([...entries.map(p => p.id), ...(c.winner ? [c.winner.id] : [])]);
  if (!ctx.isCurrent(t)) return;
  if (c.winner) $("#winner").append(ctx.postCard(c.winner, liked.has(c.winner.id)));
  const box = $("#entries");
  box.innerHTML = entries.length ? "" : `<section class="card center"><p>No entries yet. ${c.status === "active" ? "Be the first!" : ""}</p></section>`;
  entries.forEach((p, i) => {
    box.append(ctx.postCard(p, liked.has(p.id)));
    if ((i + 1) % CONFIG.adEvery === 0) box.append(adSlot("feed"));
  });
}

// The banner at the top of the feed when a contest is open (empty otherwise).
export async function contestStrip(store) {
  if (!store.listContests) return "";
  try {
    const { active } = await store.listContests();
    return active.slice(0, 2).map(c => `<a class="card challenge-strip contest-strip" href="#/contest/${enc(c.id)}">
      <span>🏆 Contest: <strong>${esc(c.title)}</strong>${c.prize ? ` · 🎁 ${esc(c.prize)}` : ""}</span><span class="go">Enter →</span></a>`).join("");
  } catch { return ""; }
}

// ---------- 📄 Printable QR poster ----------
export async function renderPosterPage(ctx, username) {
  const { view } = ctx;
  ctx.newRender();
  document.title = "Printable poster · DogPic";
  const forUser = /^[a-z0-9_]{3,20}$/.test(username || "") ? username : "";
  const url = forUser ? `${CONFIG.siteUrl}/#/u/${enc(forUser)}` : `${CONFIG.siteUrl}/?ref=poster`;
  const { default: qrcode } = await import("./vendor/qrcode.js?v=24");
  const qr = qrcode(0, "M");
  qr.addData(url);
  qr.make();
  const svg = qr.createSvgTag({ cellSize: 8, margin: 2, scalable: true }).replace("<svg ", '<svg role="img" aria-label="QR code" ');
  view.innerHTML = `
    <section class="card poster-tools no-print">
      <h1>📄 Printable poster</h1>
      <p>Print it for the vet, the groomer, the dog park noticeboard or your local pet shop (with their OK). People scan the code with their phone camera and land on ${forUser ? `your profile` : "DogPic"}.</p>
      <div class="seg poster-kind">
        <a class="seg-btn" href="#/poster" ${!forUser ? `aria-current="page"` : ""}>DogPic poster</a>
        ${ctx.me?.username ? `<a class="seg-btn" href="#/poster/${enc(ctx.me.username)}" ${forUser === ctx.me.username ? `aria-current="page"` : ""}>My profile poster</a>` : ""}
      </div>
      <p><button id="printPoster" class="btn primary">🖨️ Print or save as PDF</button></p>
    </section>
    <article class="poster" aria-label="Poster preview">
      <p class="poster-logo"><img src="favicon.svg" alt="" width="54" height="54"> DogPic</p>
      <h2>${forUser ? `Follow @${esc(forUser)}<br>on DogPic!` : "Show us your dog!"}</h2>
      <p class="poster-sub">${forUser ? "Daily dog photos. Scan to see them all 🐶" : "Share your dog's best photos, enter the daily photo challenge and meet dogs of every breed. It's free 🐶"}</p>
      <div class="poster-qr">${svg}</div>
      <p class="poster-scan">📱 Scan with your phone camera</p>
      <p class="poster-url">${esc(url.replace(/^https:\/\//, "").replace("/?ref=poster", ""))}</p>
    </article>`;
  $("#printPoster").onclick = () => window.print();
}

// ---------- 👣 Followers / following list ----------
export async function showFollows(ctx, username, type) {
  const users = await ctx.store.listFollows(username, type);
  const title = type === "following" ? `@${username} follows` : `@${username}'s followers`;
  const html = users.length
    ? `<ul class="follow-list">${users.map(u => `<li><a href="#/u/${enc(u.username)}">${avatar(u.username, 34, u.avatar)}
        <span><strong>${esc(u.displayName || "@" + u.username)}</strong>${u.plus ? ' <span class="plus-tag" title="DogPic Plus supporter">⭐</span>' : ""}
        ${u.displayName ? `<span class="muted small">@${esc(u.username)}</span>` : ""}</span></a></li>`).join("")}</ul>`
    : `<p class="muted">${type === "following" ? "Not following anyone yet." : "No followers yet."}</p>`;
  const d = document.getElementById("dlg");
  const done = ctx.ask({ title, html, actions: [{ label: "Close", value: "" }] });
  d.querySelectorAll(".follow-list a").forEach(a => a.addEventListener("click", () => d.close()));
  await done;
}

// ---------- Dog profile (#/d/ID) ----------
export async function renderDogPage(ctx, id) {
  const { view, store, loading } = ctx;
  const t = ctx.newRender();
  view.innerHTML = loading;
  const res = await store.getDog(id);
  if (!ctx.isCurrent(t)) return;
  if (!res?.dog) { view.innerHTML = ctx.errorBox("We couldn't find that dog."); return; }
  const { dog, posts, canEdit } = res;
  document.title = `${dog.name} the ${dog.breed} · DogPic`;
  const sexWord = dog.sex === "girl" ? "♀ Girl" : dog.sex === "boy" ? "♂ Boy" : "";
  const bday = dog.birthday ? new Date(dog.birthday + "T00:00:00Z").toLocaleDateString(undefined, { day: "numeric", month: "long", timeZone: "UTC" }) : "";
  const isBirthday = dog.birthday && dog.birthday.slice(5) === new Date().toISOString().slice(5, 10);
  view.innerHTML = `
    <section class="card dog-head">
      ${dog.cover ? `<img class="dog-cover" src="${esc(sized(dog.cover, 400))}" alt="${esc(dog.name)}">` : `<span class="dog-cover dog-card-blank">🐶</span>`}
      <div class="dh-main">
        <h1>${esc(dog.name)}${isBirthday ? " 🎂" : ""}</h1>
        <p><a class="tag" href="#/breed/${encodeURIComponent(dog.breed)}">${esc(dog.breed)}</a>
          ${sexWord ? `<span class="muted">${sexWord}</span>` : ""}
          ${dog.birthday ? `<span class="muted"> · ${esc(ctx.dogAge(dog.birthday))} · 🎂 ${esc(bday)}</span>` : ""}</p>
        ${isBirthday ? `<p class="dog-bday">🎉 It's ${esc(dog.name)}'s birthday today!</p>` : ""}
        ${dog.bio ? `<p class="ph-bio">${esc(dog.bio)}</p>` : ""}
        <p class="muted">with <a href="#/u/${encodeURIComponent(dog.owner.username)}">${avatar(dog.owner.username, 22, dog.owner.avatar)} @${esc(dog.owner.username)}</a>
          · ${dog.photos} photo${dog.photos === 1 ? "" : "s"} · ❤️ ${dog.likes}</p>
      </div>
      <div class="ph-actions">
        <button id="shareDog" class="btn small">📤 Share</button>
        ${canEdit ? `<a class="btn small primary" href="#/new?dog=${encodeURIComponent(dog.id)}">📸 Add a photo</a>
          <button id="editDog" class="btn small">✏️ Edit</button>` : ""}
      </div>
    </section>
    ${canEdit ? `<section class="card form-card" id="dogEdit" hidden>
      <h2>Edit ${esc(dog.name)}'s profile</h2>
      <form id="dogForm">
        <label>Name<input name="name" maxlength="40" required value="${esc(dog.name)}"></label>
        <label>Breed<input name="breed" list="dogBreedList" maxlength="60" required value="${esc(dog.breed)}"></label>
        <datalist id="dogBreedList"></datalist>
        <label>Birthday <span class="muted">(optional; we'll remind you on the day 🎂)</span><input name="birthday" type="date" max="${new Date().toISOString().slice(0, 10)}" min="1990-01-01" value="${esc(dog.birthday || "")}"></label>
        <label>Girl or boy? <select name="sex"><option value="">Rather not say</option>
          <option value="girl"${dog.sex === "girl" ? " selected" : ""}>Girl</option><option value="boy"${dog.sex === "boy" ? " selected" : ""}>Boy</option></select></label>
        <label>About ${esc(dog.name)} <span class="muted">(optional)</span><textarea name="bio" maxlength="300" rows="3" placeholder="Favourite toy, best trick, funniest habit…">${esc(dog.bio)}</textarea></label>
        <p class="muted small">Changing the name or breed updates all of ${esc(dog.name)}'s photos.</p>
        <button class="btn primary">Save</button> <button type="button" class="btn ghost" id="dogCancel">Cancel</button>
      </form></section>` : ""}
    <h2>Photos of ${esc(dog.name)}</h2>
    <div class="grid">${posts.length ? ctx.thumbGrid(posts) : `<p class="muted">No photos yet.</p>`}</div>`;
  $("#shareDog").onclick = async () => {
    const url = `${CONFIG.siteUrl}/dogs/${encodeURIComponent(dog.id)}`;
    if (navigator.share) { try { await navigator.share({ title: `${dog.name} the ${dog.breed}`, text: `Meet ${dog.name} on DogPic 🐶`, url }); } catch { /* cancelled */ } return; }
    try { await navigator.clipboard.writeText(url); toast("Link copied 📋"); } catch { toast(url); }
  };
  if (!canEdit) return;
  const box = $("#dogEdit");
  $("#editDog").onclick = async () => {
    box.hidden = !box.hidden;
    if (!box.hidden) {
      box.scrollIntoView({ behavior: "smooth", block: "start" });
      try { const { BREEDS } = await import("./breeds.js?v=24"); $("#dogBreedList").innerHTML = BREEDS.map(b => `<option value="${esc(b)}">`).join(""); } catch { /* optional */ }
    }
  };
  $("#dogCancel").onclick = () => { box.hidden = true; };
  $("#dogForm").onsubmit = async e => {
    e.preventDefault();
    const f = e.target;
    const btn = f.querySelector(".primary");
    btn.disabled = true;
    try {
      await store.updateDog({ id: dog.id, name: f.name.value.trim(), breed: f.breed.value.trim(), birthday: f.birthday.value, sex: f.sex.value, bio: f.bio.value.trim() });
      toast("Saved 🐾");
      renderDogPage(ctx, id);
    } catch (err) { toast(err.message); btn.disabled = false; }
  };
}

// ---------- Invite friends (#/invite) ----------
export async function renderInvitePage(ctx) {
  const { view, store, loading } = ctx;
  const me = ctx.me;
  if (!me?.username) { ctx.go("login"); return; }
  const t = ctx.newRender();
  document.title = "Invite friends · DogPic";
  view.innerHTML = loading;
  const [{ count, friends }, { shareButtonsHtml, tagUrl }, { default: qrcode }] = await Promise.all([
    store.listInvites(), import("./sharecard.js?v=24"), import("./vendor/qrcode.js?v=24"),
  ]);
  if (!ctx.isCurrent(t)) return;
  const link = `${CONFIG.siteUrl}/?ref=${encodeURIComponent(me.username)}`;
  const qr = qrcode(0, "M");
  qr.addData(tagUrl(link, "", "qr"));
  qr.make();
  const goals = [[1, "🤝", "Friend Finder"], [5, "📣", "Ambassador"]];
  view.innerHTML = `
    <section class="card invite-hero">
      <p class="big-emoji">🤝</p>
      <h1>Invite your dog-loving friends</h1>
      <p>Share your link. When a friend joins and posts their first dog, you'll get a 🔔 and move closer to the invite badges.</p>
      <div class="invite-link"><input id="inviteLink" readonly value="${esc(link)}" aria-label="Your invite link"><button id="copyInvite" class="btn primary">Copy</button></div>
      ${shareButtonsHtml(link, "Come and share your dog on DogPic 🐶 It's free!", "", "")}
      ${navigator.share ? `<p><button id="nativeShare" class="btn">📤 More ways to share</button></p>` : ""}
    </section>
    <section class="card">
      <h2>Your invite badges</h2>
      <div class="badges">${goals.map(([goal, emoji, name]) => `
        <div class="badge${count >= goal ? " earned" : ""}"><span class="b-emoji" aria-hidden="true">${emoji}</span><strong>${name}</strong>
          <span class="muted small">${goal === 1 ? "1 friend shares their dog" : `${goal} friends share their dogs`}</span>
          ${count >= goal ? `<span class="small got">Unlocked</span>` : `<span class="bar"><span style="width:${Math.round(count / goal * 100)}%"></span></span><span class="muted small">${count} / ${goal}</span>`}</div>`).join("")}</div>
    </section>
    <section class="card">
      <h2>Friends who joined <span class="muted">${friends.length}</span></h2>
      ${friends.length ? `<ul class="invite-friends">${friends.map(f => `<li><a href="#/u/${encodeURIComponent(f.username)}">${avatar(f.username, 32, f.avatar)} @${esc(f.username)}</a>
        <span class="muted small">${f.posted ? "🐾 shared a dog" : "joined, no dog yet"}</span></li>`).join("")}</ul>`
        : `<p class="muted">Nobody yet. Send your link to a friend with a dog!</p>`}
    </section>
    <section class="card invite-qr">
      <h2>In person?</h2>
      <p class="muted small">Let a friend scan this with their phone camera at the park.</p>
      ${qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true }).replace("<svg ", '<svg role="img" aria-label="QR code for your invite link" ')}
      <p><a class="btn small" href="#/poster/${encodeURIComponent(me.username)}">📄 Print a poster</a></p>
    </section>`;
  $("#copyInvite").onclick = async () => {
    try { await navigator.clipboard.writeText(tagUrl(link, "", "link")); toast("Invite link copied 📋"); }
    catch { $("#inviteLink").select(); }
  };
  $("#nativeShare")?.addEventListener("click", async () => {
    try { await navigator.share({ title: "DogPic", text: "Come and share your dog on DogPic 🐶", url: tagUrl(link, "", "share") }); } catch { /* cancelled */ }
  });
}
