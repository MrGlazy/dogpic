// js/challenge.js
// A new photo theme every day (UTC). Gives people a reason to come back and post daily.
import { dayKey } from "./utils.js?v=23";

const THEMES = [
  ["😴", "Nap time", "Catch your dog in their deepest sleep."],
  ["💨", "Zoomies", "Action shot of maximum speed."],
  ["👅", "Tongue out", "Blep, mlem or full flop: all tongues welcome."],
  ["🤔", "The head tilt", "That confused, adorable look."],
  ["🧸", "Favorite toy", "Show us the toy they'd never share."],
  ["👕", "Dressed up", "Costumes, sweaters, bandanas, hats."],
  ["🌳", "Outdoor adventure", "Parks, trails, mountains, backyards."],
  ["🛁", "Bath time", "Wet dog energy."],
  ["🍼", "Throwback puppy pic", "Show us how tiny they used to be."],
  ["👀", "Side-eye", "The judgiest look you've got."],
  ["🐱", "Best friends", "Your dog with their favorite buddy, any species."],
  ["🦴", "Treat face", "The face they make when a snack appears."],
  ["🚗", "Car ride", "Window down, ears flying."],
  ["🛋️", "Couch potato", "Peak laziness, captured."],
  ["😁", "Big smile", "Happiest dog in the world."],
  ["🐾", "Muddy paws", "Mess included."],
  ["🎾", "Fetch!", "Mid-air catches and slobbery balls."],
  ["☀️", "Sunbathing", "Finding the one sunny spot in the house."],
  ["🙃", "Weird sleeping positions", "How is that comfortable?"],
  ["🥺", "Puppy eyes", "The look that gets them everything."],
  ["🦮", "Walkies", "Your favorite walk, from their point of view."],
  ["🏖️", "Water day", "Beach, lake, pool or sprinkler."],
  ["🪁", "Ears in the wind", "Floppy ears in full flight."],
  ["👯", "Twinning", "You and your dog, matching."],
  ["🎂", "Birthday pup", "Gotcha days and birthdays."],
  ["🍕", "Snack thief", "Caught in the act."],
  ["🧣", "Cozy mode", "Blankets, beds and burrows."],
  ["🪵", "Stick collector", "The biggest stick they've ever found."],
  ["🛡️", "On guard", "Protecting the house from the mail carrier."],
  ["⏳", "Then vs now", "Puppy to grown-up glow up."],
];

export function challengeFor(key) {
  const day = Math.floor(Date.parse(key + "T00:00:00Z") / 864e5);
  const [emoji, theme, hint] = THEMES[((day % THEMES.length) + THEMES.length) % THEMES.length];
  return { date: key, emoji, theme, hint };
}

export const todayChallenge = () => challengeFor(dayKey());
