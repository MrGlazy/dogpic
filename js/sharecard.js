// js/sharecard.js
// "Share picture": draws a ready-to-post image of a dog (photo, name, breed, @owner, dogpic.net)
// for Instagram/TikTok stories (1080×1920) or posts (1080×1350). Made in the browser; nothing is uploaded.
import { $, esc, toast, copyText } from "./utils.js?v=24";

const FONT = `system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif`;
const SIZES = { story: [1080, 1920], post: [1080, 1350] };
const INK = "#2b2118";
const MUTED = "#7a6a5c";

// Adds the sharer's invite tag and where it was shared, e.g. ?ref=amy&utm_source=whatsapp.
export function tagUrl(url, ref, source) {
  try {
    const u = new URL(url);
    if (ref) u.searchParams.set("ref", ref);
    if (source) u.searchParams.set("utm_source", source);
    return u.toString();
  } catch { return url; }
}

// One-tap links for the apps people share with most.
export function shareLinks(url, text, ref, image) {
  const e = encodeURIComponent;
  const t = s => tagUrl(url, ref, s);
  return [
    ["whatsapp", "💬 WhatsApp", `https://wa.me/?text=${e(text + " " + t("whatsapp"))}`],
    ["facebook", "📘 Facebook", `https://www.facebook.com/sharer/sharer.php?u=${e(t("facebook"))}`],
    ["x", "𝕏 X", `https://x.com/intent/post?text=${e(text)}&url=${e(t("x"))}`],
    ...(image ? [["pinterest", "📌 Pinterest", `https://www.pinterest.com/pin/create/button/?url=${e(t("pinterest"))}&media=${e(image)}&description=${e(text)}`]] : []),
    ["email", "✉️ Email", `mailto:?subject=${e(text)}&body=${e(text + "\n\n" + t("email"))}`],
  ];
}

export function shareButtonsHtml(url, text, ref, image) {
  return `<div class="share-apps">${shareLinks(url, text, ref, image).map(([k, label, href]) =>
    `<a class="btn small" data-app="${k}" href="${esc(href)}" target="_blank" rel="noopener">${label}</a>`).join("")}</div>`;
}

export async function openShareDialog(p, { url, heading = `Share ${p.dogName}`, ref = "" } = {}) {
  const d = $("#dlg");
  let format = "story";
  let file = null;
  const canShareFiles = (() => {
    try { return !!navigator.canShare?.({ files: [new File([""], "x.jpg", { type: "image/jpeg" })] }); } catch { return false; }
  })();
  d.innerHTML = `<form method="dialog" class="dlg share-dlg">
    <h2>${esc(heading)} 📸</h2>
    ${shareButtonsHtml(url, `Meet ${p.dogName} the ${p.breed} on DogPic 🐶`, ref, /^https?:/.test(p.image) ? p.image : new URL(p.image, location.href).toString())}
    <p class="muted small share-or">or make a picture for Instagram and TikTok:</p>
    <div class="seg" role="tablist">
      <button type="button" class="seg-btn" role="tab" data-f="story" aria-selected="true">Story</button>
      <button type="button" class="seg-btn" role="tab" data-f="post" aria-selected="false">Post</button>
    </div>
    <div class="share-preview"><span class="spinner"></span></div>
    <p class="muted small">${canShareFiles ? "Tap <strong>Share picture</strong> and pick Instagram, TikTok, WhatsApp…" : "Download the picture, then add it to your Instagram or TikTok story."}</p>
    <div class="dlg-actions">
      <button type="button" class="btn primary" id="shareFile" disabled>${canShareFiles ? "📤 Share picture" : "⬇️ Download picture"}</button>
      <button type="button" class="btn" id="shareLink">🔗 Copy link</button>
      <button value="" class="btn ghost">Close</button>
    </div></form>`;
  d.showModal();
  const preview = d.querySelector(".share-preview");
  const btn = d.querySelector("#shareFile");

  const draw = async () => {
    btn.disabled = true;
    preview.innerHTML = `<span class="spinner"></span>`;
    try {
      const blob = await makeCard(p, format);
      file = new File([blob], `dogpic-${slug(p.dogName)}-${format}.jpg`, { type: "image/jpeg" });
      const img = new Image();
      img.alt = `Share picture of ${p.dogName}`;
      img.src = URL.createObjectURL(blob);
      preview.replaceChildren(img);
      btn.disabled = false;
    } catch (e) {
      console.error(e);
      preview.innerHTML = `<p class="muted">We couldn't make the picture. You can still share the link.</p>`;
    }
  };
  d.querySelectorAll("[data-f]").forEach(b => b.onclick = () => {
    if (b.dataset.f === format) return;
    format = b.dataset.f;
    d.querySelectorAll("[data-f]").forEach(x => x.setAttribute("aria-selected", String(x === b)));
    draw();
  });
  btn.onclick = async () => {
    if (!file) return;
    window.dataLayer?.push({ event: "share_picture", format, method: canShareFiles ? "share" : "download" });
    if (canShareFiles) {
      try {
        await navigator.share({ files: [file], title: `${p.dogName} on DogPic`, text: `Meet ${p.dogName} on DogPic 🐶 ${tagUrl(url, ref, "picture")}` });
      } catch { /* cancelled */ }
      return;
    }
    const a = document.createElement("a");
    a.href = URL.createObjectURL(file);
    a.download = file.name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    toast("Picture saved 📸");
  };
  d.querySelector("#shareLink").onclick = () => copyText(tagUrl(url, ref, "link"));
  d.querySelectorAll("[data-app]").forEach(a => a.addEventListener("click", () => window.dataLayer?.push({ event: "share", method: a.dataset.app })));
  d.addEventListener("close", () => preview.querySelectorAll("img").forEach(i => URL.revokeObjectURL(i.src)), { once: true });
  await draw();
}

const slug = s => String(s).toLowerCase().normalize("NFD").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "") || "dog";

function loadImage(src) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error("Photo didn't load"));
    img.src = src;
  });
}

function roundRect(ctx, x, y, w, h, r) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}

// A paw like the DogPic logo, centred on (x, y), `s` = size.
function paw(ctx, x, y, s, color) {
  ctx.fillStyle = color;
  const e = (cx, cy, rx, ry) => { ctx.beginPath(); ctx.ellipse(x + cx * s, y + cy * s, rx * s, ry * s, 0, 0, Math.PI * 2); ctx.fill(); };
  e(0, 0.12, 0.26, 0.2);
  e(-0.32, -0.15, 0.11, 0.14); e(-0.13, -0.34, 0.11, 0.14); e(0.13, -0.34, 0.11, 0.14); e(0.32, -0.15, 0.11, 0.14);
}

// Shrinks the font until the text fits, then adds "…" if it still doesn't.
function fitText(ctx, text, maxW, size, weight) {
  let s = size;
  ctx.font = `${weight} ${s}px ${FONT}`;
  while (ctx.measureText(text).width > maxW && s > size * 0.6) {
    s -= 2;
    ctx.font = `${weight} ${s}px ${FONT}`;
  }
  let t = text;
  while (ctx.measureText(t).width > maxW && t.length > 1) t = t.slice(0, -2) + "…";
  return t;
}

async function makeCard(p, format) {
  const [W, H] = SIZES[format];
  const story = format === "story";
  await document.fonts?.ready;
  const photo = await loadImage(p.image);
  const c = document.createElement("canvas");
  c.width = W;
  c.height = H;
  const ctx = c.getContext("2d");

  // Warm DogPic background with a few soft paws.
  const g = ctx.createLinearGradient(0, 0, W * 0.4, H);
  g.addColorStop(0, "#ffb88f");
  g.addColorStop(1, "#ff6a33");
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, W, H);
  [[0.1, 0.08, 120], [0.9, 0.16, 90], [0.06, 0.62, 80], [0.93, 0.78, 130], [0.2, 0.95, 70]]
    .forEach(([fx, fy, s]) => paw(ctx, fx * W, fy * H, s, "rgba(255,255,255,.13)"));

  // Logo
  const logoY = story ? 290 : 95; // stories: keep clear of Instagram/TikTok's top and bottom bars
  const logoS = story ? 84 : 66;
  ctx.font = `800 ${story ? 64 : 50}px ${FONT}`;
  const word = "DogPic";
  const wordW = ctx.measureText(word).width;
  const logoX = (W - (logoS + 20 + wordW)) / 2;
  ctx.fillStyle = "#fff";
  roundRect(ctx, logoX, logoY - logoS / 2, logoS, logoS, logoS * 0.28);
  ctx.fill();
  paw(ctx, logoX + logoS / 2, logoY + logoS * 0.04, logoS * 0.78, "#ff7a45");
  ctx.fillStyle = "#fff";
  ctx.textBaseline = "middle";
  ctx.textAlign = "left";
  ctx.fillText(word, logoX + logoS + 20, logoY + 2);

  // Photo card
  const cardX = 90, cardW = W - 180, pad = 24;
  const photoW = cardW - pad * 2;
  const photoH = story ? 880 : photoW * 0.86;
  const cardY = story ? 380 : 170;
  const textH = story ? 230 : 190;
  const cardH = pad + photoH + textH;
  ctx.save();
  ctx.shadowColor = "rgba(80, 30, 0, .28)";
  ctx.shadowBlur = 50;
  ctx.shadowOffsetY = 18;
  ctx.fillStyle = "#fff";
  roundRect(ctx, cardX, cardY, cardW, cardH, 44);
  ctx.fill();
  ctx.restore();

  // Photo, cropped to fill its box
  const px = cardX + pad, py = cardY + pad;
  const scale = Math.max(photoW / photo.naturalWidth, photoH / photo.naturalHeight);
  const sw = photoW / scale, sh = photoH / scale;
  const sx = (photo.naturalWidth - sw) / 2, sy = Math.max(0, (photo.naturalHeight - sh) * 0.4);
  ctx.save();
  roundRect(ctx, px, py, photoW, photoH, 28);
  ctx.clip();
  ctx.drawImage(photo, sx, sy, sw, sh, px, py, photoW, photoH);
  ctx.restore();

  // Name, breed, owner
  const tx = px + 8, tw = photoW - 16;
  let y = py + photoH + (story ? 82 : 70);
  ctx.textBaseline = "alphabetic";
  ctx.fillStyle = INK;
  ctx.fillText(fitText(ctx, p.dogName, tw, story ? 76 : 64, 800), tx, y);
  y += story ? 64 : 54;
  ctx.fillStyle = MUTED;
  ctx.fillText(fitText(ctx, `${p.breed} · by @${p.username}`, tw, story ? 40 : 34, 600), tx, y);
  if (p.likes > 0) {
    y += story ? 58 : 48;
    ctx.fillStyle = "#e5383b";
    ctx.font = `700 ${story ? 38 : 32}px ${FONT}`;
    ctx.fillText(`❤️ ${p.likes.toLocaleString()} like${p.likes === 1 ? "" : "s"}`, tx, y);
  }

  // Call to action
  const ctaY = story ? 1640 : H - 95;
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  if (story) {
    ctx.fillStyle = "#fff";
    ctx.font = `700 44px ${FONT}`;
    ctx.fillText(`Give ${p.dogName.length > 18 ? "them" : p.dogName} a ❤️ on`, W / 2, ctaY - 70);
  }
  const label = "dogpic.net";
  ctx.font = `800 ${story ? 58 : 46}px ${FONT}`;
  const lw = ctx.measureText(label).width + (story ? 90 : 70);
  const lh = story ? 96 : 80;
  ctx.fillStyle = "#fff";
  roundRect(ctx, (W - lw) / 2, ctaY - lh / 2 + (story ? 20 : 0), lw, lh, lh / 2);
  ctx.fill();
  ctx.fillStyle = "#e85d27";
  ctx.fillText(label, W / 2, ctaY + (story ? 22 : 2));

  return new Promise((resolve, reject) => c.toBlob(b => (b ? resolve(b) : reject(new Error("toBlob failed"))), "image/jpeg", 0.92));
}

// "This week's top dogs" picture for DogPic's own Instagram/Facebook/TikTok (admin → 📣 Social).
export async function makeWeeklyCard(posts, format = "post") {
  const [W, H] = SIZES[format];
  const story = format === "story";
  await document.fonts?.ready;
  const top = posts.slice(0, 3);
  const photos = await Promise.all(top.map(p => loadImage(p.image)));
  const c = document.createElement("canvas");
  c.width = W;
  c.height = H;
  const ctx = c.getContext("2d");
  const g = ctx.createLinearGradient(0, 0, W * 0.4, H);
  g.addColorStop(0, "#ffb88f");
  g.addColorStop(1, "#ff6a33");
  ctx.fillStyle = g;
  ctx.fillRect(0, 0, W, H);
  [[0.08, 0.06, 110], [0.92, 0.12, 90], [0.05, 0.55, 80], [0.95, 0.7, 120]].forEach(([fx, fy, s]) => paw(ctx, fx * W, fy * H, s, "rgba(255,255,255,.13)"));

  // Logo + title
  const logoY = story ? 230 : 80, logoS = 60;
  ctx.font = `800 46px ${FONT}`;
  const wordW = ctx.measureText("DogPic").width;
  const logoX = (W - (logoS + 16 + wordW)) / 2;
  ctx.fillStyle = "#fff";
  roundRect(ctx, logoX, logoY - logoS / 2, logoS, logoS, 17);
  ctx.fill();
  paw(ctx, logoX + logoS / 2, logoY + 2, logoS * 0.78, "#ff7a45");
  ctx.fillStyle = "#fff";
  ctx.textBaseline = "middle";
  ctx.textAlign = "left";
  ctx.fillText("DogPic", logoX + logoS + 16, logoY + 2);
  ctx.textAlign = "center";
  ctx.fillStyle = "#fff";
  ctx.font = `800 ${story ? 76 : 68}px ${FONT}`;
  ctx.fillText("This week's top dogs", W / 2, logoY + (story ? 120 : 105));

  // One row per dog
  const rowH = story ? 330 : 270, gap = story ? 40 : 22, x = 70, w = W - 140, ph = rowH - 40;
  const at = story ? [100, 175, 228, 280] : [82, 148, 192, 236]; // medal, name, breed, likes
  let y = logoY + (story ? 210 : 175);
  const medals = ["🥇", "🥈", "🥉"];
  top.forEach((p, i) => {
    ctx.save();
    ctx.shadowColor = "rgba(80, 30, 0, .25)";
    ctx.shadowBlur = 36;
    ctx.shadowOffsetY = 12;
    ctx.fillStyle = "#fff";
    roundRect(ctx, x, y, w, rowH, 36);
    ctx.fill();
    ctx.restore();
    const img = photos[i];
    const s = Math.max(ph / img.naturalWidth, ph / img.naturalHeight);
    const sw = ph / s, sh = ph / s;
    ctx.save();
    roundRect(ctx, x + 20, y + 20, ph, ph, 24);
    ctx.clip();
    ctx.drawImage(img, (img.naturalWidth - sw) / 2, Math.max(0, (img.naturalHeight - sh) * 0.4), sw, sh, x + 20, y + 20, ph, ph);
    ctx.restore();
    const tx = x + ph + 50, tw = w - ph - 80;
    ctx.textAlign = "left";
    ctx.textBaseline = "alphabetic";
    ctx.font = `400 ${story ? 70 : 56}px ${FONT}`;
    ctx.fillText(medals[i], tx, y + at[0]);
    ctx.fillStyle = INK;
    ctx.fillText(fitText(ctx, p.dogName, tw, story ? 60 : 54, 800), tx, y + at[1]);
    ctx.fillStyle = MUTED;
    ctx.fillText(fitText(ctx, `${p.breed} · @${p.username}`, tw, story ? 34 : 30, 600), tx, y + at[2]);
    ctx.fillStyle = "#e5383b";
    ctx.font = `700 ${story ? 34 : 30}px ${FONT}`;
    ctx.fillText(`❤️ ${p.likes.toLocaleString()}`, tx, y + at[3]);
    y += rowH + gap;
  });

  // Call to action
  const ctaY = story ? 1700 : H - 80;
  ctx.textAlign = "center";
  ctx.textBaseline = "middle";
  ctx.fillStyle = "#fff";
  ctx.font = `700 ${story ? 42 : 34}px ${FONT}`;
  ctx.fillText("Share your dog & vote on", W / 2, ctaY - (story ? 80 : 66));
  const label = "dogpic.net";
  ctx.font = `800 ${story ? 56 : 44}px ${FONT}`;
  const lw = ctx.measureText(label).width + 80, lh = story ? 92 : 74;
  roundRect(ctx, (W - lw) / 2, ctaY - lh / 2, lw, lh, lh / 2);
  ctx.fill();
  ctx.fillStyle = "#a93d0c";
  ctx.fillText(label, W / 2, ctaY + 2);
  return new Promise((resolve, reject) => c.toBlob(b => (b ? resolve(b) : reject(new Error("toBlob failed"))), "image/jpeg", 0.92));
}

// DogPic usernames are written without @, so Instagram doesn't tag a stranger with the same name.
export function weeklyCaption(posts) {
  const medals = ["🥇", "🥈", "🥉"];
  return `🏆 This week's top dogs on DogPic!\n\n${posts.slice(0, 3).map((p, i) => `${medals[i]} ${p.dogName} the ${p.breed}, shared by ${p.username} on DogPic (❤️ ${p.likes})`).join("\n")}\n\n`
    + `Congratulations! 🐶 Want to see your dog here? Share a photo and join the daily photo challenge at dogpic.net\n\n#dogsofinstagram #dogphotography #dogsofdogpic #dogs #puppy`;
}
