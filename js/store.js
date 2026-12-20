// js/store.js
// Picks the data backend: your Hostinger server (PHP + MySQL), or demo mode (browser storage).
// Both expose the same functions, so the rest of the app doesn't care which runs.
import { CONFIG } from "./config.js?v=18";

export async function createStore() {
  if (CONFIG.backend === "demo") {
    const { createLocalStore } = await import("./store-local.js?v=18");
    return createLocalStore();
  }
  const { createApiStore } = await import("./store-api.js?v=18");
  return createApiStore(CONFIG);
}

export const USERNAME_RE = /^[a-z0-9_]{3,20}$/;
export function cleanUsername(raw) {
  const name = String(raw || "").trim().toLowerCase().replace(/^@/, "");
  if (!USERNAME_RE.test(name)) throw new Error("Usernames are 3–20 characters: letters, numbers and _ only.");
  return name;
}

export function checkPostInput({ dogName, breed, caption }) {
  if (!dogName || dogName.length > 40) throw new Error("Give your dog a name (up to 40 characters).");
  if (!breed || breed.length > 60) throw new Error("Pick a breed, or choose “Mixed breed”.");
  if (caption.length > 300) throw new Error("Captions can be up to 300 characters.");
}
