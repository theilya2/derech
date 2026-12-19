import * as Location from 'expo-location';
import * as TaskManager from 'expo-task-manager';
import { Platform } from 'react-native';

import { api, ApiError, currentToken, loadToken } from './api';
import { APP_VARIANT } from './config';

/**
 * While a driver is online, keep sending the position with the app in the
 * background or closed. The server offers rides only to drivers whose position
 * is fresh, so without this a driver who closes the app stops getting rides.
 * Android shows a lasting "you're online" notification while it runs.
 */
const TASK = 'derech-driver-location';

if (APP_VARIANT === 'driver') {
  TaskManager.defineTask<{ locations: Location.LocationObject[] }>(TASK, async ({ data, error }) => {
    if (error || !data?.locations?.length) return;
    const p = data.locations[data.locations.length - 1];
    try {
      // The app may have been started just for this task: read the saved sign-in.
      if (!currentToken() && !(await loadToken())) {
        await stopDriverBackgroundLocation();
        return;
      }
      const res = await api.driverLocation(p.coords.latitude, p.coords.longitude, p.coords.heading);
      if (res.online === false) await stopDriverBackgroundLocation();
    } catch (e) {
      // Signed out or no longer a driver: stop. Network errors: try again next time.
      if (e instanceof ApiError && (e.status === 401 || e.status === 403)) await stopDriverBackgroundLocation();
    }
  });
}

export type BackgroundResult = 'running' | 'denied' | 'unsupported';

/** Start reporting in the background. Asks for "allow all the time" the first time. */
export async function startDriverBackgroundLocation(): Promise<BackgroundResult> {
  if (APP_VARIANT !== 'driver' || Platform.OS !== 'android') return 'unsupported';
  try {
    if (await Location.hasStartedLocationUpdatesAsync(TASK)) return 'running';

    const fg = await Location.requestForegroundPermissionsAsync();
    if (fg.status !== 'granted') return 'denied';
    const bg = await Location.requestBackgroundPermissionsAsync();
    if (bg.status !== 'granted') return 'denied';

    await Location.startLocationUpdatesAsync(TASK, {
      accuracy: Location.Accuracy.High,
      // Every 20 s even when standing still (e.g. at a taxi rank), so the
      // server keeps treating the driver as available.
      timeInterval: 20000,
      distanceInterval: 0,
      pausesUpdatesAutomatically: false,
      foregroundService: {
        notificationTitle: 'דרך נהגים: מחובר',
        notificationBody: 'ממשיכים לשלוח לך נסיעות גם כשהאפליקציה סגורה',
        notificationColor: '#3A2BE0',
        killServiceOnDestroy: false,
      },
    });
    return 'running';
  } catch {
    return 'unsupported';
  }
}

export async function stopDriverBackgroundLocation(): Promise<void> {
  if (APP_VARIANT !== 'driver') return;
  try {
    if (await Location.hasStartedLocationUpdatesAsync(TASK)) await Location.stopLocationUpdatesAsync(TASK);
  } catch {
    // not running
  }
}
