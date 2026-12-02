/** Agorot to "₪30" (whole shekels when round). */
export function shekels(agorot: number | null | undefined): string {
  if (agorot == null) return '';
  const value = agorot / 100;
  return `₪${Number.isInteger(value) ? value : value.toFixed(2)}`;
}

export function minutes(seconds: number): string {
  return `${Math.max(1, Math.round(seconds / 60))} דק׳`;
}

export function km(meters: number): string {
  return `${(meters / 1000).toFixed(1)} ק״מ`;
}

/** Straight-line distance in meters. */
export function distanceM(a: { lat: number; lng: number }, b: { lat: number; lng: number }): number {
  const r = 6371000;
  const toRad = (d: number) => (d * Math.PI) / 180;
  const dLat = toRad(b.lat - a.lat);
  const dLng = toRad(b.lng - a.lng);
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(a.lat)) * Math.cos(toRad(b.lat)) * Math.sin(dLng / 2) ** 2;
  return 2 * r * Math.asin(Math.min(1, Math.sqrt(h)));
}
