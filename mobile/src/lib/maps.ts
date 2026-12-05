import Constants from 'expo-constants';

/**
 * Google Maps on Android crashes the whole app when the build has no API key.
 * Until the key is added, screens show a plain placeholder instead of the map.
 */
export const mapsEnabled = !!Constants.expoConfig?.android?.config?.googleMaps?.apiKey;
