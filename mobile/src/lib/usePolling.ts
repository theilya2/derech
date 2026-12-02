import { useEffect, useRef } from 'react';

/** Run `fn` now and every `ms` while mounted. */
export function usePolling(fn: () => void | Promise<void>, ms: number, enabled = true): void {
  const saved = useRef(fn);
  saved.current = fn;

  useEffect(() => {
    if (!enabled) return;
    let alive = true;
    const tick = async () => {
      if (!alive) return;
      try {
        await saved.current();
      } catch {
        // keep polling
      }
    };
    tick();
    const id = setInterval(tick, ms);
    return () => {
      alive = false;
      clearInterval(id);
    };
  }, [ms, enabled]);
}
