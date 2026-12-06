import type { ConfigContext, ExpoConfig } from 'expo/config';

/**
 * Builds on app.json. One codebase makes two apps:
 * EXPO_PUBLIC_APP_VARIANT=driver gives the driver app its own name and package,
 * so both can be installed on the same phone.
 *
 * GOOGLE_MAPS_ANDROID_KEY is read from the build environment (an EAS environment
 * variable), never from the repository.
 */
export default ({ config }: ConfigContext): ExpoConfig => {
  const driver = process.env.EXPO_PUBLIC_APP_VARIANT === 'driver';
  const id = driver ? 'com.derech.driver' : 'com.derech.app';

  return {
    ...config,
    owner: 'theilya2s-team',
    name: driver ? 'דרך נהגים' : 'דרך',
    slug: config.slug ?? 'derech',
    ios: { ...config.ios, bundleIdentifier: id },
    android: {
      ...config.android,
      package: id,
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
