import { Heebo_400Regular, Heebo_500Medium, Heebo_700Bold, Heebo_800ExtraBold, useFonts } from '@expo-google-fonts/heebo';
import { Stack } from 'expo-router';

// Show render errors on screen (with a retry button) instead of closing the app.
export { ErrorBoundary } from 'expo-router';
import * as SplashScreen from 'expo-splash-screen';
import { StatusBar } from 'expo-status-bar';
import { useEffect } from 'react';
import { I18nManager } from 'react-native';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import { UpdatingScreen } from '@/components/UpdatingScreen';
import { VersionTag } from '@/components/VersionTag';
import { AuthProvider, useAuth } from '@/lib/auth';
import { APP_VARIANT } from '@/lib/config';
// Defines the background location task; must load before the app renders.
import '@/lib/backgroundLocation';
import { listenForTaps } from '@/lib/push';
import { useAppUpdate } from '@/lib/useAppUpdate';
import { colors } from '@/theme';

// Hebrew first: lay everything out right to left.
I18nManager.allowRTL(true);
I18nManager.forceRTL(true);

SplashScreen.preventAutoHideAsync();

function Root() {
  const { ready, user } = useAuth();
  const [fontsLoaded] = useFonts({ Heebo_400Regular, Heebo_500Medium, Heebo_700Bold, Heebo_800ExtraBold });
  const update = useAppUpdate();
  const dark = APP_VARIANT === 'driver';

  // Keep the splash up during the quick check; show the update screen only when downloading.
  const showUpdating = update === 'downloading' && fontsLoaded;
  useEffect(() => {
    if (fontsLoaded && ((ready && update === 'done') || showUpdating)) SplashScreen.hideAsync();
  }, [ready, fontsLoaded, update, showUpdating]);

  // Tapping a notification opens its screen once someone is signed in.
  const canNavigate = !!user && ready && fontsLoaded && update === 'done';
  useEffect(() => (canNavigate ? listenForTaps() : undefined), [canNavigate]);

  if (showUpdating) return <UpdatingScreen dark={dark} />;
  if (!ready || !fontsLoaded || update !== 'done') return null;

  return (
    <>
      <StatusBar style={dark ? 'light' : 'dark'} />
      <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: dark ? colors.night : colors.ground } }} />
      <VersionTag dark={dark} />
    </>
  );
}

export default function Layout() {
  return (
    <SafeAreaProvider>
      <AuthProvider>
        <Root />
      </AuthProvider>
    </SafeAreaProvider>
  );
}
