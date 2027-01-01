// js/store-api.js
// LIVE backend: talks to the PHP API in /api on your Hostinger server.
import { computeStats } from "./badges.js?v=25";

// Who invited this visitor (remembered from a ?ref= link for 30 days by consent.js).
let foundingCache = null;

function inviteRef() {
  try {
    const r = JSON.parse(localStorage.getItem("dp_ref") || "null");
    return r && Date.now() - r.t < 30 * 864e5 ? r.u : "";
  } catch { return ""; }
}
import { cleanUsername, checkPostInput } from "./store.js?v=25";

const TOKEN_KEY = "dp_token";

export function createApiStore(cfg) {
  let session = null;
  const knownLikes = new Map(); // post id -> liked by the current user
  let contestsCache = null;
  const token = () => localStorage.getItem(TOKEN_KEY) || "";
  const keep = data => {
    localStorage.setItem(TOKEN_KEY, data.token);
    session = data.user;
    knownLikes.clear();
    return { user: session };
  };

  async function call(route, { method = "GET", params, json, form } = {}) {
    const url = new URL(cfg.apiUrl, document.baseURI);
    url.searchParams.set("r", route);
    for (const [k, v] of Object.entries(params || {})) {
      if (v !== undefined && v !== null && v !== "") url.searchParams.set(k, v);
    }
    const headers = {};
    if (token()) headers["X-Auth-Token"] = token();
    let body;
    if (json) { headers["Content-Type"] = "application/json"; body = JSON.stringify(json); }
    if (form) body = form;
    let res;
    try {
      res = await fetch(url, { method: json || form ? "POST" : method, headers, body });
    } catch {
      throw new Error("Network problem. Check your connection and try again.");
    }
    let data = null;
    try { data = await res.json(); } catch { /* not JSON */ }
    if (res.status === 401 && token()) {
      localStorage.removeItem(TOKEN_KEY); // session expired or revoked
      session = null;
      knownLikes.clear();
    }
    if (!res.ok || !data) throw new Error(data?.error || `Server error (${res.status}). Please try again.`);
    return data;
  }

  return {
    mode: "live",
    maxImageSize: 1600,

    googleClientId: "",

    async init() {
      const { user, googleClientId, unread, money } = await call("session");
      session = user;
      knownLikes.clear();
      this.googleClientId = googleClientId || "";
      this.money = money || {};
      this.unread = unread || 0;
      if (!user && token()) localStorage.removeItem(TOKEN_KEY);
    },

    async getSession() { return session; },

    // Sign up → we email a code → verifyEmail() finishes it.
    async signUp({ username, email, password }) {
      return await call("auth/signup", { json: { username: cleanUsername(username), email: String(email).trim(), password, ref: inviteRef() } });
    },

    // Returns { needsVerification, email } if the email isn't verified yet, otherwise logs in.
    async logIn(login, password) {
      const data = await call("auth/login", { json: { login: String(login).trim(), password } });
      if (data.needsVerification) return data;
      return keep(data);
    },

    // "Sign in with Google": Google gives the browser a signed token; the server checks it with Google.
    async googleSignIn(credential) {
      return keep(await call("auth/google", { json: { credential, ref: inviteRef() } }));
    },

    async verifyEmail(email, code) {
      return keep(await call("auth/verify", { json: { email, code: String(code) } }));
    },

    async resendCode(email) { await call("auth/resend", { json: { email } }); },

    async forgotPassword(email) {
      email = String(email || "").trim();
      if (!/^\S+@\S+\.\S+$/.test(email)) throw new Error("Please enter a valid email address.");
      await call("auth/forgot", { json: { email } });
    },

    async resetPassword(email, code, password) {
      return keep(await call("auth/reset", { json: { email, code: String(code), password } }));
    },

    async signOut() {
      try { await call("auth/logout", { json: {} }); } catch { /* already gone */ }
      localStorage.removeItem(TOKEN_KEY);
      session = null;
      knownLikes.clear();
    },

    async setUsername(raw) {
      const { user } = await call("username", { json: { username: cleanUsername(raw) } });
      session = user;
      knownLikes.clear();
    },

    async deleteAccount() {
      await call("account/delete", { json: {} });
      localStorage.removeItem(TOKEN_KEY);
      session = null;
      knownLikes.clear();
    },

    async listPosts({ breed, q, sort = "new", limit = 12, offset = 0, userId, challengeDate, contestId, following, since, until } = {}) {
      const { posts, liked = [] } = await call("posts", { params: { breed, q, sort, limit, offset, userId, challengeDate, contestId, following: following ? 1 : "", since, until } });
      // Remember the hearts that came with the posts, so likedSet() needn't ask again.
      if (session?.username) for (const p of posts) knownLikes.set(p.id, liked.includes(p.id));
      return posts;
    },

    async randomPostId() { return (await call("posts/random")).id; },

    async getPost(id) {
      if (!/^\d+$/.test(String(id))) return null;
      return (await call("post", { params: { id } })).post;
    },

    async createPost({ blob, dogName, breed, caption, challengeDate, contestId }) {
      checkPostInput({ dogName, breed, caption });
      const form = new FormData();
      form.append("photo", blob, "photo.jpg");
      form.append("dogName", dogName);
      form.append("breed", breed);
      form.append("caption", caption);
      if (challengeDate) form.append("challenge", "1");
      if (contestId) form.append("contestId", contestId);
      const post = (await call("posts", { form })).post;
      if (session) session.hasPosted = true;
      foundingCache = null;
      return post;
    },

    // How many Founding Pack spots (numbered badges for the first 100 members to share a dog) are left.
    async foundingLeft() {
      foundingCache ??= call("founding").catch(() => { foundingCache = null; return null; });
      return foundingCache;
    },

    async deletePost(post) { await call("post/delete", { json: { id: post.id } }); },

    async likedSet(ids) {
      if (!session?.username || !ids.length) return new Set();
      if (ids.every(id => knownLikes.has(id))) return new Set(ids.filter(id => knownLikes.get(id)));
      return new Set((await call("liked", { params: { ids: ids.join(",") } })).ids);
    },

    async toggleLike(postId, wasLiked) {
      knownLikes.set(String(postId), !wasLiked);
      return (await call("like", { json: { postId, like: !wasLiked } })).likes;
    },

    async listComments(postId) { return (await call("comments", { params: { postId } })).comments; },

    async addComment(postId, body) {
      body = body.trim();
      if (!body || body.length > 500) throw new Error("Comments are 1–500 characters.");
      return (await call("comment", { json: { postId, body } })).comment;
    },

    async deleteComment(id) { await call("comment/delete", { json: { id } }); },

    async getProfile(username) {
      const { profile } = await call("profile", { params: { username } });
      if (!profile) return null;
      return {
        user: profile.user, stats: computeStats(profile.posts, profile.commentCount, profile.invites),
        followers: profile.followers || 0, following: profile.following || 0, isFollowing: !!profile.isFollowing,
      };
    },

    // ---------- Following ----------
    async follow(userId, on) { return (await call("follow", { json: { userId, follow: !!on } })).followers; },
    async listFollows(username, type) { return (await call("follows", { params: { username, type } })).users; },

    // ---------- Contests ----------
    // The feed and the sidebar both show contests: ask once a minute at most.
    async listContests() {
      if (!contestsCache || Date.now() - contestsCache.at > 60000) contestsCache = { at: Date.now(), p: call("contests").then(r => r.contests) };
      try { return await contestsCache.p; } catch (e) { contestsCache = null; throw e; }
    },
    async dogOfDay() { return (await call("posts/pick")).post; },
    async getContest(id) {
      if (!/^\d+$/.test(String(id))) return null;
      return (await call("contest", { params: { id } })).contest;
    },

    // ---------- DogPic Plus ----------
    money: {},
    async plusInfo() { return (await call("plus")).plus; },
    async plusCheckout() { return (await call("plus/checkout", { json: {} })).url; },
    async plusPortal() { return (await call("plus/portal", { json: {} })).url; },

    async report(postId, reason) { await call("report", { json: { postId, reason } }); },

    // Admin
    // ---------- Settings ----------
    async getMe() { return (await call("me")).me; },
    async saveProfile({ displayName, bio, location }) { await call("me/profile", { json: { displayName, bio, location } }); },
    async setAvatar(blob) {
      const form = new FormData();
      form.append("photo", blob, "avatar.jpg");
      const { avatar } = await call("me/avatar", { form });
      if (session) session.avatar = avatar;
      return avatar;
    },
    async removeAvatar() { await call("me/avatar/delete", { json: {} }); if (session) session.avatar = null; },
    async changeUsername(raw) {
      const { user } = await call("me/username", { json: { username: cleanUsername(raw) } });
      session = user;
      knownLikes.clear();
      return user;
    },
    async changePassword(current, password) { await call("me/password", { json: { current, password } }); },
    async logOutOthers() { return (await call("me/logout-others", { json: {} })).loggedOut; },
    async likedPosts() { return (await call("me/liked")).posts; },
    async exportData() { return (await call("me/export")).export; },

    async setNotifyEmail(on) { await call("me/notify", { json: { email: !!on } }); },
    async setFeatureOk(on) { await call("me/notify", { json: { feature: !!on } }); },
    async setDigestEmail(on) { await call("me/notify", { json: { digest: !!on } }); },

    // ---------- Notifications ----------
    unread: 0,
    async unreadCount() { return (this.unread = (await call("notifications/unread")).unread); },
    async listNotifications(offset = 0) { return (await call("notifications", { params: { offset } })).notifications; },
    async markNotificationsRead() { await call("notifications/read", { json: {} }); this.unread = 0; },

    // ---------- Admin ----------
    async adminStats() { return (await call("admin/stats")).stats; },
    async adminUsers(params) { return (await call("admin/users", { params })).users; },
    async adminUser(id, action) { await call("admin/user", { json: { id, action } }); },
    async adminPosts(params) { return (await call("admin/posts", { params })).posts; },
    async adminComments(params) { return (await call("admin/comments", { params })).comments; },
    async adminReports() { return (await call("admin/reports")).posts; },
    async adminAction(id, action) { await call("admin/post", { json: { id, action } }); },
    async adminStarter() { return (await call("admin/starter", { json: {} })).added; },
    async listInvites() { return await call("invites"); },
    async getDog(id) { return await call("dog", { params: { id } }); },
    async listDogs(username) { return (await call("dogs", { params: { username } })).dogs; },
    async updateDog(dog) { return (await call("dog/update", { json: dog })).dog; },
    async adminSocial() { return await call("admin/social"); },
    async adminAnalytics(days) { return (await call("admin/analytics", { params: { days } })).analytics; },
    async adminVisits(params) { return (await call("admin/visits", { params })).visits; },
    async adminMoney() { return (await call("admin/money")).money; },
    async adminSaveMoney(settings) { await call("admin/money", { json: settings }); },
    async adminPlus(id, months) { await call("admin/plus", { json: { id, months } }); },
    async adminSaveContest(c) { return (await call("admin/contest", { json: c })).contest; },
    async adminDeleteContest(id) { await call("admin/contest/delete", { json: { id } }); },
  };
}
