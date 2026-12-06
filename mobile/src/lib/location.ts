import * as Location from 'expo-location';
import { useEffect, useState } from 'react';

import type { LatLng } from './types';

/** The phone's position, or null while unknown or when permission is denied. */
export function useMyLocation(): { location: LatLng | null; denied: boolean } {
  const [location, setLocation] = useState<LatLng | null>(null);
  const [denied, setDenied] = useState(false);

  useEffect(() => {
    let sub: Location.LocationSubscription | null = null;
    (async () => {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== 'granted') {
        setDenied(true);
        return;
      }
      const first = await Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced });
      setLocation({ lat: first.coords.latitude, lng: first.coords.longitude });
      sub = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.Balanced, distanceInterval: 25 },
        (p) => setLocation({ lat: p.coords.latitude, lng: p.coords.longitude }),
      );
    })();
    return () => sub?.remove();
  }, []);

  return { location, denied };
}

/** Best-effort street address in Hebrew for a point. */
export async function addressFor(p: LatLng): Promise<string | null> {
  try {
    const [r] = await Location.reverseGeocodeAsync({ latitude: p.lat, longitude: p.lng });
    if (!r) return null;
    return [r.street && `${r.street}${r.streetNumber ? ` ${r.streetNumber}` : ''}`, r.city].filter(Boolean).join(', ') || r.name || null;
  } catch {
    return null;
  }
}

/** Typed address -> up to 5 matching places in Israel, labelled in Hebrew. */
export async function searchAddress(query: string): Promise<{ lat: number; lng: number; address: string }[]> {
  const q = query.trim();
  if (q.length < 2) return [];
  try {
    const hits = (await Location.geocodeAsync(/ישראל|israel/i.test(q) ? q : `${q}, ישראל`)).slice(0, 5);
    const places = await Promise.all(hits.map(async (h) => {
      const p = { lat: h.latitude, lng: h.longitude };
      return { ...p, address: (await addressFor(p)) ?? q };
    }));
    // Drop duplicates that resolve to the same label.
    return places.filter((p, i) => places.findIndex((o) => o.address === p.address) === i);
  } catch {
    return [];
  }
}
