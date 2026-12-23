import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, Linking, Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { RideMap } from '@/components/RideMap';
import { Rise } from '@/components/Rise';
import { T } from '@/components/T';
import { Tag } from '@/components/Tag';
import { api, ApiError } from '@/lib/api';
import { payLabel, shekels } from '@/lib/format';
import { useMyLocation } from '@/lib/location';
import { usePolling } from '@/lib/usePolling';
import type { Ride } from '@/lib/types';
import { colors, radius } from '@/theme';

const NEXT: Record<string, { to: 'arrived' | 'in_progress' | 'completed'; label: string } | undefined> = {
  accepted: { to: 'arrived', label: 'הגעתי לאיסוף' },
  arrived: { to: 'in_progress', label: 'הנוסע עלה' },
  in_progress: { to: 'completed', label: 'סיום נסיעה' },
};

export default function DriverRide() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [ride, setRide] = useState<Ride | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const { location } = useMyLocation();

  usePolling(async () => {
    const r = (await api.driverCurrent()).data;
    if (r) setRide(r);
    else if (!ride || ride.status !== 'completed') router.replace('/driver');
  }, 5000, ride?.status !== 'completed');

  if (!ride) return <View style={{ flex: 1 }} />;

  const next = NEXT[ride.status];
  const target = ride.status === 'in_progress' ? ride.dropoff : ride.pickup;

  async function advance() {
    if (!next) return;
    setBusy(true);
    setError(null);
    try {
      setRide((await api.driverAdvance(ride!.id, next.to)).data);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  function navigate() {
    Linking.openURL(`https://waze.com/ul?ll=${target.lat},${target.lng}&navigate=yes`);
  }

  function cancel() {
    Alert.alert('לבטל את הנסיעה?', 'ביטול יותר מ־20 דקות אחרי שהנוסע בחר בך נחשב אזהרה. 2 אזהרות משעות את החשבון.', [
      { text: 'לא', style: 'cancel' },
      { text: 'כן, לבטל', style: 'destructive', onPress: async () => { await api.driverCancel(ride!.id); router.replace('/driver'); } },
    ]);
  }

  if (ride.status === 'completed') {
    return (
      <SafeAreaView style={{ flex: 1, padding: 20, gap: 10 }}>
        <T w="medium" size={16} color={colors.muted} style={{ marginTop: 40 }}>הנסיעה הסתיימה</T>
        <T w="black" size={76} color={colors.pink} style={{ lineHeight: 84 }}>{shekels(ride.final_fare)}</T>
        <T size={16} color={colors.muted}>{ride.payment_method === 'bit' ? 'הנוסע משלם לך בביט, למספר שאיתו נרשמת' : ride.payment_method === 'card' ? 'ישולם בכרטיס' : 'לגבות במזומן'}</T>
        <T w="bold" size={18} color={colors.text} style={{ marginTop: 24 }}>איך היה הנוסע?</T>
        <View style={{ flexDirection: 'row', gap: 8 }}>
          {[1, 2, 3, 4, 5].map((n) => (
            <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} כוכבים`}
              onPress={async () => { await api.driverRate(ride.id, n).catch(() => null); router.replace('/driver'); }}
              style={{ flex: 1, height: 56, borderRadius: 16, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, alignItems: 'center', justifyContent: 'center' }}>
              <T w="black" size={22} color={colors.star}>★</T>
            </Pressable>
          ))}
        </View>
        <View style={{ marginTop: 'auto' }}><Button title="חזרה לנסיעות" variant="primary" onPress={() => router.replace('/driver')} height={64} /></View>
      </SafeAreaView>
    );
  }

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <Rise style={{ paddingHorizontal: 22, paddingTop: 20, gap: 8 }}>
        <Tag label={ride.status === 'in_progress' ? 'בדרך ליעד' : ride.status === 'arrived' ? 'מחכה לנוסע' : 'בדרך לאיסוף'} />
        <T w="black" size={34} style={{ lineHeight: 40 }}>{target.address ?? (ride.status === 'in_progress' ? 'היעד' : 'נקודת האיסוף')}</T>
      </Rise>

      <Rise delay={80}>
        <RideMap me={location} pickup={ride.pickup} dropoff={ride.dropoff} style={{ height: 200, marginHorizontal: 16, marginTop: 16, borderRadius: 24 }} />
      </Rise>

      <View style={{ marginHorizontal: 16, marginTop: 12, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: radius.m, padding: 16, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <View style={{ flex: 1 }}>
          <T w="bold" size={18} color={colors.text}>{ride.passenger?.name ?? 'נוסע'}</T>
          <T size={14} color={colors.muted}>{shekels(ride.agreed_fare ?? ride.estimated_fare)} · {payLabel(ride.payment_method)}</T>
        </View>
        {ride.passenger?.phone && (
          <Pressable accessibilityRole="button" accessibilityLabel="התקשר לנוסע" onPress={() => Linking.openURL(`tel:${ride.passenger!.phone}`)}
            style={{ height: 48, paddingHorizontal: 18, borderRadius: 24, backgroundColor: '#0F1A24', borderWidth: 1, borderColor: 'rgba(93,212,242,0.4)', alignItems: 'center', justifyContent: 'center' }}>
            <T w="bold" size={14} color={colors.cyan}>חייג</T>
          </Pressable>
        )}
      </View>

      <View style={{ marginHorizontal: 16, marginTop: 10 }}>
        <Button title="ניווט ב-Waze" variant="ghost" onPress={navigate} height={56} />
      </View>

      {error && <T w="medium" color={colors.danger} style={{ paddingHorizontal: 20, paddingTop: 12 }}>{error}</T>}

      <View style={{ marginTop: 'auto', padding: 16, gap: 10 }}>
        {next && <Button title={next.label} variant="primary" onPress={advance} loading={busy} height={88} style={{ borderRadius: 28 }} />}
        {ride.status !== 'in_progress' && <Button title="ביטול נסיעה" variant="ghost" onPress={cancel} height={48} />}
      </View>
    </SafeAreaView>
  );
}
