// js/store-local.js
// DEMO MODE backend: keeps everything in this browser's localStorage.
// Good for trying the site and designing. Nobody else sees what you post here.
import { blobToDataUrl, dayKey } from "./utils.js?v=18";
import { computeStats } from "./badges.js?v=18";
import { cleanUsername, checkPostInput } from "./store.js?v=18";

const KEY = "dogpic_demo_v1";
const HOUR = 36e5;

function seed() {
  const now = Date.now();
  const iso = h => new Date(now - h * HOUR).toISOString();
  const users = {};
  ["maple_the_corgi", "bark_twain", "husky_hugs", "pugsley_life", "golden_hour"].forEach((username, i) => {
    const id = "u" + (i + 1);
    users[id] = { id, username, createdAt: iso(2000 + i * 100) };
  });
  const rows = [
    ["u1", "Maple", "Corgi", "Short legs, infinite zoomies.", 2],
    ["u2", "Biscuit", "Golden Retriever", "Found the only puddle in the park.", 5],
    ["u3", "Koda", "Husky", "Told me a very long story about breakfast.", 9],
    ["u4", "Pugsley", "Pug", "Snorts included, free of charge.", 14],
    ["u5", "Luna", "Labrador Retriever", "Fetch champion three years running.", 20],
    ["u2", "Pepper", "Border Collie", "Herded the cat. The cat was not consulted.", 27],
    ["u1", "Waffles", "French Bulldog", "Professional couch inspector.", 33],
    ["u3", "Atlas", "German Shepherd", "On duty. Mostly guarding snacks.", 40],
    ["u5", "Daisy", "Beagle", "Following her nose since 2021.", 52],
    ["u4", "Bruno", "Rottweiler", "Big softie at heart.", 60],
    ["u1", "Mochi", "Shiba Inu", "Judging you silently.", 75],
    ["u2", "Teddy", "Bernese Mountain Dog", "Gentle floof giant.", 90],
    ["u5", "Noodle", "Dachshund", "Long dog, longer naps.", 110],
    ["u3", "Ziggy", "Mixed breed", "100% good boy, 0% sure what else.", 130],
  ];
  const posts = rows.map(([userId, dogName, breed, caption, h], i) => ({
    id: String(i + 1), userId, dogName, breed, caption,
    image: `https://placedog.net/640/640?id=${i + 5}`,
    challengeDate: i < 2 ? dayKey() : null,
    createdAt: iso(h),
  }));
  const likes = {};
  posts.forEach((p, i) => {
    likes[p.id] = Object.keys(users).filter((u, j) => u !== p.userId && (i + j) % 3 !== 0);
  });
  const comments = [
    { id: "c1", postId: "1", userId: "u2", body: "Those ears!! 😍", createdAt: iso(1) },
    { id: "c2", postId: "1", userId: "u4", body: "Maple for Dog of the Day", createdAt: iso(1.5) },
    { id: "c3", postId: "2", userId: "u5", body: "Every golden ever, honestly", createdAt: iso(4) },
    { id: "c4", postId: "4", userId: "u1", body: "The snorts are the best part", createdAt: iso(12) },
  ];
  return { users, posts, likes, comments, reports: [], session: null, nextId: 1000 };
}

export function createLocalStore() {
  let db;
  try { db = JSON.parse(localStorage.getItem(KEY)); } catch { db = null; }
  if (!db) db = seed();

  const save = () => {
    try {
      localStorage.setItem(KEY, JSON.stringify(db));
    } catch {
      throw new Error("This browser's storage is full. Demo mode keeps photos on this device only.");
    }
  };
  const me = () => (db.session ? db.users[db.session] : null);
  const requireMe = () => {
    const u = me();
    if (!u) throw new Error("Please log in first.");
    return u;
  };
  const view = p => ({
    id: p.id,
    userId: p.userId,
    username: db.users[p.userId]?.username ?? "unknown",
    image: p.image,
    dogName: p.dogName,
    breed: p.breed,
    caption: p.caption,
    challengeDate: p.challengeDate,
    likes: (db.likes[p.id] || []).length,
    comments: db.comments.filter(c => c.postId === p.id).length,
    createdAt: p.createdAt,
  });

  return {
    mode: "demo",
    maxImageSize: 900, // smaller in demo mode so more photos fit in browser storage

    async init() {},

    async getSession() {
      const u = me();
      return u ? { id: u.id, username: u.username, needsUsername: false } : null;
    },

    async signIn(rawName) {
      const username = cleanUsername(rawName);
      let u = Object.values(db.users).find(x => x.username === username);
      if (!u) {
        u = { id: "u" + db.nextId++, username, createdAt: new Date().toISOString() };
        db.users[u.id] = u;
      }
      db.session = u.id;
      save();
      return { signedIn: true };
    },

    async signOut() { db.session = null; save(); },

    async deleteAccount() {
      const u = requireMe();
      const mine = new Set(db.posts.filter(p => p.userId === u.id).map(p => p.id));
      db.posts = db.posts.filter(p => !mine.has(p.id));
      db.comments = db.comments.filter(c => c.userId !== u.id && !mine.has(c.postId));
      for (const id of Object.keys(db.likes)) {
        if (mine.has(id)) delete db.likes[id];
        else db.likes[id] = db.likes[id].filter(x => x !== u.id);
      }
      delete db.users[u.id];
      db.session = null;
      save();
    },
    async setUsername() {},

    async listPosts({ breed, q, sort = "new", limit = 12, offset = 0, userId, challengeDate, since, until } = {}) {
      const ql = (q || "").toLowerCase().trim();
      const list = db.posts
        .filter(p =>
          (!breed || p.breed === breed) &&
          (!userId || p.userId === userId) &&
          (!challengeDate || p.challengeDate === challengeDate) &&
          (!since || p.createdAt >= since) &&
          (!until || p.createdAt < until) &&
          (!ql || [p.dogName, p.breed, p.caption].some(s => s.toLowerCase().includes(ql))))
        .map(view);
      list.sort(sort === "top"
        ? (a, b) => b.likes - a.likes || b.createdAt.localeCompare(a.createdAt)
        : (a, b) => b.createdAt.localeCompare(a.createdAt));
      return list.slice(offset, offset + limit);
    },

    async getPost(id) {
      const p = db.posts.find(x => x.id === String(id));
      return p ? view(p) : null;
    },

    async createPost({ blob, dogName, breed, caption, challengeDate }) {
      const u = requireMe();
      checkPostInput({ dogName, breed, caption });
      const p = {
        id: String(db.nextId++), userId: u.id, dogName, breed, caption,
        image: await blobToDataUrl(blob),
        challengeDate: challengeDate || null,
        createdAt: new Date().toISOString(),
      };
      db.posts.push(p);
      try {
        save();
      } catch (e) {
        db.posts.pop();
        throw e;
      }
      return view(p);
    },

    async deletePost(post) {
      const u = requireMe();
      db.posts = db.posts.filter(p => !(p.id === post.id && p.userId === u.id));
      db.comments = db.comments.filter(c => c.postId !== post.id);
      delete db.likes[post.id];
      save();
    },

    async likedSet(ids) {
      const u = me();
      return new Set(u ? ids.filter(id => (db.likes[id] || []).includes(u.id)) : []);
    },

    async toggleLike(postId, wasLiked) {
      const u = requireMe();
      const arr = (db.likes[postId] ||= []);
      if (wasLiked) db.likes[postId] = arr.filter(x => x !== u.id);
      else if (!arr.includes(u.id)) arr.push(u.id);
      save();
    },

    async listComments(postId) {
      return db.comments
        .filter(c => c.postId === String(postId))
        .sort((a, b) => a.createdAt.localeCompare(b.createdAt))
        .map(c => ({ ...c, username: db.users[c.userId]?.username ?? "unknown" }));
    },

    async addComment(postId, body) {
      const u = requireMe();
      body = body.trim();
      if (!body || body.length > 500) throw new Error("Comments are 1–500 characters.");
      const c = { id: "c" + db.nextId++, postId: String(postId), userId: u.id, body, createdAt: new Date().toISOString() };
      db.comments.push(c);
      save();
      return { ...c, username: u.username };
    },

    async deleteComment(id) {
      requireMe();
      db.comments = db.comments.filter(c => c.id !== id);
      save();
    },

    async getProfile(username) {
      const u = Object.values(db.users).find(x => x.username === String(username).toLowerCase());
      if (!u) return null;
      const posts = db.posts.filter(p => p.userId === u.id).map(view);
      const commentCount = db.comments.filter(c => c.userId === u.id).length;
      return { user: u, stats: computeStats(posts, commentCount) };
    },

    async report(postId, reason) {
      const u = requireMe();
      db.reports.push({ postId, userId: u.id, reason, createdAt: new Date().toISOString() });
      save();
    },
  };
}
