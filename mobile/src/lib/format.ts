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

const DAYS = ['ראשון', 'שני', 'שלישי', 'רביעי', 'חמישי', 'שישי', 'שבת'];

/** "היום 18:30", "מחר 07:15" or "יום שלישי 9.12 18:30". */
export function when(iso: string | Date): string {
  const d = typeof iso === 'string' ? new Date(iso) : iso;
  const pad = (n: number) => String(n).padStart(2, '0');
  const time = `${pad(d.getHours())}:${pad(d.getMinutes())}`;
  const start = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const days = Math.round((start(d) - start(new Date())) / 86400000);
  if (days === 0) return `היום ${time}`;
  if (days === 1) return `מחר ${time}`;
  return `יום ${DAYS[d.getDay()]} ${d.getDate()}.${d.getMonth() + 1} ${time}`;
}

/** "מזומן" / "ביט" ("card" only on old rides). */
export function payLabel(m: string): string {
  return m === 'bit' ? 'ביט' : m === 'card' ? 'כרטיס' : 'מזומן';
}

/** "+972501234567" -> "050-1234567", the way Israelis type it into Bit. */
export function localPhone(p: string): string {
  const m = p.replace(/\D/g, '').match(/^(?:972)?0?(5\d)(\d{7})$/);
  return m ? `0${m[1]}-${m[2]}` : p;
}
