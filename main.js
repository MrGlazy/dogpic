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
const likesCount = document.getElementById("likesCount");

let memes = dogs;
let currentCategory = "All";
let liked = {};
let currentDog = null;

const categories = ["All", "Puppies", "Working Dogs", "Small Breeds", "Big Dogs"];

function renderCategories() {
  categoryScroll.innerHTML = "";
  categories.forEach(cat => {
    const btn = document.createElement("button");
    btn.textContent = cat;
    btn.className = `px-4 py-2 rounded-full border ${
      cat === currentCategory ? "bg-blue-600 text-white" : "bg-white"
    }`;
    btn.onclick = () => {
      currentCategory = cat;
      currentLabel.textContent = cat;
      renderCategories();
      renderDogs(memes);
    };
    categoryScroll.appendChild(btn);
  });
}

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
  card.onclick = () => openModal(dog);
  return card;
}

function renderDogs(list) {
  memeGrid.innerHTML = "";
  list.forEach(dog => {
    if (currentCategory !== "All" && dog.category !== currentCategory) return;
    memeGrid.appendChild(createCard(dog));
  });
}

function pickDogOfDay() {
  const index = new Date().getDate() % memes.length;
  const dog = memes[index];
  dogOfDay.innerHTML = `
    <img src="${dog.image}" class="rounded-xl mb-3">
    <p class="font-bold">${dog.title}</p>
    <p class="text-sm text-gray-500">${dog.caption}</p>
  `;
}

function openModal(dog) {
  currentDog = dog;
  modalTitle.textContent = dog.title;
  modalImage.src = dog.image;
  modalAge.textContent = dog.age;
  modalDate.textContent = dog.datePosted;
  likesCount.textContent = `${liked[dog.id] || 0} likes`;
  modal.style.display = "flex";
}

modalClose.onclick = () => modal.style.display = "none";
modal.onclick = e => e.target === modal && (modal.style.display = "none");

likeBtn.onclick = () => {
  if (!currentDog) return;
  liked[currentDog.id] = (liked[currentDog.id] || 0) + 1;
  likesCount.textContent = `${liked[currentDog.id]} likes`;
};

searchInput.oninput = () => {
  const q = searchInput.value.toLowerCase();
  renderDogs(memes.filter(d =>
    d.title.toLowerCase().includes(q) ||
    d.caption.toLowerCase().includes(q)
  ));
};

renderCategories();
renderDogs(memes);
pickDogOfDay();
