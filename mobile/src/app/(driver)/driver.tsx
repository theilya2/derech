import * as Location from 'expo-location';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { km, minutes, shekels, distanceM } from '@/lib/format';
import { usePolling } from '@/lib/usePolling';
import { usePrivateEvent } from '@/lib/realtime';
import type { DriverProfile, LatLng, Ride } from '@/lib/types';
import { colors, radius } from '@/theme';

const DAILY_GOAL = 60000; // agorot; becomes a driver setting later

export default function DriverHome() {
  const { signOut } = useAuth();
  const [profile, setProfile] = useState<DriverProfile | null | undefined>(undefined);
  const [today, setToday] = useState(0);
  const [offer, setOffer] = useState<Ride | null>(null);
  const [expiresAt, setExpiresAt] = useState<number | null>(null);
  const [now, setNow] = useState(Date.now());
  const [me, setMe] = useState<LatLng | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const online = !!profile?.is_online;

  useFocusEffect(useCallback(() => {
    (async () => {
      try {
        const p = (await api.driverMe()).data;
        setProfile(p);
        const current = (await api.driverCurrent()).data;
        if (current) router.replace({ pathname: '/driver-ride', params: { id: String(current.id) } });
        setToday((await api.driverEarnings()).today);
      } catch (e) {
        if (e instanceof ApiError && e.status === 403) setProfile(null);
      }
    })();
  }, []));

  // Report position every few seconds while online.
  useEffect(() => {
    if (!online) return;
    let sub: Location.LocationSubscription | null = null;
    let last: Location.LocationObject | null = null;
    const send = (p: Location.LocationObject) =>
      api.driverLocation(p.coords.latitude, p.coords.longitude, p.coords.heading).catch(() => null);
    // A driver waiting in place (e.g. at a taxi rank) sends no movement updates,
    // and the server stops offering rides to stale locations. Re-send every 20 s.
    const heartbeat = setInterval(() => { if (last) send(last); }, 20000);
    (async () => {
      const { status } = await Location.requestForegroundPermissionsAsync();
      if (status !== 'granted') {
        setError('צריך הרשאת מיקום כדי לקבל נסיעות');
        return;
      }
      sub = await Location.watchPositionAsync(
        { accuracy: Location.Accuracy.High, timeInterval: 4000, distanceInterval: 10 },
        (p) => {
          last = p;
          setMe({ lat: p.coords.latitude, lng: p.coords.longitude });
          send(p);
        },
      );
    })();
    return () => {
      clearInterval(heartbeat);
      sub?.remove();
    };
  }, [online]);

  // Offers: socket first, polling as a fallback.
  usePrivateEvent<{ ride: Ride; expires_at: string }>(profile ? `drivers.${profile.id}` : null, 'ride.offered', (e) => {
    setOffer(e.ride);
    setExpiresAt(Date.parse(e.expires_at));
  });
  usePolling(async () => {
    const res = await api.driverOffer();
    setOffer(res.data);
    setExpiresAt(res.expires_at ? Date.parse(res.expires_at) : null);
  }, 4000, online && !offer);
  usePolling(() => setNow(Date.now()), 500, !!offer);

  const secondsLeft = expiresAt ? Math.max(0, Math.ceil((expiresAt - now) / 1000)) : 0;
  // Length of the offer window, for the countdown bar (the server decides it).
  const [offerTotal, setOfferTotal] = useState(30);
  useEffect(() => {
    if (expiresAt) setOfferTotal(Math.max(1, Math.ceil((expiresAt - Date.now()) / 1000)));
  }, [expiresAt]);
  useEffect(() => {
    if (offer && expiresAt && secondsLeft === 0) setOffer(null);
  }, [offer, expiresAt, secondsLeft]);

  async function toggleOnline() {
    setError(null);
    try {
      setProfile((await api.driverOnline(!online)).data);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    }
  }

  async function accept() {
    if (!offer) return;
    setBusy(true);
    try {
      const r = (await api.driverAccept(offer.id)).data;
      setOffer(null);
      router.replace({ pathname: '/driver-ride', params: { id: String(r.id) } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
      setOffer(null);
    } finally {
      setBusy(false);
    }
  }

  async function skip() {
    if (!offer) return;
    const id = offer.id;
    setOffer(null);
    await api.driverDecline(id).catch(() => null);
  }

  if (profile === undefined) return <View style={{ flex: 1, backgroundColor: colors.night }} />;

  if (profile === null || profile.status !== 'approved') {
    const pending = profile?.status === 'pending';
    return (
      <SafeAreaView style={{ flex: 1, backgroundColor: colors.night, padding: 20, gap: 12 }}>
        <T w="black" size={36} color="#FFFFFF" style={{ marginTop: 40, lineHeight: 42 }}>
          {pending ? 'הבקשה שלך בבדיקה' : profile ? 'החשבון לא פעיל' : 'נוהגים איתנו?'}
        </T>
        <T size={16} color={colors.nightMuted}>
          {pending ? 'נעדכן אותך כשהמסמכים יאושרו.' : profile?.admin_note ?? 'מלאו פרטי רישיון ורכב, ואחרי אישור תוכלו לקבל נסיעות.'}
        </T>
        <View style={{ marginTop: 'auto', gap: 10 }}>
          {!pending && <Button title={profile ? 'עדכון פרטים' : 'הרשמה כנהג'} variant="lime" onPress={() => router.push('/apply')} height={64} />}
          <Button title="יציאה" variant="nightGhost" onPress={signOut} height={48} />
        </View>
      </SafeAreaView>
    );
  }

  const pickupDist = offer && me ? distanceM(me, offer.pickup) : null;
  const pct = Math.min(1, today / DAILY_GOAL);

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.night }}>
      <View style={{ flexDirection: 'row', gap: 10, paddingHorizontal: 16, paddingTop: 8 }}>
        <Pressable accessibilityRole="switch" accessibilityState={{ checked: online }} onPress={toggleOnline}
          style={{ flex: 1, height: 56, borderRadius: 28, backgroundColor: colors.nightCard, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 8 }}>
          <View style={{ width: 40, height: 40, borderRadius: 20, backgroundColor: online ? colors.lime : colors.nightLine, alignItems: 'center', justifyContent: 'center' }}>
            <T w="black" size={16} color={online ? colors.ink : '#FFFFFF'}>⏻</T>
          </View>
          <T w="bold" size={16} color="#FFFFFF">{online ? 'מחובר' : 'לא מחובר'}</T>
        </Pressable>
        <View style={{ height: 56, borderRadius: 28, backgroundColor: colors.nightCard, paddingHorizontal: 16, justifyContent: 'center' }}>
          <T size={12} color={colors.nightMuted}>היום · יעד {shekels(DAILY_GOAL)}</T>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <T w="black" size={17} color="#FFFFFF">{shekels(today)}</T>
            <View style={{ width: 60, height: 6, borderRadius: 3, backgroundColor: colors.nightLine, overflow: 'hidden' }}>
              <View style={{ width: `${pct * 100}%`, height: 6, backgroundColor: colors.lime }} />
            </View>
          </View>
        </View>
      </View>

      {error && <T w="medium" color="#FF8A80" style={{ paddingHorizontal: 20, paddingTop: 12 }}>{error}</T>}

      {offer ? (
        <>
          <View style={{ paddingHorizontal: 24, paddingTop: 32 }}>
            <T w="medium" size={16} color={colors.nightMuted}>נסיעה חדשה · {offer.payment_method === 'card' ? 'כרטיס' : 'מזומן'}</T>
            <T w="black" size={76} color="#FFFFFF" style={{ lineHeight: 82 }}>{shekels(offer.estimated_fare)}</T>
          </View>
          <View style={{ flexDirection: 'row', gap: 10, marginHorizontal: 16, marginTop: 20 }}>
            <View style={{ flex: 1, backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 16 }}>
              <T size={13} color={colors.nightMuted}>עד האיסוף</T>
              <T w="black" size={24} color="#FFFFFF">{pickupDist != null ? km(pickupDist) : '—'}</T>
            </View>
            <View style={{ flex: 1, backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 16 }}>
              <T size={13} color={colors.nightMuted}>הנסיעה</T>
              <T w="black" size={24} color="#FFFFFF">{minutes(offer.estimated_duration_s)}</T>
              <T size={13} color={colors.nightMuted}>{km(offer.estimated_distance_m)}</T>
            </View>
          </View>
          <View style={{ marginHorizontal: 16, marginTop: 10, backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 16, gap: 12 }}>
            <T w="bold" size={17} color="#FFFFFF">● {offer.pickup.address ?? 'נקודת איסוף'}</T>
            <T w="bold" size={17} color="#FFFFFF">■ {offer.dropoff.address ?? 'יעד'}</T>
          </View>
          <View style={{ marginTop: 'auto', padding: 16, gap: 10 }}>
            <Pressable accessibilityRole="button" accessibilityLabel={`קבל נסיעה, נשארו ${secondsLeft} שניות`} onPress={accept} disabled={busy}
              style={{ height: 120, borderRadius: radius.l, backgroundColor: colors.lime, alignItems: 'center', justifyContent: 'center', gap: 10 }}>
              <T w="black" size={26}>קבל נסיעה</T>
              <View style={{ width: 200, height: 6, borderRadius: 3, backgroundColor: 'rgba(18,18,18,0.2)', overflow: 'hidden' }}>
                <View style={{ width: `${Math.min(100, (secondsLeft / offerTotal) * 100)}%`, height: 6, backgroundColor: colors.ink }} />
              </View>
              <T w="bold" size={14}>{secondsLeft} שניות</T>
            </Pressable>
            <Button title="דלג" variant="nightGhost" onPress={skip} height={52} />
          </View>
        </>
      ) : (
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 32, gap: 8 }}>
          <T w="black" size={28} color="#FFFFFF" style={{ textAlign: 'center' }}>{online ? 'מחכים לנסיעה…' : 'אתה לא מחובר'}</T>
          <T size={16} color={colors.nightMuted} style={{ textAlign: 'center' }}>
            {online ? 'נסיעה חדשה תופיע כאן עם ספירה לאחור.' : 'לחץ על "לא מחובר" כדי להתחיל לקבל נסיעות.'}
          </T>
        </View>
      )}
    </SafeAreaView>
  );
}
