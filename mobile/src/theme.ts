/**
 * Design version 3 tokens (2026-12-23): one dark look for both apps.
 * Dark ground, thin borders, one accent that runs from pink to cyan, Rubik.
 */
export const colors = {
  bg: '#05080F',
  card: '#0E1118',
  raised: '#141A26',
  line: 'rgba(255,255,255,0.09)',
  lineStrong: 'rgba(255,255,255,0.14)',
  text: '#F1F5F9',
  soft: '#CBD5E1',
  muted: '#94A3B8',
  pink: '#D97CF9',
  cyan: '#5DD4F2',
  /** Text and icons on the accent gradient. */
  onAccent: '#05080F',
  plate: '#FFD84D',
  star: '#FBBF24',
  danger: '#FCA5A5',
  dangerBg: '#2A1418',
  dangerLine: 'rgba(248,113,113,0.35)',
  map: '#0A0F19',
};

/** The accent: a pink-to-cyan gradient, for primary buttons and highlights. */
export const accent = {
  backgroundImage: 'linear-gradient(100deg, #D97CF9 0%, #A78BFA 50%, #5DD4F2 100%)',
} as const;

/** Soft glow around the main action. */
export const glow = { boxShadow: '0 0 22px 0 rgba(217, 124, 249, 0.35)' } as const;

/** The two soft lights behind every screen. */
export const backdrop = {
  backgroundImage:
    'radial-gradient(120% 55% at 90% -8%, rgba(217,124,249,0.20) 0%, rgba(217,124,249,0) 60%), radial-gradient(90% 45% at 0% 108%, rgba(93,212,242,0.16) 0%, rgba(93,212,242,0) 60%)',
} as const;

export const fonts = {
  regular: 'Rubik_400Regular',
  medium: 'Rubik_500Medium',
  bold: 'Rubik_700Bold',
  heavy: 'Rubik_800ExtraBold',
  black: 'Rubik_900Black',
};

export const radius = { s: 14, m: 20, l: 28, pill: 999 };

/** A dark Google Maps style, so the map sits quietly under the route. */
export const darkMapStyle = [
  { elementType: 'geometry', stylers: [{ color: '#0A0F19' }] },
  { elementType: 'labels.text.fill', stylers: [{ color: '#8A96AB' }] },
  { elementType: 'labels.text.stroke', stylers: [{ color: '#05080F' }] },
  { elementType: 'labels.icon', stylers: [{ visibility: 'off' }] },
  { featureType: 'administrative', elementType: 'geometry', stylers: [{ color: '#1C2536' }] },
  { featureType: 'poi', stylers: [{ visibility: 'off' }] },
  { featureType: 'poi.park', elementType: 'geometry', stylers: [{ visibility: 'on' }, { color: '#0D1A16' }] },
  { featureType: 'road', elementType: 'geometry', stylers: [{ color: '#1A2232' }] },
  { featureType: 'road', elementType: 'geometry.stroke', stylers: [{ color: '#0A0F19' }] },
  { featureType: 'road.highway', elementType: 'geometry', stylers: [{ color: '#253047' }] },
  { featureType: 'road.arterial', elementType: 'labels.text.fill', stylers: [{ color: '#A9B4C6' }] },
  { featureType: 'transit', stylers: [{ visibility: 'off' }] },
  { featureType: 'water', elementType: 'geometry', stylers: [{ color: '#0B1A2A' }] },
  { featureType: 'water', elementType: 'labels.text.fill', stylers: [{ color: '#4A6A8A' }] },
];
