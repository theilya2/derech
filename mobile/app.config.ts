import type { ConfigContext, ExpoConfig } from 'expo/config';

/**
 * Builds on app.json. One codebase makes two apps:
 * EXPO_PUBLIC_APP_VARIANT=driver gives the driver app its own name and package,
 * so both can be installed on the same phone.
 *
 * GOOGLE_MAPS_ANDROID_KEY and GOOGLE_SERVICES_JSON (Firebase, for notifications)
 * are read from the build environment (EAS environment variables), never from
 * the repository.
 */
export default ({ config }: ConfigContext): ExpoConfig => {
  const driver = process.env.EXPO_PUBLIC_APP_VARIANT === 'driver';
  const id = driver ? 'com.derech.driver' : 'com.derech.app';

  // Only the driver app reports its position in the background (while online),
  // with Android's lasting "you're online" notification.
  const plugins = (config.plugins ?? []).map((p) => {
    const name = Array.isArray(p) ? p[0] : p;
    if (!driver || name !== 'expo-location') return p;
    const options = Array.isArray(p) ? (p[1] ?? {}) : {};
    return ['expo-location', {
      ...options,
      locationAlwaysAndWhenInUsePermission: 'המיקום נשלח רק כשאתה מחובר, כדי שנסיעות יגיעו אליך גם כשהאפליקציה סגורה',
      isAndroidBackgroundLocationEnabled: true,
      isAndroidForegroundServiceEnabled: true,
    }];
  }) as ExpoConfig['plugins'];

  return {
    ...config,
    plugins,
    owner: 'theilya2s-team',
    name: driver ? 'דרך נהגים' : 'דרך',
    slug: config.slug ?? 'derech',
    ios: { ...config.ios, bundleIdentifier: id },
    android: {
      ...config.android,
      package: id,
      // Firebase settings for phone notifications: an EAS file variable, never in
      // the repository. Builds without it work, just without notifications.
      ...(process.env.GOOGLE_SERVICES_JSON ? { googleServicesFile: process.env.GOOGLE_SERVICES_JSON } : {}),
      config: {
        googleMaps: { apiKey: process.env.GOOGLE_MAPS_ANDROID_KEY },
      },
    },
    runtimeVersion: { policy: 'appVersion' },
    updates: {
      url: 'https://u.expo.dev/0baa386f-8242-4c6e-8438-6e6f79f19c30',
      // Fetch a new JS update on launch and apply it on the next start.
      checkAutomatically: 'ON_LOAD',
      fallbackToCacheTimeout: 0,
    },
    extra: {
      ...config.extra,
      // Expo strips android.config from the runtime config, so the app can't see
      // the key itself. Pass only whether this build has one (never the key).
      mapsEnabled: !!process.env.GOOGLE_MAPS_ANDROID_KEY,
      eas: { projectId: '0baa386f-8242-4c6e-8438-6e6f79f19c30' },
    },
  };
};
