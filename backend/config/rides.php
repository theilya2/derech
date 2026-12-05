<?php

return [
    // Tariff in agorot. Placeholder numbers until the real tariff is set
    // (licensed taxis follow the Ministry of Transport tariff).
    'fare' => [
        'base' => (int) env('FARE_BASE', 1200),
        'per_km' => (int) env('FARE_PER_KM', 300),
        'per_minute' => (int) env('FARE_PER_MINUTE', 70),
        'minimum' => (int) env('FARE_MINIMUM', 3000),
        'round_to' => 100, // round to whole shekels
    ],

    'currency' => 'ILS',

    // Matching: 'bids' (drivers nearby offer a price, the passenger picks)
    // or 'nearest' (offer to one driver at a time at the tariff price).
    'matching' => env('RIDES_MATCHING', 'bids'),
    // Defaults for the admin settings bid_radius_km / bid_window_s.
    'bid_radius_km' => 10,
    'bid_window_s' => 60,
    // After the window, how long the passenger can still pick an offer.
    'bid_choose_grace_s' => 120,

    // Dispatch
    'search_radius_m' => (int) env('RIDES_SEARCH_RADIUS_M', 5000),
    'offer_timeout_s' => (int) env('RIDES_OFFER_TIMEOUT_S', 30),
    'max_offers' => (int) env('RIDES_MAX_OFFERS', 8),
    'location_stale_after_s' => (int) env('RIDES_LOCATION_STALE_AFTER_S', 120),

    // Used when no maps API key is configured.
    'fallback' => [
        'road_factor' => 1.3,
        'avg_speed_kmh' => 30,
    ],

    'google_maps_key' => env('GOOGLE_MAPS_API_KEY'),

    'otp' => [
        'ttl_s' => 300,
        'max_attempts' => 5,
        'length' => 6,
    ],
];
