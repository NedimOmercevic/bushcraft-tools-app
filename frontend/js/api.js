let token = sessionStorage.getItem("bushcraft-token");

export function setToken(value) {
  token = value;
  if (value) sessionStorage.setItem("bushcraft-token", value);
  else sessionStorage.removeItem("bushcraft-token");
}

export function hasToken() {
  return Boolean(token);
}

export async function api(path, method = "GET", body) {
  const headers = { Accept: "application/json" };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body !== undefined) headers["Content-Type"] = "application/json";
  const response = await fetch(new URL(`../../backend/${path}`, import.meta.url), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(data.error || `Request failed (${response.status}).`);
    error.status = response.status;
    throw error;
  }
  return data;
}
