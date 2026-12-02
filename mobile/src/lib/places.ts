import * as SecureStore from 'expo-secure-store';

import type { Place } from './types';

export type SavedKind = 'home' | 'work';
const key = (k: SavedKind) => `derech.place.${k}`;

export async function getSaved(kind: SavedKind): Promise<Place | null> {
  const raw = await SecureStore.getItemAsync(key(kind));
  return raw ? (JSON.parse(raw) as Place) : null;
}

export async function setSaved(kind: SavedKind, place: Place): Promise<void> {
  await SecureStore.setItemAsync(key(kind), JSON.stringify(place));
}
