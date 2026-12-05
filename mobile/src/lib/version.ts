import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import * as Updates from 'expo-updates';

const pad = (n: number) => String(n).padStart(2, '0');

/**
 * "גרסה 1.0.0 · עדכון 05.12 18:20": the app version plus when the running
 * over-the-air update was published, so every update shows a new label.
 */
export function versionLabel(): string {
  const base = `גרסה ${Constants.expoConfig?.version ?? '?'}`;
  const at = !Updates.isEmbeddedLaunch ? Updates.createdAt : null;
  if (!at) return base;
  return `${base} · עדכון ${pad(at.getDate())}.${pad(at.getMonth() + 1)} ${pad(at.getHours())}:${pad(at.getMinutes())}`;
}

const SEEN_KEY = 'derech_seen_update_id';

/** True once, on the first launch of a newly installed update. */
export async function justUpdated(): Promise<boolean> {
  const id = Updates.updateId;
  if (!id || Updates.isEmbeddedLaunch) return false;
  try {
    const seen = await SecureStore.getItemAsync(SEEN_KEY);
    if (seen === id) return false;
    await SecureStore.setItemAsync(SEEN_KEY, id);
    return true;
  } catch {
    return false;
  }
}
