import Constants from 'expo-constants';
import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import { router } from 'expo-router';
import { Platform } from 'react-native';

import { api } from './api';
import { APP_VARIANT } from './config';

/**
 * Phone notifications. The server sends them through Expo's push service;
 * here we ask permission, register this phone, set up the Android channels
 * and open the right screen when a notification is tapped.
 */

// While the app is open the screen already shows the change (sockets + polling),
// so notifications stay quiet then and only land in the notification list.
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: false,
    shouldShowList: true,
    shouldPlaySound: false,
    shouldSetBadge: false,
  }),
});

/** Same ids as App\Services\Push\Push on the server. */
async function createChannels(): Promise<void> {
  if (Platform.OS !== 'android') return;
  const { AndroidImportance, AndroidNotificationVisibility } = Notifications;

  if (APP_VARIANT === 'driver') {
    await Notifications.setNotificationChannelAsync('ride_requests', {
      name: 'בקשות נסיעה',
      description: 'נסיעה חדשה בקרבתך, ונוסע שבחר בך',
      importance: AndroidImportance.MAX,
      sound: 'default',
      vibrationPattern: [0, 600, 300, 600, 300, 600],
      lockscreenVisibility: AndroidNotificationVisibility.PUBLIC,
      enableVibrate: true,
    });
    await Notifications.setNotificationChannelAsync('scheduled', {
      name: 'נסיעות מוזמנות מראש',
      description: 'נסיעות חדשות לזמן מאוחר יותר',
      importance: AndroidImportance.LOW,
    });
    await Notifications.setNotificationChannelAsync('account', {
      name: 'החשבון שלי',
      description: 'אישור חשבון ואזהרות',
      importance: AndroidImportance.DEFAULT,
    });
  }
  await Notifications.setNotificationChannelAsync('ride_updates', {
    name: 'עדכוני נסיעה',
    description: APP_VARIANT === 'driver' ? 'ביטולים ועדכונים על הנסיעה' : 'הצעות מחיר, הנהג בדרך, הנהג הגיע',
    importance: AndroidImportance.HIGH,
    sound: 'default',
    vibrationPattern: [0, 300, 200, 300],
  });
}

let registered: string | null = null;

/** Ask permission and register this phone. Safe to call on every sign-in. */
export async function registerForPush(): Promise<void> {
  try {
    await createChannels();
    if (!Device.isDevice) return; // emulators without Google services get no token

    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') status = (await Notifications.requestPermissionsAsync()).status;
    if (status !== 'granted') return;

    const projectId = Constants.expoConfig?.extra?.eas?.projectId as string | undefined;
    const token = (await Notifications.getExpoPushTokenAsync({ projectId })).data;
    await api.registerPushToken(token, APP_VARIANT);
    registered = token;
  } catch {
    // Push isn't set up in this build (no Firebase config) or the network failed:
    // the app still works, the server just can't reach this phone when it's closed.
  }
}

/** Stop notifications to this phone; call before signing out. */
export async function unregisterPush(): Promise<void> {
  if (!registered) return;
  const token = registered;
  registered = null;
  await api.removePushToken(token).catch(() => null);
}

type PushData = { screen?: string; ride_id?: number };

function open(data: PushData | undefined): void {
  if (!data?.screen) return;
  const id = data.ride_id ? String(data.ride_id) : undefined;
  switch (data.screen) {
    case 'ride':
      if (id) router.push({ pathname: '/ride', params: { id } });
      break;
    case 'driver-ride':
      if (id) router.push({ pathname: '/driver-ride', params: { id } });
      break;
    case 'driver':
      router.push('/driver');
      break;
  }
}

/** Open the screen a tapped notification points to, also when it started the app. */
export function listenForTaps(): () => void {
  let handled: string | null = null;
  const handle = (r: Notifications.NotificationResponse | null) => {
    if (!r || r.notification.request.identifier === handled) return;
    handled = r.notification.request.identifier;
    open(r.notification.request.content.data as PushData);
  };
  Notifications.getLastNotificationResponseAsync().then(handle).catch(() => null);
  const sub = Notifications.addNotificationResponseReceivedListener(handle);
  return () => sub.remove();
}
