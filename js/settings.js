// js/settings.js
// "Settings" page (#/settings): profile photo, name, bio, username, password, your photos and likes,
// devices, data download and account deletion. Loaded by app.js only when the page is opened.
import { $, esc, avatar, toast, resizeImage } from "./utils.js?v=25";

export async function renderSettingsPage(ctx) {
  const { view, store, loading } = ctx;
  const t = ctx.newRender();
  document.title = "Settings · DogPic";
  if (!ctx.me?.username) { sessionStorage.setItem("dp_after", "#/settings"); return ctx.go("login"); }
  if (!store.getMe) { view.innerHTML = ctx.errorBox("Settings are only available on the live site."); return; }
  view.innerHTML = loading;
  const me = await store.getMe();
  if (!ctx.isCurrent(t)) return;
  const c = me.counts;

  view.innerHTML = `
    <div class="settings-head">
      <h1>⚙️ Settings</h1>
      <a class="btn small" href="#/u/${encodeURIComponent(me.username)}">View my profile →</a>
    </div>

    <section class="card settings-card" id="profileCard">
      <h2>Your profile</h2>
      <div class="avatar-edit">
        <span id="avatarPreview">${avatar(me.username, 88, me.avatar)}</span>
        <div>
          <label class="btn small">📷 ${me.avatar ? "Change photo" : "Add a photo"}
            <input id="avatarFile" type="file" accept="image/jpeg,image/png,image/webp" hidden></label>
          ${me.avatar ? `<button id="avatarRemove" type="button" class="btn small ghost">Remove</button>` : ""}
          <p class="muted small">A photo of you or your dog. We crop it to a square.</p>
        </div>
      </div>
      <form id="profileForm" class="settings-form">
        <label>Display name <span class="muted small">(optional)</span>
          <input name="displayName" maxlength="40" value="${esc(me.displayName)}" placeholder="e.g. Sam & Biscuit"></label>
        <label>Bio <span class="muted small" id="bioCount"></span>
          <textarea name="bio" maxlength="300" rows="3" placeholder="Tell everyone about your pup(s) 🐶">${esc(me.bio)}</textarea></label>
        <label>Location <span class="muted small">(optional)</span>
          <input name="location" maxlength="60" value="${esc(me.location)}" placeholder="e.g. London, UK"></label>
        <button class="btn primary">Save profile</button>
      </form>
    </section>

    <section class="card settings-card">
      <h2>Account</h2>
      <form id="nameForm" class="settings-form">
        <label>Username
          <input name="username" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" value="${esc(me.username)}"
            autocomplete="username" ${me.isOfficial ? "disabled" : ""}></label>
        <p class="muted small">Your profile address is dogpic.net/#/u/<strong>${esc(me.username)}</strong>. Old links stop working if you change it.</p>
        ${me.isOfficial ? "" : `<button class="btn primary">Change username</button>`}
      </form>
      <label class="settings-static">Email<input value="${esc(me.email)}" disabled></label>
      <p class="muted small">Need to change your email? Write to <a href="mailto:contact@dogpic.net">contact@dogpic.net</a>.</p>
    </section>

    <section class="card settings-card">
      <h2>${me.hasPassword ? "Change password" : "Add a password"}</h2>
      ${me.hasPassword ? "" : `<p class="muted small">You sign in with Google. Add a password if you'd also like to log in with your email.</p>`}
      <form id="passForm" class="settings-form">
        ${me.hasPassword ? ctx.passwordField("current", "Current password", "current-password") : ""}
        ${ctx.passwordField("password", "New password", "new-password")}
        <button class="btn primary">${me.hasPassword ? "Change password" : "Add password"}</button>
      </form>
    </section>

    <section class="card settings-card">
      <h2>🔔 Notifications</h2>
      <label class="switch-row"><input id="notifyEmail" type="checkbox" ${me.notifyEmail ? "checked" : ""}>
        <span>Email me when people love, comment on or mention my photos
          <span class="muted small">At most one email every few hours, and never while you're on DogPic.</span></span></label>
      ${store.setFeatureOk ? `<label class="switch-row"><input id="featureOk" type="checkbox" ${me.featureOk ? "checked" : ""}>
        <span>Let DogPic feature my photos on its social media
          <span class="muted small">Like the weekly top dogs post on DogPic's Instagram, Facebook or TikTok, always with credit to you. Off unless you turn it on.</span></span></label>` : ""}
      ${store.setDigestEmail ? `<label class="switch-row"><input id="digestEmail" type="checkbox" ${me.digestEmail ? "checked" : ""}>
        <span>Weekly top dogs email and reminders
          <span class="muted small">The week's most-loved dogs, only if you haven't visited for a week, and one reminder if you haven't shared your first dog.</span></span></label>` : ""}
    </section>

    <section class="card settings-card">
      <h2>Your stuff</h2>
      <div class="stats settings-stats">
        ${[["Photos", c.posts], ["Likes given", c.likesGiven], ["Comments", c.comments]]
          .map(([l, v]) => `<div class="stat"><strong>${v}</strong><span>${l}</span></div>`).join("")}
      </div>
      <div class="seg" role="tablist">
        <button type="button" class="seg-btn" role="tab" data-tab="mine" aria-selected="true">📸 My photos</button>
        <button type="button" class="seg-btn" role="tab" data-tab="liked" aria-selected="false">❤️ Photos I liked</button>
      </div>
      <div id="stuffGrid" class="grid">${loading}</div>
    </section>

    <section class="card settings-card">
      <h2>Devices</h2>
      <p>You're logged in on <strong>${c.devices}</strong> device${c.devices === 1 ? "" : "s"}.</p>
      <div class="row-actions">
        ${c.devices > 1 ? `<button id="logoutOthers" class="btn small">Log out of other devices</button>` : ""}
        <button id="logoutHere" class="btn small ghost">Log out</button>
      </div>
    </section>

    <section class="card settings-card">
      <h2>Your data</h2>
      <p class="muted small">Download your account details, photo links, comments and likes as a file.</p>
      <button id="exportBtn" class="btn small">⬇️ Download my data</button>
    </section>

    <section class="card settings-card danger-card">
      <h2>Delete account</h2>
      <p class="muted small">Deletes your profile, photos, likes and comments forever.</p>
      <button id="deleteAccount" class="btn small danger">Delete my account</button>
    </section>`;
  ctx.wirePasswordToggles();

  // ---- profile photo
  const preview = $("#avatarPreview");
  $("#avatarFile").onchange = async e => {
    const file = e.target.files[0];
    if (!file) return;
    preview.classList.add("busy");
    try {
      const blob = await resizeImage(file, 800);
      const url = await store.setAvatar(blob);
      ctx.setMe({ ...ctx.me, avatar: url });
      toast("Profile photo updated 📸");
      renderSettingsPage(ctx);
    } catch (err) {
      toast(err.message);
      preview.classList.remove("busy");
    }
  };
  $("#avatarRemove")?.addEventListener("click", async () => {
    try {
      await store.removeAvatar();
      ctx.setMe({ ...ctx.me, avatar: null });
      toast("Profile photo removed");
      renderSettingsPage(ctx);
    } catch (err) { toast(err.message); }
  });

  // ---- profile text
  const bio = $("#profileForm").bio;
  const count = () => { $("#bioCount").textContent = `${bio.value.length}/300`; };
  bio.oninput = count;
  count();
  save($("#profileForm"), "Saving…", async f => {
    await store.saveProfile({ displayName: f.displayName.value, bio: f.bio.value, location: f.location.value });
    toast("Profile saved ✅");
  });

  // ---- username
  save($("#nameForm"), "Saving…", async f => {
    const user = await store.changeUsername(f.username.value);
    ctx.setMe({ ...ctx.me, ...user });
    toast(`You're now @${user.username} ✅`);
    renderSettingsPage(ctx);
  });

  // ---- password
  save($("#passForm"), "Saving…", async f => {
    await store.changePassword(f.current?.value || "", f.password.value);
    toast(me.hasPassword ? "Password changed. Other devices were logged out. 🔒" : "Password added 🔒");
    renderSettingsPage(ctx);
  });

  // ---- notification emails
  $("#featureOk")?.addEventListener("change", async e => {
    const on = e.target.checked;
    try { await store.setFeatureOk(on); toast(on ? "Thanks! Your pups might be featured 🌟" : "We won't feature your photos"); }
    catch (err) { e.target.checked = !on; toast(err.message); }
  });
  $("#digestEmail")?.addEventListener("change", async e => {
    const on = e.target.checked;
    try { await store.setDigestEmail(on); toast(on ? "Weekly email on 📬" : "Weekly email off"); }
    catch (err) { e.target.checked = !on; toast(err.message); }
  });
  $("#notifyEmail").onchange = async e => {
    const on = e.target.checked;
    try {
      await store.setNotifyEmail(on);
      toast(on ? "Notification emails on 📬" : "Notification emails off");
    } catch (err) { e.target.checked = !on; toast(err.message); }
  };

  // ---- my photos / liked
  const grid = $("#stuffGrid");
  const showTab = async tab => {
    view.querySelectorAll(".seg-btn").forEach(b => b.setAttribute("aria-selected", String(b.dataset.tab === tab)));
    grid.innerHTML = loading;
    try {
      const posts = tab === "mine" ? await store.listPosts({ userId: me.id, limit: 60 }) : await store.likedPosts();
      if (!document.body.contains(grid)) return;
      grid.innerHTML = posts.length ? ctx.thumbGrid(posts)
        : `<p class="muted">${tab === "mine" ? `No photos yet. <a href="#/new">Share your first pup →</a>` : "You haven't liked any photos yet."}</p>`;
    } catch (err) { grid.innerHTML = `<p class="muted">${esc(err.message)}</p>`; }
  };
  view.querySelectorAll(".seg-btn").forEach(b => b.onclick = () => showTab(b.dataset.tab));
  showTab("mine");

  // ---- devices
  $("#logoutOthers")?.addEventListener("click", async () => {
    try {
      const n = await store.logOutOthers();
      toast(`Logged out of ${n} other device${n === 1 ? "" : "s"}`);
      renderSettingsPage(ctx);
    } catch (err) { toast(err.message); }
  });
  $("#logoutHere").onclick = async () => {
    await store.signOut();
    ctx.setMe(null);
    toast("Logged out. See you tomorrow! 👋");
    ctx.go("");
  };

  // ---- data download
  $("#exportBtn").onclick = async () => {
    try {
      const data = await store.exportData();
      const a = document.createElement("a");
      a.href = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: "application/json" }));
      a.download = `dogpic-${me.username}.json`;
      a.click();
      setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    } catch (err) { toast(err.message); }
  };

  // ---- delete account
  $("#deleteAccount").onclick = async () => {
    const r = await ctx.ask({
      title: "Delete your account?",
      html: `<p>Your profile, photos, likes and comments will be permanently deleted. This can't be undone.</p>`,
      actions: [{ label: "Delete everything", value: "yes", kind: "danger" }, { label: "Keep my account", value: "" }],
    });
    if (r.value !== "yes") return;
    try {
      await store.deleteAccount();
      ctx.setMe(null);
      toast("Your account has been deleted.");
      ctx.go("");
    } catch (err) { toast(err.message); }
  };
}

// Runs a form's save action with its button disabled while it works.
function save(form, busyLabel, action) {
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
    } finally {
      if (document.body.contains(btn)) { btn.disabled = false; btn.textContent = label; }
    }
  };
}
