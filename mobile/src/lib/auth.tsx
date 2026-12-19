import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { router } from 'expo-router';

import { api, loadToken, saveToken } from './api';
import { registerForPush, unregisterPush } from './push';
import { stopDriverBackgroundLocation } from './backgroundLocation';
import { resetRealtime } from './realtime';
import type { User } from './types';

type AuthState = {
  ready: boolean;
  user: User | null;
  signIn: (token: string, user: User) => Promise<void>;
  signOut: () => Promise<void>;
  refresh: () => Promise<void>;
};

const AuthContext = createContext<AuthState | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [user, setUser] = useState<User | null>(null);

  const refresh = useCallback(async () => {
    try {
      setUser((await api.me()).data);
    } catch {
      await saveToken(null);
      setUser(null);
    }
  }, []);

  useEffect(() => {
    (async () => {
      if (await loadToken()) await refresh();
      setReady(true);
    })();
  }, [refresh]);

  // Register this phone for notifications whenever someone is signed in.
  useEffect(() => {
    if (user) registerForPush();
  }, [user?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const value = useMemo<AuthState>(() => ({
    ready,
    user,
    refresh,
    signIn: async (token, u) => {
      await saveToken(token);
      resetRealtime();
      setUser(u);
    },
    signOut: async () => {
      await stopDriverBackgroundLocation();
      await unregisterPush();
      try {
        await api.logout();
      } catch {
        // token may already be invalid
      }
      await saveToken(null);
      resetRealtime();
      setUser(null);
      // Screens don't react to the user going away on their own: go back to login.
      router.replace('/login');
    },
  }), [ready, user, refresh]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth outside AuthProvider');
  return ctx;
}
