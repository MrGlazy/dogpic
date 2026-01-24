// main.js
const memeGrid = document.getElementById("memeGrid");
const categoryScroll = document.getElementById("categoryScroll");
const searchInput = document.getElementById("searchInput");
const currentLabel = document.getElementById("currentLabel");
const dogOfDay = document.getElementById("dogOfDay");

const modal = document.getElementById("modal");
const modalTitle = document.getElementById("modalTitle");
const modalImage = document.getElementById("modalImage");
const modalAge = document.getElementById("modalAge");
const modalDate = document.getElementById("modalDate");
const modalClose = document.getElementById("modalClose");
const likeBtn = document.getElementById("likeBtn");
const shareBtn = document.getElementById("shareBtn");
const likesCount = document.getElementById("likesCount");

let memes = Array.isArray(dogs) ? dogs : [];
let categories = ["All", "Puppies", "Working Dogs", "Small Breeds", "Big Dogs"];
let currentCategory = "All";
let liked = {};
let currentDog = null;

// --- Categories ---
function renderCategories() {
  categoryScroll.innerHTML = "";
  categories.forEach(cat => {
    const btn = document.createElement("button");
    btn.textContent = cat;
    btn.className = `px-4 py-2 rounded-full border transition ${
      cat === currentCategory ? "bg-blue-600 text-white" : "bg-white"
    }`;
    btn.addEventListener("click", () => {
      currentCategory = cat;
      currentLabel.textContent = cat;
      renderCategories();
      renderDogs(memes);
    });
    categoryScroll.appendChild(btn);
  });
}

// --- Dog Cards ---
function createCard(dog) {
  const card = document.createElement("div");
  card.className = "bg-white rounded-2xl shadow hover:shadow-xl cursor-pointer fade-in";
  card.innerHTML = `
    <img src="${dog.image}" class="w-full h-56 object-cover">
    <div class="p-4">
      <p class="font-semibold">${dog.title}</p>
      <p class="text-sm text-gray-500">${dog.caption}</p>
    </div>
  `;
  card.addEventListener("click", () => openModal(dog));
  return card;
}

function renderDogs(list) {
  memeGrid.innerHTML = "";
  list.forEach(dog => {
    if (currentCategory !== "All" && dog.category !== currentCategory) return;
    memeGrid.appendChild(createCard(dog));
  });
}

// --- Dog of the Day ---
function pickDogOfDay() {
  if (!memes.length) return;
  const index = new Date().getDate() % memes.length;
  const dog = memes[index];
  dogOfDay.innerHTML = `
    <img src="${dog.image}" class="rounded-xl mb-3">
    <p class="font-bold">${dog.title}</p>
    <p class="text-sm text-gray-500">${dog.caption}</p>
  `;
}

// --- Modal ---
function openModal(dog) {
  currentDog = dog;
  modalTitle.textContent = dog.title;
  modalImage.src = dog.image;
  modalAge.textContent = dog.age;
  modalDate.textContent = dog.datePosted;
  likesCount.textContent = `${liked[dog.id] || 0} likes`;
  modal.style.display = "flex";
}
function closeModal() {
  modal.style.display = "none";
  currentDog = null;
}
modalClose.addEventListener("click", closeModal);
modal.addEventListener("click", e => { if(e.target === modal) closeModal(); });

// --- Likes ---
likeBtn.addEventListener("click", () => {
  if(!currentDog) return;
  liked[currentDog.id] = (liked[currentDog.id] || 0) + 1;
  likesCount.textContent = `${liked[currentDog.id]} likes`;
});

// --- Search ---
searchInput.addEventListener("input", () => {
  const q = searchInput.value.toLowerCase();
  renderDogs(memes.filter(d =>
    d.title.toLowerCase().includes(q) || d.caption.toLowerCase().includes(q)
  ));
});

// --- Initial Render ---
renderCategories();
renderDogs(memes);
pickDogOfDay();
