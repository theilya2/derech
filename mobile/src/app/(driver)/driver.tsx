import * as Location from 'expo-location';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Linking, Pressable, ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { startDriverBackgroundLocation, stopDriverBackgroundLocation } from '@/lib/backgroundLocation';
import { km, minutes, payLabel, shekels, when } from '@/lib/format';
import { usePolling } from '@/lib/usePolling';
import { usePrivateEvent } from '@/lib/realtime';
import type { DriverProfile, LatLng, OpenRide, Ride } from '@/lib/types';
import { colors, radius } from '@/theme';

const DAILY_GOAL = 60000; // agorot; becomes a driver setting later
const RADIUS_CHOICES = [0, 3, 5, 10, 20, 50];

export default function DriverHome() {
  const { signOut } = useAuth();
  const [profile, setProfile] = useState<DriverProfile | null | undefined>(undefined);
  const [today, setToday] = useState(0);
  const [me, setMe] = useState<LatLng | null>(null);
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

  // Keep reporting the position while online, also with the app closed or on
  // the ride screen, so new ride requests (and their notifications) keep coming.
  const approved = profile?.status === 'approved';
  const [backgroundDenied, setBackgroundDenied] = useState(false);
  useEffect(() => {
    if (!approved) return;
    if (online) {
      startDriverBackgroundLocation().then((r) => setBackgroundDenied(r === 'denied'));
    } else {
      stopDriverBackgroundLocation();
      setBackgroundDenied(false);
    }
  }, [online, approved]);

  // Rides open for price offers: socket nudges, polling as the source of truth.
  const [openRides, setOpenRides] = useState<OpenRide[]>([]);
  const [scheduled, setScheduled] = useState<Ride[]>([]);
  const [draft, setDraft] = useState<Record<number, number>>({}); // ride id -> offer in agorot
  const [sending, setSending] = useState<number | null>(null);

  const loadOpen = useCallback(async () => {
    // A passenger may have picked one of this driver's offers on a booked ride.
    api.driverScheduled().then((r) => setScheduled(r.data)).catch(() => null);
    const res = await api.driverOpenRides();
    if (res.assigned_ride_id) {
      // The passenger picked this driver's offer.
      router.replace({ pathname: '/driver-ride', params: { id: String(res.assigned_ride_id) } });
      return;
    }
    setOpenRides(res.data);
  }, []);
  usePolling(loadOpen, 4000, online);
  usePrivateEvent(profile ? `drivers.${profile.id}` : null, 'ride.bid_request', () => { loadOpen().catch(() => null); });
  useFocusEffect(useCallback(() => {
    api.driverScheduled().then((r) => setScheduled(r.data)).catch(() => null);
  }, []));

  const offerFor = (r: OpenRide) => draft[r.id] ?? r.my_bid ?? Math.round(r.estimated_fare / 100) * 100;
  const nudge = (r: OpenRide, by: number) => setDraft((d) => ({ ...d, [r.id]: Math.max(500, offerFor(r) + by) }));

  async function sendBid(r: OpenRide) {
    setSending(r.id);
    setError(null);
    try {
      await api.driverBid(r.id, offerFor(r));
      await loadOpen();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setSending(null);
    }
  }

  async function setRadius(km: number) {
    try {
      setProfile((await api.driverPreferences(km)).data);
      loadOpen().catch(() => null);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    }
  }

  function cancelScheduled(r: Ride) {
    Alert.alert('לבטל את הנסיעה המתוכננת?', 'ביטול פחות מ־6 שעות לפני הנסיעה נחשב אזהרה. 2 אזהרות משעות את החשבון.', [
      { text: 'לא', style: 'cancel' },
      { text: 'כן, לבטל', style: 'destructive', onPress: async () => {
        await api.driverCancel(r.id).catch(() => null);
        setScheduled((list) => list.filter((x) => x.id !== r.id));
      } },
    ]);
  }

  async function toggleOnline() {
    setError(null);
    try {
      setProfile((await api.driverOnline(!online)).data);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    }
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
          <Button title="שינוי סיסמה" variant="nightGhost" onPress={() => router.push('/password')} height={44} />
          <Button title="יציאה" variant="nightGhost" onPress={signOut} height={48} />
        </View>
      </SafeAreaView>
    );
  }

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

      <ScrollView contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 40 }}>
        {profile.billing?.enabled && (
          <Pressable accessibilityRole="button" onPress={() => router.push('/billing')}
            style={{ backgroundColor: profile.billing.blocked ? '#3A1F1F' : colors.nightCard, borderRadius: radius.m, padding: 12, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={{ flex: 1, gap: 2 }}>
              <T w="bold" size={14} color={profile.billing.blocked ? '#FF8A80' : '#FFFFFF'}>
                {profile.billing.blocked ? 'החשבון עצור עד לתשלום לדרך' : profile.billing.balance > 0 ? 'לתשלום לדרך' : 'החשבון מול דרך'}
              </T>
              <T size={12} color={colors.nightMuted}>לפירוט ואיך משלמים ›</T>
            </View>
            <T w="black" size={20} color={profile.billing.balance > 0 ? '#FF8A80' : colors.lime}>{shekels(Math.abs(profile.billing.balance))}</T>
          </Pressable>
        )}

        {online && backgroundDenied && (
          <Pressable accessibilityRole="button" onPress={() => Linking.openSettings()}
            style={{ backgroundColor: '#3A1F1F', borderRadius: radius.m, padding: 12, gap: 2 }}>
            <T w="bold" size={14} color="#FF8A80">כשהאפליקציה סגורה לא יגיעו אליך נסיעות</T>
            <T size={12} color={colors.nightMuted}>צריך לאשר מיקום "כל הזמן" בהגדרות של האפליקציה ›</T>
          </Pressable>
        )}

        {profile.warnings_count > 0 && (
          <View style={{ backgroundColor: '#3A1F1F', borderRadius: radius.m, padding: 12 }}>
            <T w="bold" size={14} color="#FF8A80">יש לך {profile.warnings_count} אזהרות. בעוד אזהרה החשבון יושעה.</T>
          </View>
        )}

        <View style={{ gap: 6 }}>
          <T size={13} color={colors.nightMuted}>אילו נסיעות להציג לי</T>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
            {RADIUS_CHOICES.map((km) => {
              const on = profile.ride_radius_km === km;
              return (
                <Pressable key={km} accessibilityRole="radio" accessibilityState={{ checked: on }} onPress={() => setRadius(km)}
                  style={{ height: 40, paddingHorizontal: 16, borderRadius: 20, justifyContent: 'center', backgroundColor: on ? colors.lime : colors.nightCard }}>
                  <T w="bold" size={14} color={on ? colors.ink : '#FFFFFF'}>{km === 0 ? 'כל הנסיעות' : `עד ${km} ק״מ`}</T>
                </Pressable>
              );
            })}
          </ScrollView>
        </View>

        {!online ? (
          <View style={{ alignItems: 'center', paddingVertical: 40, gap: 8 }}>
            <T w="black" size={28} color="#FFFFFF" style={{ textAlign: 'center' }}>אתה לא מחובר</T>
            <T size={16} color={colors.nightMuted} style={{ textAlign: 'center' }}>לחץ על "לא מחובר" כדי לראות נסיעות ולהציע מחיר.</T>
          </View>
        ) : openRides.length === 0 ? (
          <View style={{ alignItems: 'center', paddingVertical: 40, gap: 8 }}>
            <T w="black" size={28} color="#FFFFFF" style={{ textAlign: 'center' }}>מחכים לנסיעות…</T>
            <T size={16} color={colors.nightMuted} style={{ textAlign: 'center' }}>כשנוסע יזמין, הנסיעה תופיע כאן ותוכל להציע מחיר.</T>
          </View>
        ) : (
          openRides.map((r) => {
            const sent = r.my_bid != null && (draft[r.id] == null || draft[r.id] === r.my_bid);
            return (
              <View key={r.id} style={{ backgroundColor: colors.nightCard, borderRadius: radius.l, padding: 16, gap: 10 }}>
                <T w="medium" size={14} color={colors.nightMuted}>
                  {r.scheduled_at ? `הזמנה מראש · ${when(r.scheduled_at)}` : `עכשיו · ${km(r.distance_m)} ממך`} · {payLabel(r.payment_method)}
                </T>
                <T w="bold" size={17} color="#FFFFFF">● {r.pickup.address ?? 'נקודת איסוף'}</T>
                <T w="bold" size={17} color="#FFFFFF">■ {r.dropoff.address ?? 'יעד'}</T>
                <T size={14} color={colors.nightMuted}>{km(r.estimated_distance_m)} · {minutes(r.estimated_duration_s)} · מחיר משוער {shekels(r.estimated_fare)}</T>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                  <Pressable accessibilityRole="button" accessibilityLabel="פחות 5 שקלים" onPress={() => nudge(r, -500)}
                    style={{ width: 52, height: 52, borderRadius: 26, backgroundColor: colors.nightLine, alignItems: 'center', justifyContent: 'center' }}>
                    <T w="black" size={22} color="#FFFFFF">−</T>
                  </Pressable>
                  <T w="black" size={34} color="#FFFFFF" style={{ flex: 1, textAlign: 'center' }}>{shekels(offerFor(r))}</T>
                  <Pressable accessibilityRole="button" accessibilityLabel="עוד 5 שקלים" onPress={() => nudge(r, 500)}
                    style={{ width: 52, height: 52, borderRadius: 26, backgroundColor: colors.nightLine, alignItems: 'center', justifyContent: 'center' }}>
                    <T w="black" size={22} color="#FFFFFF">+</T>
                  </Pressable>
                </View>
                <Button
                  title={sent ? `ההצעה נשלחה (${shekels(r.my_bid)}) · מחכים לנוסע` : r.my_bid != null ? 'עדכן הצעה' : 'שלח הצעה'}
                  variant={sent ? 'nightGhost' : 'lime'}
                  height={56}
                  loading={sending === r.id}
                  disabled={sent}
                  onPress={() => sendBid(r)}
                />
              </View>
            );
          })
        )}

        {scheduled.length > 0 && (
          <View style={{ gap: 8, marginTop: 8 }}>
            <T w="bold" size={16} color="#FFFFFF">נסיעות מתוכננות שלי</T>
            {scheduled.map((r) => (
              <View key={r.id} style={{ backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 14, gap: 6 }}>
                <T w="bold" size={16} color={colors.lime}>{r.scheduled_at ? when(r.scheduled_at) : ''} · {shekels(r.agreed_fare)}</T>
                <T size={14} color="#FFFFFF">● {r.pickup.address ?? 'נקודת איסוף'}</T>
                <T size={14} color="#FFFFFF">■ {r.dropoff.address ?? 'יעד'}</T>
                <T size={13} color={colors.nightMuted}>הנסיעה תעבור למסך הנסיעה חצי שעה לפני הזמן.</T>
                <Button title="ביטול" variant="nightGhost" height={44} onPress={() => cancelScheduled(r)} />
              </View>
            ))}
          </View>
        )}

        <Button title="שינוי סיסמה" variant="nightGhost" onPress={() => router.push('/password')} height={44} />
      </ScrollView>
    </SafeAreaView>
  );
}
