import * as Updates from 'expo-updates';
import { useEffect, useState } from 'react';

export type UpdateState = 'checking' | 'downloading' | 'done';

const CHECK_TIMEOUT_MS = 6000;
const DOWNLOAD_TIMEOUT_MS = 60000;
const MIN_SCREEN_MS = 2000;

function withTimeout<T>(p: Promise<T>, ms: number): Promise<T> {
  return Promise.race([p, new Promise<T>((_, reject) => setTimeout(() => reject(new Error('timeout')), ms))]);
}

/**
 * On launch: look for a new update and, if there is one, download it and
 * restart into it right away, so one open is enough. Offline or slow
 * networks never block the app: on any error it just carries on.
 */
export function useAppUpdate(): UpdateState {
  const [state, setState] = useState<UpdateState>(__DEV__ || !Updates.isEnabled ? 'done' : 'checking');

  useEffect(() => {
    if (state !== 'checking') return;
    (async () => {
      try {
        const check = await withTimeout(Updates.checkForUpdateAsync(), CHECK_TIMEOUT_MS);
        if (!check.isAvailable) return setState('done');
        setState('downloading');
        const started = Date.now();
        const result = await withTimeout(Updates.fetchUpdateAsync(), DOWNLOAD_TIMEOUT_MS);
        if (result.isNew) {
          // Fast downloads would only flash the screen: keep it up long enough to read.
          await new Promise((r) => setTimeout(r, Math.max(0, MIN_SCREEN_MS - (Date.now() - started))));
          await Updates.reloadAsync();
          return;
        }
      } catch {
        // no network, timeout, server error: open the app as it is
      }
      setState('done');
    })();
  }, [state]);

  return state;
}
