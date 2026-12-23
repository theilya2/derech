import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { RideMap } from '@/components/RideMap';
import { Rise } from '@/components/Rise';
import { T } from '@/components/T';
import { Tag } from '@/components/Tag';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { distanceM, minutes, shekels, when } from '@/lib/format';
import { useMyLocation } from '@/lib/location';
import { getSaved, type SavedKind } from '@/lib/places';
import type { Place, Quote, Ride } from '@/lib/types';
import { accent, colors, glow, radius } from '@/theme';

function greeting(): string {
  const h = new Date().getHours();
  if (h < 12) return 'בוקר טוב';
  if (h < 17) return 'צהריים טובים';
  return 'ערב טוב';
}

type Shortcut = { kind: SavedKind; label: string; place: Place | null; quote: Quote | null };

export default function PassengerHome() {
  const { user } = useAuth();
  const { location, denied } = useMyLocation();
  const [shortcuts, setShortcuts] = useState<Shortcut[]>([
    { kind: 'home', label: 'הביתה', place: null, quote: null },
    { kind: 'work', label: 'לעבודה', place: null, quote: null },
  ]);

  const [upcoming, setUpcoming] = useState<Ride[]>([]);

  useFocusEffect(useCallback(() => {
    let alive = true;
    (async () => {
      api.upcomingRides().then((r) => alive && setUpcoming(r.data)).catch(() => null);
      // Resume an active ride if there is one.
      const current = await api.currentRide().catch(() => null);
      if (current?.data && alive) {
        router.replace({ pathname: '/ride', params: { id: String(current.data.id) } });
        return;
      }
      const next = await Promise.all((['home', 'work'] as SavedKind[]).map(async (kind) => {
        const place = await getSaved(kind);
        const quote = place && location && distanceM(place, location) > 200
          ? await api.estimate(location, place).catch(() => null)
          : null;
        return { kind, label: kind === 'home' ? 'הביתה' : 'לעבודה', place, quote };
      }));
      if (alive) setShortcuts(next);
    })();
    return () => { alive = false; };
  }, [location]));

  function open(s: Shortcut) {
    if (s.place) {
      router.push({ pathname: '/book', params: { lat: String(s.place.lat), lng: String(s.place.lng), address: s.place.address ?? s.label } });
    } else {
      router.push({ pathname: '/pick', params: { save: s.kind } });
    }
  }

  const card = { backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line } as const;

  return (
    <SafeAreaView style={{ flex: 1 }} edges={['top']}>
      <Rise>
        <RideMap me={location} style={{ height: 250, marginHorizontal: 16, marginTop: 8, borderRadius: radius.l }} />
      </Rise>

      <Rise delay={80} style={{ paddingHorizontal: 20, paddingTop: 20, gap: 10 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <Tag label={`${greeting()}${user?.name ? `, ${user.name}` : ''}`} />
          <Pressable accessibilityRole="button" onPress={() => router.push('/password')} hitSlop={12}>
            <T w="medium" size={13} color={colors.muted}>שינוי סיסמה</T>
          </Pressable>
        </View>
        <T w="black" size={42} style={{ lineHeight: 48 }}>לאן <T w="black" size={42} color={colors.pink}>הפעם?</T></T>
        {denied && <T size={14} color={colors.danger}>צריך הרשאת מיקום כדי לאסוף אותך מהמקום שלך</T>}
      </Rise>

      <Rise delay={160} style={{ flexDirection: 'row', gap: 12, paddingHorizontal: 20, paddingTop: 16 }}>
        {shortcuts.map((s, i) => (
          <Pressable
            key={s.kind}
            accessibilityRole="button"
            onPress={() => open(s)}
            style={({ pressed }) => [{ flex: 1, minHeight: 124, borderRadius: radius.m, padding: 16, gap: 14, opacity: pressed ? 0.85 : 1 }, card]}
          >
            <View style={[{ width: 40, height: 40, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.pink },
              { backgroundImage: i === 0 ? 'linear-gradient(135deg, #D97CF9, #5DD4F2)' : 'linear-gradient(135deg, #5DD4F2, #3B82F6)' }]}>
              <T w="black" size={18} color={colors.onAccent}>{i === 0 ? '●' : '■'}</T>
            </View>
            <View style={{ gap: 4 }}>
              <T w="heavy" size={19}>{s.label}</T>
              <T w="medium" size={13} color={colors.muted}>
                {s.place ? (s.quote ? `${minutes(s.quote.duration_s)} · כ-${shekels(s.quote.fare)}` : s.place.address ?? '') : 'הגדר כתובת'}
              </T>
            </View>
          </Pressable>
        ))}
      </Rise>

      {upcoming.length > 0 && (
        <Rise delay={240} style={{ paddingHorizontal: 20, paddingTop: 16, gap: 8 }}>
          <T w="bold" size={15} color={colors.soft}>נסיעות מתוכננות</T>
          {upcoming.slice(0, 3).map((r) => (
            <Pressable key={r.id} accessibilityRole="button" onPress={() => router.push({ pathname: '/ride', params: { id: String(r.id) } })}
              style={[{ flexDirection: 'row', alignItems: 'center', gap: 10, borderRadius: radius.s, padding: 12 }, card]}>
              <View style={{ flex: 1 }}>
                <T w="bold" size={15}>{r.scheduled_at ? when(r.scheduled_at) : ''} · {r.dropoff.address ?? 'יעד'}</T>
                <T size={13} color={colors.muted}>{r.status === 'scheduled' ? `נקבע נהג · ${shekels(r.agreed_fare)}` : 'מחכים להצעות מנהגים'}</T>
              </View>
              <T w="black" size={18} color={colors.muted}>›</T>
            </Pressable>
          ))}
        </Rise>
      )}

      <View style={{ marginTop: 'auto', padding: 16, paddingBottom: 28 }}>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="בחירת יעד"
          onPress={() => router.push('/pick')}
          style={[{ height: 64, borderRadius: 32, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 8, gap: 10 }, card, { borderColor: 'rgba(217,124,249,0.35)' }]}
        >
          <View style={{ flex: 1, paddingHorizontal: 12 }}>
            <T w="medium" size={17} color={colors.soft}>לאן נוסעים?</T>
          </View>
          <View style={[{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.pink, alignItems: 'center', justifyContent: 'center' }, accent, glow]}>
            <T w="black" size={22} color={colors.onAccent}>›</T>
          </View>
        </Pressable>
      </View>
    </SafeAreaView>
  );
}
