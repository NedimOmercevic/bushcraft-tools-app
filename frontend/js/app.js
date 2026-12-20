import { api, hasToken, setToken } from "./api.js";
import { getWeather } from "./weather-service.js";
import { bindAdmin } from "./admin.js";

const root = document.querySelector("#view-root");
const logout = document.querySelector("#logout");
const views = {
  dashboard: "dashboard", catalog: "catalog", details: "tool-details",
  login: "login", profile: "profile", weather: "weather", admin: "admin",
};
let user = null;

function updateNav(route) {
  document.querySelectorAll("[data-route]").forEach((link) => {
    const name = link.dataset.route;
    link.hidden = (name === "profile" && !user) ||
      (name === "admin" && user?.role !== "admin") || (name === "login" && Boolean(user));
    link.classList.toggle("active", name === route);
  });
  logout.hidden = !user;
}

function status(view, message, error = false) {
  const notice = view.querySelector("[role=status]");
  notice.textContent = message;
  notice.className = message ? `alert ${error ? "alert-danger" : "alert-success"}` : "";
}

function element(tag, content, className) {
  const node = document.createElement(tag);
  node.textContent = content ?? "";
  if (className) node.className = className;
  return node;
}

function detailLink(tool, label = tool.name) {
  const link = element("a", label);
  link.href = `#/details/${tool.id}`;
  return link;
}

function toolMeta(tool) {
  const stock = Number(tool.stock);
  return [tool.brand, `Price ${Number(tool.price).toFixed(2)}`, stock ? `${stock} in stock` : "Out of stock"]
    .filter(Boolean).join(" / ");
}

function run(view, button, action) {
  return async (event) => {
    event.preventDefault();
    button.disabled = true;
    status(view, "");
    try {
      await action();
    } catch (error) {
      status(view, error.message, true);
    } finally {
      button.disabled = false;
    }
  };
}

function bindForm(view, form, action) {
  form.addEventListener("submit", run(view, form.querySelector("button"), () =>
    action(Object.fromEntries(new FormData(form)))));
}

async function dashboard(view) {
  const box = view.querySelector("#dash-personal");
  if (!user) {
    box.append(element("p", "Sign in to save gear, write reviews, and see your own kit."));
    return;
  }
  const [tools, reviews, favorites] = await Promise.all([
    api("tools"),
    api(`reviews?user_id=${encodeURIComponent(user.id)}`),
    api("favorites"),
  ]);
  box.append(element("h2", `Welcome back, ${user.display_name}`));
  const row = element("div", "", "row g-3");
  for (const [label, value] of [
    ["Tools in the guide", tools.length],
    ["Your reviews", reviews.length],
    ["Saved gear", favorites.length],
  ]) {
    const column = element("div", "", "col-md-4");
    const card = element("article", "", "paper-panel p-3 h-100");
    card.append(element("p", label, "mb-1"), element("p", String(value), "h3 mb-0"));
    column.append(card);
    row.append(column);
  }
  box.append(row);
  if (user.role === "admin") {
    const link = element("a", "Open the admin panel", "btn btn-ember mt-3");
    link.href = "#/admin";
    box.append(link);
  }
}

async function catalog(view) {
  const [tools, categories] = await Promise.all([api("tools"), api("categories")]);
  const search = view.querySelector("#gear-search");
  const filter = view.querySelector("#gear-category");
  const results = view.querySelector("#gear-list");
  categories.forEach((category) => filter.add(new Option(category.name, category.id)));
  function render() {
    const term = search.value.trim().toLowerCase();
    const visible = tools.filter((tool) =>
      (!filter.value || String(tool.category_id) === filter.value) &&
      [tool.name, tool.brand, tool.description].join(" ").toLowerCase().includes(term));
    results.replaceChildren();
    for (const category of categories) {
      const records = visible.filter((tool) => String(tool.category_id) === String(category.id));
      if (!records.length) continue;
      const chapter = element("section", "", "gear-chapter");
      const grid = element("div", "", "gear-grid");
      for (const tool of records) {
        const card = element("article", "", "paper-panel gear-card");
        card.append(element("h3", tool.name, "h5"), element("p", toolMeta(tool), "gear-meta"),
          element("p", tool.description), detailLink(tool, "Read field notes"));
        card.querySelector("a").setAttribute("aria-label", `Read field notes for ${tool.name}`);
        grid.append(card);
      }
      chapter.append(element("h2", category.name), grid);
      results.append(chapter);
    }
    if (!results.children.length) results.append(element("p", "No gear matches your filters."));
  }
  search.addEventListener("input", render);
  filter.addEventListener("change", render);
  render();
}

async function details(view, id) {
  if (!/^[1-9][0-9]*$/.test(id ?? "")) throw new Error("Choose a tool from the field guide.");
  const viewer = user;
  const [tool, reviews, favorites] = await Promise.all([
    api(`tools/${id}`), api(`reviews?tool_id=${id}`), viewer ? api("favorites") : [],
  ]);
  const toolBox = view.querySelector("#tool");
  toolBox.append(element("h1", tool.name), element("p", toolMeta(tool), "gear-meta"),
    element("p", tool.description));
  const reviewList = view.querySelector("#review-list");
  for (const review of reviews) {
    const note = element("article", "", "mb-3");
    note.append(element("h3", `${review.rating} / 5 - ${review.display_name || "Field reviewer"}`, "h6"),
      element("p", review.comment));
    reviewList.append(note);
  }
  if (!reviews.length) reviewList.append(element("p", "No field reviews yet."));
  if (!viewer) {
    view.querySelector("#review-login").hidden = false;
    return;
  }
  let favorite = favorites.find((item) => String(item.tool_id) === String(tool.id));
  const save = element("button", favorite ? "Remove from saved gear" : "Save gear", "btn btn-outline-success");
  toolBox.append(save);
  save.addEventListener("click", run(view, save, async () => {
    if (favorite) {
      await api(`favorites/${favorite.id}`, "DELETE");
      favorite = null;
    } else {
      favorite = await api("favorites", "POST", { tool_id: tool.id });
    }
    save.textContent = favorite ? "Remove from saved gear" : "Save gear";
  }));
  const form = view.querySelector("#review-form");
  const mine = reviews.find((review) => String(review.user_id) === String(viewer.id));
  form.hidden = false;
  if (mine) {
    form.elements.rating.value = mine.rating;
    form.elements.comment.value = mine.comment ?? "";
    const remove = view.querySelector("#delete-review");
    remove.hidden = false;
    remove.addEventListener("click", run(view, remove, async () => {
      await api(`reviews/${mine.id}`, "DELETE");
      if (view.isConnected) await navigate();
    }));
  }
  bindForm(view, form, async (fields) => {
    if (mine) await api(`reviews/${mine.id}`, "PATCH", fields);
    else await api("reviews", "POST", { ...fields, tool_id: tool.id });
    if (view.isConnected) await navigate();
  });
}

function login(view) {
  const signIn = async ({ email, password }) => {
    const result = await api("auth/login", "POST", { email, password });
    setToken(result.token);
    user = result.user;
    window.location.hash = "#/catalog";
  };
  bindForm(view, view.querySelector("#login-form"), signIn);
  bindForm(view, view.querySelector("#register-form"), async (fields) => {
    await api("auth/register", "POST", fields);
    await signIn(fields);
  });
}

async function profile(view) {
  const [account, favorites, tools] = await Promise.all([api("me"), api("favorites"), api("tools")]);
  const form = view.querySelector("#profile-form");
  const list = view.querySelector("#favorite-list");
  view.querySelector("#profile-role").textContent = account.role === "admin" ? "Administrator" : "Member";
  form.elements.display_name.value = account.display_name;
  form.elements.email.value = account.email;
  bindForm(view, form, async (fields) => {
    if (!fields.password) delete fields.password;
    user = await api("me", "PATCH", fields);
    form.elements.password.value = "";
    status(view, "Profile saved.");
  });
  for (const favorite of favorites) {
    const tool = tools.find((record) => String(record.id) === String(favorite.tool_id));
    if (!tool) continue;
    const row = element("div", "", "record-row");
    const remove = element("button", "Remove", "btn btn-sm btn-outline-danger");
    remove.addEventListener("click", run(view, remove, async () => {
      await api(`favorites/${favorite.id}`, "DELETE");
      row.remove();
      if (!list.children.length) list.append(element("p", "No saved gear yet."));
    }));
    row.append(detailLink(tool), remove);
    list.append(row);
  }
  if (!list.children.length) list.append(element("p", "No saved gear yet."));
}

function weather(view) {
  const form = view.querySelector("#weather-form");
  const message = view.querySelector("#weather-status");
  const result = view.querySelector("#weather-result");
  form.addEventListener("submit", run(view, form.querySelector("button"), async () => {
    result.hidden = true;
    message.textContent = "Checking weather...";
    try {
      const report = await getWeather(form.elements.city.value.trim());
      view.querySelector("#weather-location").textContent = report.city;
      view.querySelector("#weather-temperature").textContent = `${report.temperature_c} \u00b0C`;
      view.querySelector("#weather-condition").textContent = report.condition;
      view.querySelector("#weather-details").textContent =
        `Wind ${report.wind_kmh} km/h / Precipitation ${report.precipitation_mm_1h} mm in the preceding hour`;
      const source = view.querySelector("#weather-source");
      source.textContent = report.source;
      source.href = report.source === "Open-Meteo" ? "https://open-meteo.com/" : "https://openweathermap.org/";
      view.querySelector("#weather-tips").replaceChildren(...report.tips.map((tip) => element("li", tip)));
      result.hidden = false;
    } finally {
      message.textContent = "";
    }
  }));
}

async function navigate() {
  const [name, id] = window.location.hash.replace(/^#\/?/, "").split("/");
  const route = Object.hasOwn(views, name) ? name : "catalog";
  updateNav(route);
  const view = element("div");
  const notice = element("div");
  notice.setAttribute("role", "status");
  view.append(notice);
  root.replaceChildren(view);
  if ((route === "profile" || route === "admin") && !user) {
    window.location.hash = "#/login";
    return;
  }
  if (route === "admin" && user.role !== "admin") {
    status(view, "You do not have permission to open the admin panel.", true);
    return;
  }
  try {
    const response = await fetch(`views/${views[route]}.html`);
    if (!response.ok) throw new Error("Could not load this view.");
    view.innerHTML = await response.text();
    view.prepend(notice);
    const bind = { dashboard, catalog, details, login, profile, weather };
    if (route === "admin") await bindAdmin(view, { element, run, bindForm, status });
    else await bind[route]?.(view, id);
  } catch (error) {
    view.prepend(notice);
    status(view, error.message, true);
  }
}

logout.addEventListener("click", async () => {
  if (!logout.disabled) {
    logout.disabled = true;
    try {
      await api("auth/logout", "POST");
    } catch (error) {
      if (error.status !== 401) {
        status(root.firstElementChild, error.message, true);
        return;
      }
    } finally {
      logout.disabled = false;
    }
    setToken(null);
    user = null;
    if (window.location.hash === "#/catalog") await navigate();
    else window.location.hash = "#/catalog";
  }
});

if (hasToken()) {
  try {
    user = await api("me");
  } catch (error) {
    if (error.status === 401) setToken(null);
  }
}
window.addEventListener("hashchange", navigate);
navigate();
