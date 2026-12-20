import { api } from "./api.js";

export function getWeather(city) {
  return api(`weather?city=${encodeURIComponent(city)}`);
}
