import { api } from "./api.js";

const schemas = {
  tools: [
    { name: "name", label: "Name", required: true, maxLength: 150 },
    { name: "brand", label: "Brand", maxLength: 100 },
    { name: "category_id", label: "Category", required: true },
    { name: "description", label: "Description", type: "textarea", maxLength: 4000 },
    { name: "price", label: "Price", type: "number", min: 0, step: "0.01", required: true },
    { name: "stock", label: "Stock", type: "number", min: 0, step: "1" },
  ],
  categories: [
    { name: "name", label: "Name", required: true, maxLength: 100 },
    { name: "slug", label: "Slug", required: true, maxLength: 100, pattern: "[a-z0-9]+(-[a-z0-9]+)*" },
  ],
  users: [
    { name: "display_name", label: "Display name", required: true, maxLength: 100 },
    { name: "email", label: "Email", type: "email", required: true, maxLength: 255 },
    { name: "role", label: "Role", required: true },
    { name: "password", label: "Password", type: "password", minLength: 8, maxLength: 72, autocomplete: "new-password" },
  ],
  favorites: [
    { name: "user_id", label: "Account", required: true },
    { name: "tool_id", label: "Tool", required: true },
  ],
};

export async function bindAdmin(view, { element, run, bindForm, status }) {
  const resource = view.querySelector("#admin-resource");
  const records = view.querySelector("#admin-records");
  const editor = view.querySelector("#admin-editor");
  let request = 0;

  function edit(path, record, lookups) {
    editor.replaceChildren(element("h2", record ? "Edit record" : "Add record"));
    const form = element("form");
    for (const { name, label, type, ...attributes } of schemas[path]) {
      const wrapper = element("label", label);
      let input;
      if (name === "category_id" || name === "role" || name === "user_id" || name === "tool_id") {
        input = element("select", "", "form-select");
        const options = name === "category_id"
          ? lookups.categories.map((category) => [category.id, category.name])
          : name === "user_id"
            ? lookups.users.map((account) => [account.id, account.email])
            : name === "tool_id"
              ? lookups.tools.map((tool) => [tool.id, tool.name])
              : [["user", "User"], ["admin", "Administrator"]];
        if (name !== "role") input.add(new Option("Choose", ""));
        for (const [value, text] of options) input.add(new Option(text, value));
      } else {
        input = element(type === "textarea" ? "textarea" : "input", "", "form-control");
        if (input.tagName === "INPUT") input.type = type ?? "text";
      }
      Object.assign(input, attributes, { name });
      if (name === "password") input.required = !record;
      if (record && name !== "password") input.value = record[name] ?? "";
      if (!record && ["price", "stock"].includes(name)) input.value = "0";
      wrapper.append(input);
      form.append(wrapper);
    }
    form.append(element("button", record ? "Save changes" : "Create record", "btn btn-ember"));
    bindForm(view, form, async (fields) => {
      if (path === "users" && !fields.password) delete fields.password;
      await api(record ? `${path}/${record.id}` : path, record ? "PATCH" : "POST", fields);
      if (resource.value === path) await load();
      status(view, "Record saved.");
    });
    editor.append(form);
  }

  async function load() {
    const current = ++request;
    const path = resource.value;
    records.replaceChildren(element("p", "Loading records..."));
    editor.replaceChildren();
    const lookups = {
      categories: path === "tools" ? await api("categories") : [],
      users: path === "favorites" ? await api("users") : [],
      tools: path === "favorites" ? await api("tools") : [],
    };
    const entries = await api(path);
    if (current !== request) return;
    records.replaceChildren();
    if (path === "reviews") editor.append(element("h2", "Review moderation"), element("p", "Remove reviews from the catalog."));
    else edit(path, null, lookups);
    for (const record of entries) {
      const row = element("div", "", "record-row");
      const actions = element("div", "", "record-actions");
      const name = record.name || record.email || `Tool ${record.tool_id} / ${record.rating} out of 5`;
      const summary = element("div", name);
      if (path === "reviews" && record.comment) summary.append(element("p", record.comment, "mb-0"));
      if (schemas[path]) {
        const button = element("button", "Edit", "btn btn-sm btn-outline-success");
        button.addEventListener("click", () => edit(path, record, lookups));
        actions.append(button);
      }
      const remove = element("button", "Delete", "btn btn-sm btn-outline-danger");
      remove.addEventListener("click", run(view, remove, async () => {
        if (!window.confirm(`Delete ${name}?`)) return;
        await api(`${path}/${record.id}`, "DELETE");
        if (resource.value === path) await load();
        status(view, "Record deleted.");
      }));
      actions.append(remove);
      row.append(summary, actions);
      records.append(row);
    }
    if (!entries.length) records.append(element("p", "No records yet."));
  }

  resource.addEventListener("change", () => {
    status(view, "");
    load().catch((error) => status(view, error.message, true));
  });
  await load();
}

