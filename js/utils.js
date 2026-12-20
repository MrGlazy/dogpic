// js/utils.js
export const $ = (sel, root = document) => root.querySelector(sel);

const ESC = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" };
// Every piece of user-written text goes through esc() before it touches innerHTML.
export const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ESC[c]);

export function timeAgo(iso) {
  const s = (Date.now() - new Date(iso).getTime()) / 1000;
  if (s < 60) return "just now";
  const units = [["y", 31536000], ["mo", 2592000], ["w", 604800], ["d", 86400], ["h", 3600], ["m", 60]];
  for (const [u, n] of units) if (s >= n) return `${Math.floor(s / n)}${u} ago`;
  return "just now";
}

// Days are UTC so the daily challenge flips at the same moment for everyone.
export const dayKey = (d = new Date()) => d.toISOString().slice(0, 10);
export function utcDayStart(offsetDays = 0) {
  const d = new Date();
  d.setUTCHours(0, 0, 0, 0);
  d.setUTCDate(d.getUTCDate() + offsetDays);
  return d.toISOString();
}

// A smaller copy of an uploaded photo (400 or 800 px wide); other images are returned unchanged.
export const sized = (src, w) => /^\/?uploads\/\d{4}\/\d{2}\/[a-f0-9]{32}\.jpg$/.test(String(src))
  ? String(src).replace(/^(\/?)uploads\//, `$1uploads/t/${w}/`) : src;

export function avatar(name, size = 32, photo = null) {
  if (photo) return `<img class="avatar" src="${esc(photo)}" alt="" style="--s:${size}px" width="${size}" height="${size}" loading="lazy">`;
  const n = String(name || "?");
  let h = 0;
  for (const ch of n) h = (h * 31 + ch.charCodeAt(0)) % 360;
  return `<span class="avatar" style="--s:${size}px;background:hsl(${h} 65% 52%)" aria-hidden="true">${esc(n[0].toUpperCase())}</span>`;
}

export function toast(msg) {
  const t = document.createElement("div");
  t.className = "toast";
  t.textContent = msg;
  $("#toasts").append(t);
  setTimeout(() => t.remove(), 3400);
}

// Shrinks photos before upload: faster for users, far less storage and bandwidth for you.
export async function resizeImage(file, max = 1600, quality = 0.85) {
  const url = URL.createObjectURL(file);
  try {
    const img = await new Promise((resolve, reject) => {
      const i = new Image();
      i.onload = () => resolve(i);
      i.onerror = () => reject(new Error("We couldn't read that file. Try a JPG or PNG photo."));
      i.src = url;
    });
    const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
    const c = document.createElement("canvas");
    c.width = Math.round(img.naturalWidth * scale);
    c.height = Math.round(img.naturalHeight * scale);
    c.getContext("2d").drawImage(img, 0, 0, c.width, c.height);
    const blob = await new Promise(r => c.toBlob(r, "image/jpeg", quality));
    if (!blob) throw new Error("We couldn't process that photo.");
    return blob;
  } finally {
    URL.revokeObjectURL(url);
  }
}

export const blobToDataUrl = blob => new Promise((resolve, reject) => {
  const r = new FileReader();
  r.onload = () => resolve(r.result);
  r.onerror = reject;
  r.readAsDataURL(blob);
});

// Daily visit streak, kept on the device. Shown in the header to pull people back daily.
export function checkIn() {
  let d;
  try { d = JSON.parse(localStorage.getItem("dp_visits")) || {}; } catch { d = {}; }
  const today = dayKey();
  if (d.last !== today) {
    const yesterday = dayKey(new Date(Date.now() - 864e5));
    d.streak = d.last === yesterday ? (d.streak || 0) + 1 : 1;
    d.best = Math.max(d.best || 0, d.streak);
    d.last = today;
    try { localStorage.setItem("dp_visits", JSON.stringify(d)); } catch { /* storage full: ignore */ }
  }
  return d;
}

export async function copyText(text) {
  try {
    await navigator.clipboard.writeText(text);
    toast("Link copied!");
  } catch {
    toast(text);
  }
}
