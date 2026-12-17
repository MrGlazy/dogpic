// js/store-supabase.js
// LIVE backend: Supabase (Postgres + login + photo storage). Set it up with supabase/schema.sql.
import { createClient } from "https://esm.sh/@supabase/supabase-js@2";
import { computeStats } from "./badges.js";
import { cleanUsername, checkPostInput } from "./store.js";

const POST_FIELDS =
  "id,user_id,image_path,dog_name,breed,caption,challenge_date,like_count,comment_count,created_at,profiles(username)";

export function createSupabaseStore(cfg) {
  const sb = createClient(cfg.supabaseUrl, cfg.supabaseAnonKey, {
    auth: { flowType: "pkce", persistSession: true, detectSessionInUrl: true },
  });
  let session = null;

  const must = ({ data, error }) => {
    if (error) throw new Error(friendly(error));
    return data;
  };
  const publicUrl = path => sb.storage.from("photos").getPublicUrl(path).data.publicUrl;
  const view = r => ({
    id: String(r.id),
    userId: r.user_id,
    username: r.profiles?.username ?? "unknown",
    image: publicUrl(r.image_path),
    imagePath: r.image_path,
    dogName: r.dog_name,
    breed: r.breed,
    caption: r.caption,
    challengeDate: r.challenge_date,
    likes: r.like_count,
    comments: r.comment_count,
    createdAt: r.created_at,
  });
  const requireMe = () => {
    if (!session?.username) throw new Error("Please log in first.");
    return session;
  };

  async function loadSession() {
    const { data } = await sb.auth.getSession();
    const s = data.session;
    if (!s) return (session = null);
    const { data: p } = await sb.from("profiles").select("username").eq("id", s.user.id).maybeSingle();
    return (session = { id: s.user.id, username: p?.username ?? null, needsUsername: !p });
  }

  return {
    mode: "live",
    maxImageSize: 1600,

    async init() {
      await loadSession();
      // Tidy the ?code=… that the login email link leaves in the address bar.
      const u = new URL(location.href);
      if (u.searchParams.has("code")) {
        u.searchParams.delete("code");
        history.replaceState(null, "", u.pathname + u.search + u.hash);
      }
    },

    async getSession() { return session; },

    async signIn(email) {
      email = String(email || "").trim();
      if (!/^\S+@\S+\.\S+$/.test(email)) throw new Error("Please enter a valid email address.");
      must(await sb.auth.signInWithOtp({
        email,
        options: { emailRedirectTo: location.origin + location.pathname },
      }));
      return { emailSent: true };
    },

    async signOut() {
      await sb.auth.signOut();
      session = null;
    },

    async setUsername(raw) {
      const username = cleanUsername(raw);
      const { error } = await sb.from("profiles").insert({ id: session.id, username });
      if (error) throw new Error(error.code === "23505" ? "That username is taken. Try another!" : friendly(error));
      await loadSession();
    },

    async listPosts({ breed, q, sort = "new", limit = 12, offset = 0, userId, challengeDate, since, until } = {}) {
      let query = sb.from("posts").select(POST_FIELDS);
      if (breed) query = query.eq("breed", breed);
      if (userId) query = query.eq("user_id", userId);
      if (challengeDate) query = query.eq("challenge_date", challengeDate);
      if (since) query = query.gte("created_at", since);
      if (until) query = query.lt("created_at", until);
      const term = String(q || "").replace(/[%,()*\\]/g, " ").trim();
      if (term) query = query.or(`dog_name.ilike.%${term}%,breed.ilike.%${term}%,caption.ilike.%${term}%`);
      if (sort === "top") query = query.order("like_count", { ascending: false });
      query = query.order("created_at", { ascending: false }).range(offset, offset + limit - 1);
      return must(await query).map(view);
    },

    async getPost(id) {
      if (!/^\d+$/.test(String(id))) return null;
      const row = must(await sb.from("posts").select(POST_FIELDS).eq("id", id).maybeSingle());
      return row ? view(row) : null;
    },

    async createPost({ blob, dogName, breed, caption, challengeDate }) {
      const me = requireMe();
      checkPostInput({ dogName, breed, caption });
      const path = `${me.id}/${Date.now()}-${Math.random().toString(36).slice(2, 8)}.jpg`;
      must(await sb.storage.from("photos").upload(path, blob, { contentType: "image/jpeg", cacheControl: "31536000" }));
      const { data, error } = await sb.from("posts")
        .insert({ image_path: path, dog_name: dogName, breed, caption, challenge_date: challengeDate || null })
        .select(POST_FIELDS).single();
      if (error) {
        await sb.storage.from("photos").remove([path]);
        throw new Error(friendly(error));
      }
      return view(data);
    },

    async deletePost(post) {
      requireMe();
      must(await sb.from("posts").delete().eq("id", post.id));
      await sb.storage.from("photos").remove([post.imagePath]);
    },

    async likedSet(ids) {
      if (!session?.username || !ids.length) return new Set();
      const rows = must(await sb.from("likes").select("post_id").eq("user_id", session.id).in("post_id", ids));
      return new Set(rows.map(r => String(r.post_id)));
    },

    async toggleLike(postId, wasLiked) {
      const me = requireMe();
      if (wasLiked) must(await sb.from("likes").delete().eq("post_id", postId).eq("user_id", me.id));
      else {
        const { error } = await sb.from("likes").insert({ post_id: postId });
        if (error && error.code !== "23505") throw new Error(friendly(error)); // 23505 = already liked
      }
    },

    async listComments(postId) {
      const rows = must(await sb.from("comments")
        .select("id,post_id,user_id,body,created_at,profiles(username)")
        .eq("post_id", postId).order("created_at", { ascending: true }).limit(200));
      return rows.map(c => ({
        id: String(c.id), postId: String(c.post_id), userId: c.user_id, body: c.body,
        createdAt: c.created_at, username: c.profiles?.username ?? "unknown",
      }));
    },

    async addComment(postId, body) {
      const me = requireMe();
      body = body.trim();
      if (!body || body.length > 500) throw new Error("Comments are 1–500 characters.");
      const c = must(await sb.from("comments").insert({ post_id: postId, body }).select("id,created_at").single());
      return { id: String(c.id), postId: String(postId), userId: me.id, body, createdAt: c.created_at, username: me.username };
    },

    async deleteComment(id) {
      requireMe();
      must(await sb.from("comments").delete().eq("id", id));
    },

    async getProfile(username) {
      const user = must(await sb.from("profiles").select("id,username,created_at")
        .eq("username", String(username).toLowerCase()).maybeSingle());
      if (!user) return null;
      const posts = must(await sb.from("posts").select("created_at,like_count,challenge_date,breed")
        .eq("user_id", user.id).limit(5000));
      const { count } = await sb.from("comments").select("id", { count: "exact", head: true }).eq("user_id", user.id);
      return {
        user: { id: user.id, username: user.username, createdAt: user.created_at },
        stats: computeStats(posts.map(p => ({
          createdAt: p.created_at, likes: p.like_count, challengeDate: p.challenge_date, breed: p.breed,
        })), count || 0),
      };
    },

    async report(postId, reason) {
      requireMe();
      const { error } = await sb.from("reports").insert({ post_id: postId, reason });
      if (error && error.code !== "23505") throw new Error(friendly(error));
    },
  };
}

function friendly(error) {
  const msg = error?.message || String(error);
  if (/rate limit/i.test(msg)) return "Slow down a little and try again in a minute.";
  if (/JWT|not authorized|row-level security/i.test(msg)) return "Please log in again.";
  if (/Failed to fetch|NetworkError/i.test(msg)) return "Network problem. Check your connection and try again.";
  return msg;
}
