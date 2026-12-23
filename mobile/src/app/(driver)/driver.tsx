import * as Location from 'expo-location';
import { router, useFocusEffect } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { DriverNumber } from '@/components/DriverNumber';
import { Pulse } from '@/components/Pulse';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { km, minutes, payLabel, shekels, when } from '@/lib/format';
import { usePolling } from '@/lib/usePolling';
import { usePrivateEvent } from '@/lib/realtime';
import type { DriverProfile, LatLng, OpenRide, Ride } from '@/lib/types';
import { accent, colors, glow, radius } from '@/theme';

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

  if (profile === undefined) return <View style={{ flex: 1 }} />;

  if (profile === null || profile.status !== 'approved') {
    const pending = profile?.status === 'pending';
    return (
      <SafeAreaView style={{ flex: 1, padding: 20, gap: 12 }}>
        <T w="black" size={36} color={colors.text} style={{ marginTop: 40, lineHeight: 42 }}>
          {pending ? 'הבקשה שלך בבדיקה' : profile ? 'החשבון לא פעיל' : 'נוהגים איתנו?'}
        </T>
        <T size={16} color={colors.muted}>
          {pending ? 'נעדכן אותך כשהמסמכים יאושרו.' : profile?.admin_note ?? 'מלאו פרטי רישיון ורכב, ואחרי אישור תוכלו לקבל נסיעות.'}
        </T>
        {profile?.driver_number && <DriverNumber number={profile.driver_number} />}
        <View style={{ marginTop: 'auto', gap: 10 }}>
          {!pending && <Button title={profile ? 'עדכון פרטים' : 'הרשמה כנהג'} variant="primary" onPress={() => router.push('/apply')} height={64} />}
          <Button title="שינוי סיסמה" variant="ghost" onPress={() => router.push('/password')} height={44} />
          <Button title="יציאה" variant="ghost" onPress={signOut} height={48} />
        </View>
      </SafeAreaView>
    );
  }

  const pct = Math.min(1, today / DAILY_GOAL);

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <View style={{ flexDirection: 'row', gap: 10, paddingHorizontal: 16, paddingTop: 8 }}>
        <Pressable accessibilityRole="switch" accessibilityState={{ checked: online }} onPress={toggleOnline}
          style={{ flex: 1, height: 60, borderRadius: 30, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 8 }}>
          <View style={[{ width: 44, height: 44, borderRadius: 22, backgroundColor: online ? colors.pink : colors.raised, alignItems: 'center', justifyContent: 'center' }, online && accent, online && glow]}>
            <T w="black" size={17} color={online ? colors.onAccent : colors.muted}>⏻</T>
          </View>
          <T w="heavy" size={17} color={online ? colors.text : colors.soft}>{online ? 'מחובר' : 'לא מחובר'}</T>
        </Pressable>
        <View style={{ height: 60, borderRadius: 30, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, paddingHorizontal: 16, justifyContent: 'center' }}>
          <T size={12} color={colors.muted}>היום · יעד {shekels(DAILY_GOAL)}</T>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
            <T w="black" size={17} color={colors.text}>{shekels(today)}</T>
            <View style={{ width: 60, height: 6, borderRadius: 3, backgroundColor: colors.raised, overflow: 'hidden' }}>
              <View style={[{ width: `${pct * 100}%`, height: 6, backgroundColor: colors.pink }, accent]} />
            </View>
          </View>
        </View>
      </View>

      {error && <T w="medium" color={colors.danger} style={{ paddingHorizontal: 20, paddingTop: 12 }}>{error}</T>}

      <ScrollView contentContainerStyle={{ padding: 16, gap: 12, paddingBottom: 40 }}>
        {profile.billing?.enabled && (
          <Pressable accessibilityRole="button" onPress={() => router.push('/billing')}
            style={{ backgroundColor: profile.billing.blocked ? colors.dangerBg : colors.card, borderWidth: 1, borderColor: profile.billing.blocked ? colors.dangerLine : colors.line, borderRadius: radius.m, padding: 12, flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={{ flex: 1, gap: 2 }}>
              <T w="bold" size={14} color={profile.billing.blocked ? colors.danger : colors.text}>
                {profile.billing.blocked ? 'החשבון עצור עד לתשלום לדרך' : profile.billing.balance > 0 ? 'לתשלום לדרך' : 'החשבון מול דרך'}
              </T>
              <T size={12} color={colors.muted}>לפירוט ואיך משלמים ›</T>
            </View>
            <T w="black" size={20} color={profile.billing.balance > 0 ? colors.danger : colors.cyan}>{shekels(Math.abs(profile.billing.balance))}</T>
          </Pressable>
        )}

        {profile.warnings_count > 0 && (
          <View style={{ backgroundColor: colors.dangerBg, borderRadius: radius.m, padding: 12 }}>
            <T w="bold" size={14} color={colors.danger}>יש לך {profile.warnings_count} אזהרות. בעוד אזהרה החשבון יושעה.</T>
          </View>
        )}

        <View style={{ gap: 6 }}>
          <T size={13} color={colors.muted}>אילו נסיעות להציג לי</T>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
            {RADIUS_CHOICES.map((km) => {
              const on = profile.ride_radius_km === km;
              return (
                <Pressable key={km} accessibilityRole="radio" accessibilityState={{ checked: on }} onPress={() => setRadius(km)}
                  style={{ height: 40, paddingHorizontal: 16, borderRadius: 20, justifyContent: 'center', backgroundColor: on ? colors.raised : colors.card, borderWidth: 1, borderColor: on ? colors.pink : colors.line, boxShadow: on ? '0 0 14px 0 rgba(217,124,249,0.3)' : undefined }}>
                  <T w="bold" size={14} color={on ? colors.text : colors.soft}>{km === 0 ? 'כל הנסיעות' : `עד ${km} ק״מ`}</T>
                </Pressable>
              );
            })}
          </ScrollView>
        </View>

        {!online ? (
          <View style={{ alignItems: 'center', paddingVertical: 40, gap: 8 }}>
            <T w="black" size={28} color={colors.text} style={{ textAlign: 'center' }}>אתה לא מחובר</T>
            <T size={16} color={colors.muted} style={{ textAlign: 'center' }}>לחץ על "לא מחובר" כדי לראות נסיעות ולהציע מחיר.</T>
          </View>
        ) : openRides.length === 0 ? (
          <View style={{ alignItems: 'center', paddingVertical: 24, gap: 8 }}>
            <Pulse glyph="◎" />
            <T w="black" size={28} style={{ textAlign: 'center' }}>מחכים <T w="black" size={28} color={colors.pink}>לנסיעות…</T></T>
            <T size={16} color={colors.muted} style={{ textAlign: 'center' }}>כשנוסע יזמין, הנסיעה תופיע כאן ותוכל להציע מחיר.</T>
          </View>
        ) : (
          openRides.map((r) => {
            const sent = r.my_bid != null && (draft[r.id] == null || draft[r.id] === r.my_bid);
            return (
              <View key={r.id} style={{ backgroundColor: colors.card, borderWidth: 1, borderColor: sent ? colors.line : 'rgba(217,124,249,0.4)', borderRadius: radius.l, padding: 18, gap: 10 }}>
                <T w="medium" size={14} color={colors.muted}>
                  {r.scheduled_at ? `הזמנה מראש · ${when(r.scheduled_at)}` : `עכשיו · ${km(r.distance_m)} ממך`} · {payLabel(r.payment_method)}
                </T>
                <T w="bold" size={17}><T w="bold" size={17} color={colors.pink}>● </T>{r.pickup.address ?? 'נקודת איסוף'}</T>
                <T w="bold" size={17}><T w="bold" size={17} color={colors.cyan}>■ </T>{r.dropoff.address ?? 'יעד'}</T>
                <T size={14} color={colors.muted}>{km(r.estimated_distance_m)} · {minutes(r.estimated_duration_s)} · מחיר משוער {shekels(r.estimated_fare)}</T>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                  <Pressable accessibilityRole="button" accessibilityLabel="פחות 5 שקלים" onPress={() => nudge(r, -500)}
                    style={{ width: 54, height: 54, borderRadius: 27, backgroundColor: colors.raised, borderWidth: 1, borderColor: colors.lineStrong, alignItems: 'center', justifyContent: 'center' }}>
                    <T w="black" size={22}>−</T>
                  </Pressable>
                  <T w="black" size={42} color={colors.pink} style={{ flex: 1, textAlign: 'center' }}>{shekels(offerFor(r))}</T>
                  <Pressable accessibilityRole="button" accessibilityLabel="עוד 5 שקלים" onPress={() => nudge(r, 500)}
                    style={{ width: 54, height: 54, borderRadius: 27, backgroundColor: colors.raised, borderWidth: 1, borderColor: colors.lineStrong, alignItems: 'center', justifyContent: 'center' }}>
                    <T w="black" size={22}>+</T>
                  </Pressable>
                </View>
                <Button
                  title={sent ? `ההצעה נשלחה (${shekels(r.my_bid)}) · מחכים לנוסע` : r.my_bid != null ? 'עדכן הצעה' : 'שלח הצעה'}
                  variant={sent ? 'ghost' : 'primary'}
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
            <T w="bold" size={16} color={colors.text}>נסיעות מתוכננות שלי</T>
            {scheduled.map((r) => (
              <View key={r.id} style={{ backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: radius.m, padding: 14, gap: 6 }}>
                <T w="heavy" size={16} color={colors.pink}>{r.scheduled_at ? when(r.scheduled_at) : ''} · {shekels(r.agreed_fare)}</T>
                <T size={14} color={colors.text}>● {r.pickup.address ?? 'נקודת איסוף'}</T>
                <T size={14} color={colors.text}>■ {r.dropoff.address ?? 'יעד'}</T>
                <T size={13} color={colors.muted}>הנסיעה תעבור למסך הנסיעה חצי שעה לפני הזמן.</T>
                <Button title="ביטול" variant="ghost" height={44} onPress={() => cancelScheduled(r)} />
              </View>
            ))}
          </View>
        )}

        {profile.driver_number && <DriverNumber number={profile.driver_number} />}
        <Button title="שינוי סיסמה" variant="ghost" onPress={() => router.push('/password')} height={44} />
      </ScrollView>
    </SafeAreaView>
  );
}
