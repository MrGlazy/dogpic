// js/badges.js
// Badges are worked out from a user's activity, so there's nothing extra to store.
// Locked badges show progress bars on profiles, which nudges people to post again.

export const BADGES = [
  { id: "first_post", emoji: "🐾", name: "First Paw", desc: "Share your first dog pic", stat: "posts", goal: 1 },
  { id: "posts10", emoji: "📸", name: "Shutterpup", desc: "Share 10 pics", stat: "posts", goal: 10 },
  { id: "posts50", emoji: "🦮", name: "Pack Leader", desc: "Share 50 pics", stat: "posts", goal: 50 },
  { id: "likes10", emoji: "💛", name: "Good Dog", desc: "Get 10 likes", stat: "likes", goal: 10 },
  { id: "likes100", emoji: "❤️", name: "Fan Favorite", desc: "Get 100 likes", stat: "likes", goal: 100 },
  { id: "likes1000", emoji: "🌟", name: "Superstar", desc: "Get 1,000 likes", stat: "likes", goal: 1000 },
  { id: "comments25", emoji: "💬", name: "Social Butterfly", desc: "Leave 25 comments", stat: "comments", goal: 25 },
  { id: "streak3", emoji: "🔥", name: "On a Roll", desc: "Post 3 days in a row", stat: "bestStreak", goal: 3 },
  { id: "streak7", emoji: "🗓️", name: "Daily Walker", desc: "Post 7 days in a row", stat: "bestStreak", goal: 7 },
  { id: "streak30", emoji: "🏆", name: "Unstoppable", desc: "Post 30 days in a row", stat: "bestStreak", goal: 30 },
  { id: "challenge1", emoji: "🎯", name: "Challenger", desc: "Enter a daily challenge", stat: "challenges", goal: 1 },
  { id: "challenge10", emoji: "🥇", name: "Challenge Champ", desc: "Enter 10 daily challenges", stat: "challenges", goal: 10 },
  { id: "breeds3", emoji: "🌍", name: "Breed Explorer", desc: "Post 3 different breeds", stat: "breeds", goal: 3 },
  { id: "invite1", emoji: "🤝", name: "Friend Finder", desc: "Invite a friend who shares their dog", stat: "invites", goal: 1 },
  { id: "invite5", emoji: "📣", name: "Ambassador", desc: "Invite 5 friends who share their dogs", stat: "invites", goal: 5 },
];

function longestRun(dayKeys) {
  const days = [...new Set(dayKeys)].map(k => Date.parse(k + "T00:00:00Z") / 864e5).sort((a, b) => a - b);
  let best = 0, run = 0, prev = null;
  for (const d of days) {
    run = prev !== null && d === prev + 1 ? run + 1 : 1;
    best = Math.max(best, run);
    prev = d;
  }
  return best;
}

// posts: [{ createdAt, likes, challengeDate, breed }]
export function computeStats(posts, commentCount, invites = 0) {
  return {
    posts: posts.length,
    likes: posts.reduce((n, p) => n + (p.likes || 0), 0),
    comments: commentCount,
    bestStreak: longestRun(posts.map(p => String(p.createdAt).slice(0, 10))),
    challenges: new Set(posts.filter(p => p.challengeDate).map(p => p.challengeDate)).size,
    breeds: new Set(posts.map(p => p.breed)).size,
    invites: invites || 0,
  };
}

export function computeBadges(stats) {
  return BADGES.map(b => {
    const current = Math.min(stats[b.stat] || 0, b.goal);
    return { ...b, current, earned: current >= b.goal, progress: current / b.goal };
  });
}
