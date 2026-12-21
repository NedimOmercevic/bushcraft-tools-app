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
  const controller = new AbortController();
  const timeout = window.setTimeout(() => controller.abort(), 15000);
  let response;
  try {
    response = await fetch(new URL(`../../backend/${path}`, import.meta.url), {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body),
      signal: controller.signal,
    });
  } finally {
    window.clearTimeout(timeout);
  }
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(data.error || `Request failed (${response.status}).`);
    error.status = response.status;
    if (response.status === 401) {
      token = null;
      sessionStorage.removeItem("bushcraft-token");
      if (window.location.hash !== "#/login") window.location.hash = "#/login";
    }
    throw error;
  }
  return data;
}
