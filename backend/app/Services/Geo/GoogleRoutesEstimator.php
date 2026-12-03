<?php

namespace App\Services\Geo;

use Illuminate\Support\Facades\Http;
use Throwable;

/** Driving distance and time from the Google Routes API, with a fallback. */
class GoogleRoutesEstimator implements RouteEstimator
{
    public function __construct(
        private string $apiKey,
        private RouteEstimator $fallback,
    ) {}

    public function estimate(Point $from, Point $to): RouteEstimate
    {
        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'X-Goog-Api-Key' => $this->apiKey,
                    'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration',
                ])
                ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                    'origin' => ['location' => ['latLng' => ['latitude' => $from->lat, 'longitude' => $from->lng]]],
                    'destination' => ['location' => ['latLng' => ['latitude' => $to->lat, 'longitude' => $to->lng]]],
                    'travelMode' => 'DRIVE',
                    'routingPreference' => 'TRAFFIC_AWARE',
                    'languageCode' => 'he',
                ])
                ->throw();

            $route = $response->json('routes.0');
            if (! $route) {
                return $this->fallback->estimate($from, $to);
            }

            return new RouteEstimate(
                (int) $route['distanceMeters'],
                (int) rtrim($route['duration'], 's'),
            );
        } catch (Throwable $e) {
            report($e);

            return $this->fallback->estimate($from, $to);
        }
    }
}
