import Constants from 'expo-constants';

/**
 * Google Maps on Android crashes the whole app when the build has no API key.
 * Until the key is added, screens show a plain placeholder instead of the map.
 * The flag comes from app.config.ts (extra.mapsEnabled), set when the build has the key.
 */
export const mapsEnabled = Constants.expoConfig?.extra?.mapsEnabled === true;
