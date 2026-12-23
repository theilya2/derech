import { Rubik_400Regular, Rubik_500Medium, Rubik_700Bold, Rubik_800ExtraBold, Rubik_900Black, useFonts } from '@expo-google-fonts/rubik';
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
import { useAppUpdate } from '@/lib/useAppUpdate';
import { backdrop, colors } from '@/theme';

// Hebrew first: lay everything out right to left.
I18nManager.allowRTL(true);
I18nManager.forceRTL(true);

SplashScreen.preventAutoHideAsync();

function Root() {
  const { ready } = useAuth();
  const [fontsLoaded] = useFonts({ Rubik_400Regular, Rubik_500Medium, Rubik_700Bold, Rubik_800ExtraBold, Rubik_900Black });
  const update = useAppUpdate();

  // Keep the splash up during the quick check; show the update screen only when downloading.
  const showUpdating = update === 'downloading' && fontsLoaded;
  useEffect(() => {
    if (fontsLoaded && ((ready && update === 'done') || showUpdating)) SplashScreen.hideAsync();
  }, [ready, fontsLoaded, update, showUpdating]);

  if (showUpdating) return <UpdatingScreen />;
  if (!ready || !fontsLoaded || update !== 'done') return null;

  return (
    <>
      <StatusBar style="light" />
      <Stack screenOptions={{ headerShown: false, contentStyle: [{ backgroundColor: colors.bg }, backdrop] }} />
      <VersionTag />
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
