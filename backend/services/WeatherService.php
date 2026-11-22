<?php

declare(strict_types=1);

namespace App\Services;

final class WeatherService
{
    public function current(mixed $city): array
    {
        $city = Validation::text($city, 'city', 100);
        $configPath = __DIR__ . '/../config/config.php';
        $config = is_readable($configPath) ? require $configPath : [];
        $weather = $config['openweather'] ?? [];
        $key = $weather['api_key'] ?? '';
        if (!function_exists('curl_init')) {
            $this->fail('PHP cURL extension is missing.', 503);
        }

        if ($key === '' || $key === 'your_openweather_api_key') {
            return $this->openMeteo($city);
        }

        $url = rtrim($weather['base_url'] ?? 'https://api.openweathermap.org/data/2.5', '/')
            . '/weather?' . http_build_query(['q' => $city, 'appid' => $key, 'units' => 'metric']);
        $data = $this->request($url);
        $temperature = $data['main']['temp'] ?? null;
        $wind = $data['wind']['speed'] ?? null;
        $condition = $data['weather'][0]['description'] ?? null;
        $location = $data['name'] ?? null;
        if (!is_numeric($temperature) || !is_numeric($wind) || !is_string($condition) || !is_string($location)) {
            $this->fail('OpenWeather returned an invalid weather payload.', 502);
        }
        $precipitation = (float) ($data['rain']['1h'] ?? 0) + (float) ($data['snow']['1h'] ?? 0);
        $wet = in_array($data['weather'][0]['main'] ?? '', ['Rain', 'Drizzle', 'Snow', 'Thunderstorm'], true);
        return $this->report($location, (float) $temperature, (float) $wind * 3.6, $precipitation, $condition, $wet, 'OpenWeather');
    }

    private function openMeteo(string $city): array
    {
        [$name, $country] = array_pad(array_map('trim', explode(',', $city, 2)), 2, '');
        if ($country !== '' && !preg_match('/^[a-z]{2}$/iD', $country)) {
            throw new \InvalidArgumentException('Use a city name and optional two-letter country code.');
        }
        $query = ['name' => $name, 'count' => 1, 'language' => 'en'];
        if ($country !== '') {
            $query['countryCode'] = strtoupper($country);
        }
        $places = $this->request('https://geocoding-api.open-meteo.com/v1/search?' . http_build_query($query));
        $place = $places['results'][0] ?? null;
        if (!$place) {
            $this->fail('Geocoder returned no matching city.', 404);
        }

        $data = $this->request('https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'current' => 'temperature_2m,wind_speed_10m,weather_code',
            'hourly' => 'precipitation',
            'wind_speed_unit' => 'kmh',
            'past_hours' => 2,
            'forecast_hours' => 1,
        ]));
        $now = $data['current'] ?? [];
        $hour = substr($now['time'] ?? '', 0, 13) . ':00';
        $index = array_search($hour, $data['hourly']['time'] ?? [], true);
        $precipitation = $index === false ? null : ($data['hourly']['precipitation'][$index] ?? null);
        if (!isset($now['temperature_2m'], $now['wind_speed_10m'], $now['weather_code']) || !is_numeric($precipitation)) {
            $this->fail('Open-Meteo returned an invalid weather payload.', 502);
        }
        $code = (int) $now['weather_code'];
        $condition = match (true) {
            $code === 0 => 'Clear',
            $code <= 2 => 'Partly cloudy',
            $code === 3 => 'Overcast',
            $code <= 48 => 'Fog',
            $code <= 57 => 'Drizzle',
            $code <= 67 => 'Rain',
            $code <= 77 => 'Snow',
            $code <= 82 => 'Rain showers',
            $code <= 86 => 'Snow showers',
            default => 'Thunderstorms',
        };
        return $this->report($place['name'] . ', ' . $place['country_code'], $now['temperature_2m'],
            $now['wind_speed_10m'], (float) $precipitation, $condition, $code >= 51, 'Open-Meteo');
    }

    private function request(string $url): array
    {
        $request = curl_init($url);
        if ($request === false) {
            $this->fail('Could not initialize HTTP request.', 503);
        }
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
        ]);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($request, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        $body = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $error = curl_errno($request);
        curl_close($request);

        if ($error === CURLE_OPERATION_TIMEDOUT) {
            $this->fail('Request timed out.', 504);
        }
        if ($status === 404) {
            $this->fail('Provider returned HTTP 404.', 404);
        }
        if ($body === false || $status !== 200) {
            $this->fail("Weather provider request failed (HTTP $status, cURL $error).", 502);
        }

        $data = json_decode($body, true);
        if (!is_array($data)) {
            $this->fail('Weather provider returned invalid JSON.', 502);
        }
        return $data;
    }

    private function report(string $location, float $temperature, float $wind, float $precipitation,
        string $condition, bool $wet, string $source): array
    {
        $tips = [];
        if ($wind >= 28.8) {
            $tips[] = 'Pick a sheltered campsite and secure loose equipment.';
        }
        if ($precipitation > 0 || $wet) {
            $tips[] = 'Pack a waterproof layer and keep spare clothing dry.';
        }
        if ($temperature <= 5) {
            $tips[] = 'Bring an insulated sleeping pad and warm layers.';
        }
        if ($tips === []) {
            $tips[] = 'Check the local forecast before setting out and pack a spare layer.';
        }

        return [
            'city' => $location,
            'temperature_c' => (float) $temperature,
            'wind_kmh' => round($wind, 1),
            'precipitation_mm_1h' => $precipitation,
            'condition' => $condition,
            'tips' => $tips,
            'source' => $source,
        ];
    }

    private function fail(string $reason, int $status): never
    {
        $message = '[Weather] ' . $reason;
        $entry = '[' . date('Y-m-d H:i:s') . '] ERROR ' . $message . PHP_EOL;
        if (!@error_log($entry, 3, __DIR__ . '/../logs/error.log')) {
            error_log($message);
        }

        throw new WeatherException($status === 404
            ? 'City not found. Try a city name with its country code, such as Sarajevo,BA.'
            : 'Weather is temporarily unavailable. Please try again later.', $status);
    }
}
