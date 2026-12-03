import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { useEffect } from 'react';

import { API_URL, REVERB } from './config';
import { currentToken } from './api';

let echo: Echo<'reverb'> | null = null;

function client(): Echo<'reverb'> {
  if (!echo) {
    echo = new Echo({
      broadcaster: 'reverb',
      Pusher,
      key: REVERB.key,
      wsHost: REVERB.host,
      wsPort: REVERB.port,
      wssPort: REVERB.port,
      forceTLS: REVERB.scheme === 'https',
      enabledTransports: ['ws', 'wss'],
      authEndpoint: `${API_URL}/api/broadcasting/auth`,
      auth: { headers: { Authorization: `Bearer ${currentToken()}`, Accept: 'application/json' } },
    });
  }
  return echo;
}

export function resetRealtime(): void {
  echo?.disconnect();
  echo = null;
}

/**
 * Listen to one event on a private channel while the component is mounted.
 * The screens also poll the API, so a dropped socket only slows updates down.
 */
export function usePrivateEvent<T>(channel: string | null, event: string, handler: (payload: T) => void): void {
  useEffect(() => {
    if (!channel) return;
    let ch: ReturnType<Echo<'reverb'>['private']> | null = null;
    try {
      ch = client().private(channel);
      ch.listen(`.${event}`, handler);
    } catch {
      // Realtime is optional: polling covers it.
    }
    return () => {
      ch?.stopListening(`.${event}`);
      try {
        client().leave(channel);
      } catch {
        // ignore
      }
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [channel, event]);
}
