// js/notifications.js
// The 🔔 page (#/notifications): who loved, commented on or mentioned you. Opening it marks everything as read.
import { esc, avatar, timeAgo, toast, sized } from "./utils.js?v=24";

const enc = encodeURIComponent;

export async function renderNotificationsPage(ctx) {
  const { view, store, loading } = ctx;
  const t = ctx.newRender();
  document.title = "Notifications · DogPic";
  if (!ctx.me?.username) { sessionStorage.setItem("dp_after", "#/notifications"); return ctx.go("login"); }
  if (!store.listNotifications) { view.innerHTML = ctx.errorBox("Notifications are only available on the live site."); return; }
  view.innerHTML = `<h1>🔔 Notifications</h1>${loading}`;
  let items = await store.listNotifications(0);
  if (!ctx.isCurrent(t)) return;
  view.innerHTML = `
    <div class="settings-head"><h1>🔔 Notifications</h1><a class="btn small" href="#/settings">Email settings</a></div>
    <ul id="notifList" class="card notif-list"></ul>
    <button id="moreNotifs" class="btn small block" hidden>Show older</button>`;
  const list = view.querySelector("#notifList");
  const more = view.querySelector("#moreNotifs");
  let offset = 0;
  const add = rows => {
    list.insertAdjacentHTML("beforeend", group(rows).map(item).join(""));
    offset += rows.length;
    more.hidden = rows.length < 40;
  };
  if (!items.length) {
    list.outerHTML = `<section class="card center"><p class="big-emoji">🐾</p>
      <p>Nothing yet. When people love or comment on your dog's photos, you'll see it here.</p>
      <a class="btn primary" href="#/new">Share a photo</a></section>`;
  } else {
    add(items);
  }
  more.onclick = async () => {
    try { add(await store.listNotifications(offset)); } catch (e) { toast(e.message); }
  };
  // Everything on screen has now been seen.
  if (items.some(n => !n.read)) {
    try { await store.markNotificationsRead(); } catch { /* not important */ }
  }
  ctx.showUnread(0);
}

// Several unread (or several read) likes on the same photo become one line: "@a, @b and 3 others loved Rex's photo".
function group(rows) {
  const out = [];
  const likes = new Map();
  for (const n of rows) {
    if (n.type === "like" && n.postId) {
      const key = `${n.postId}|${n.read}`;
      const g = likes.get(key);
      if (g) { if (!g.users.includes(n.username)) g.users.push(n.username); continue; }
      const entry = { ...n, users: [n.username] };
      likes.set(key, entry);
      out.push(entry);
    } else {
      out.push({ ...n, users: [n.username] });
    }
  }
  return out;
}

function who(users) {
  const name = u => `<strong>@${esc(u)}</strong>`;
  if (users.length === 1) return name(users[0]);
  if (users.length === 2) return `${name(users[0])} and ${name(users[1])}`;
  const rest = users.length - 2;
  return `${name(users[0])}, ${name(users[1])} and ${rest} other${rest === 1 ? "" : "s"}`;
}

function item(n) {
  const dog = n.dogName ? `<strong>${esc(n.dogName)}</strong>` : "your dog";
  const quote = n.text ? ` <span class="notif-quote">“${esc(n.text)}”</span>` : "";
  const text = {
    like: `${who(n.users)} loved ${dog}'s photo ❤️`,
    comment: `${who(n.users)} commented on ${dog}:${quote}`,
    mention: `${who(n.users)} mentioned you:${quote}`,
    follow: `${who(n.users)} started following you 🐾`,
    win: `🏆 ${n.dogName ? dog : "Your dog"}'s photo won! Congratulations from the DogPic team`,
    birthday: `🎂 Happy birthday ${dog}! Share a birthday photo today`,
    invite: `🎉 ${who(n.users)}, who joined from your invite, shared their first dog: ${dog}!`,
  }[n.type] || `${who(n.users)} interacted with you`;
  const href = n.type === "birthday" ? "#/new" : n.postId ? `#/p/${enc(n.postId)}` : `#/u/${enc(n.username)}`;
  return `<li class="notif${n.read ? "" : " unread"}">
    <a href="${href}">
      ${avatar(n.username, 40, n.avatar)}
      <span class="notif-text">${text}<span class="muted small">${timeAgo(n.createdAt)}</span></span>
      ${n.image ? `<img class="notif-thumb" src="${esc(sized(n.image, 400))}" alt="" loading="lazy">` : ""}
    </a></li>`;
}
