/**
 * One codebase, two apps. Build the driver app with
 * EXPO_PUBLIC_APP_VARIANT=driver, the passenger app without it.
 */
export const APP_VARIANT: 'passenger' | 'driver' =
  process.env.EXPO_PUBLIC_APP_VARIANT === 'driver' ? 'driver' : 'passenger';

export const API_URL = (process.env.EXPO_PUBLIC_API_URL ?? 'http://localhost:8000').replace(/\/$/, '');

export const REVERB = {
  key: process.env.EXPO_PUBLIC_REVERB_APP_KEY ?? 'change-me',
  host: process.env.EXPO_PUBLIC_REVERB_HOST ?? 'localhost',
  port: Number(process.env.EXPO_PUBLIC_REVERB_PORT ?? 8080),
  scheme: process.env.EXPO_PUBLIC_REVERB_SCHEME ?? 'http',
};
