import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, Linking, Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { Plate } from '@/components/Plate';
import { RideMap } from '@/components/RideMap';
import { StageBar } from '@/components/StageBar';
import { T } from '@/components/T';
import { api } from '@/lib/api';
import { distanceM, shekels } from '@/lib/format';
import { usePolling } from '@/lib/usePolling';
import { usePrivateEvent } from '@/lib/realtime';
import type { LatLng, Ride } from '@/lib/types';
import { colors, radius } from '@/theme';

const CITY_SPEED_MS = 30 * 1000 / 3600;

export default function RideScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [ride, setRide] = useState<Ride | null>(null);
  const [car, setCar] = useState<LatLng | null>(null);
  const [stars, setStars] = useState(0);
  const [rated, setRated] = useState(false);

  const done = ride && ['completed', 'cancelled', 'no_driver'].includes(ride.status);

  usePolling(async () => {
    const r = (await api.ride(Number(id))).data;
    setRide(r);
    if (r.driver?.location) setCar(r.driver.location);
  }, 5000, !done || !ride);

  usePrivateEvent<{ ride: Ride }>(`rides.${id}`, 'ride.updated', (e) => setRide(e.ride));
  usePrivateEvent<LatLng>(`rides.${id}`, 'driver.location', (e) => setCar({ lat: e.lat, lng: e.lng }));

  if (!ride) return <View style={{ flex: 1, backgroundColor: colors.indigo }} />;

  const target = ride.status === 'in_progress' ? ride.dropoff : ride.pickup;
  const etaMin = car ? Math.max(1, Math.round(distanceM(car, target) * 1.3 / CITY_SPEED_MS / 60)) : null;

  const headline = {
    searching: ['מחפשים לך נהג', null],
    accepted: [`${ride.driver?.name ?? 'הנהג'} בדרך אליך`, etaMin],
    arrived: ['הנהג מחכה לך', null],
    in_progress: ['בדרך ליעד', etaMin],
    completed: ['הגעת', null],
    cancelled: ['הנסיעה בוטלה', null],
    no_driver: ['לא מצאנו נהג פנוי', null],
  }[ride.status] as [string, number | null];

  function cancel() {
    Alert.alert('לבטל את הנסיעה?', undefined, [
      { text: 'לא', style: 'cancel' },
      { text: 'כן, לבטל', style: 'destructive', onPress: async () => setRide((await api.cancelRide(ride!.id)).data) },
    ]);
  }

  async function rate(n: number) {
    setStars(n);
    await api.rateRide(ride!.id, n).catch(() => null);
    setRated(true);
  }

  return (
    <View style={{ flex: 1, backgroundColor: colors.indigo }}>
      <SafeAreaView edges={['top']} style={{ paddingHorizontal: 24, paddingTop: 12, gap: 4 }}>
        <T w="medium" size={16} color={colors.indigoSoft}>{headline[0]}</T>
        {headline[1] != null ? (
          <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 8 }}>
            <T w="black" size={88} color="#FFFFFF" style={{ lineHeight: 92 }}>{headline[1]}</T>
            <T w="bold" size={28} color="#FFFFFF">דקות</T>
          </View>
        ) : (
          <T w="black" size={44} color="#FFFFFF" style={{ lineHeight: 50 }}>
            {ride.status === 'completed' ? shekels(ride.final_fare) : ride.status === 'searching' ? '…' : ''}
          </T>
        )}
        {!done && <View style={{ marginTop: 16 }}><StageBar status={ride.status} /></View>}
      </SafeAreaView>

      <RideMap pickup={ride.pickup} dropoff={ride.dropoff} car={car} style={{ height: 170, marginHorizontal: 16, marginTop: 20, borderRadius: 28 }} />

      <SafeAreaView edges={['bottom']} style={{ marginTop: 'auto', backgroundColor: colors.ground, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 16, gap: 14 }}>
        {ride.driver && !done && (
          <>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
              <Plate value={ride.driver.vehicle.plate} />
              <View>
                <T w="bold" size={16}>{[ride.driver.vehicle.make, ride.driver.vehicle.model].filter(Boolean).join(' ')}</T>
                <T size={14} color={colors.muted}>{ride.driver.vehicle.color} · {ride.driver.type === 'taxi' ? 'מונית' : 'רכב פרטי'}</T>
              </View>
            </View>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: colors.card, borderRadius: 20, padding: 12 }}>
              <View style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.lime, alignItems: 'center', justifyContent: 'center' }}>
                <T w="black" size={18}>{ride.driver.name?.slice(0, 1) ?? '?'}</T>
              </View>
              <View style={{ flex: 1 }}>
                <T w="bold" size={17}>{ride.driver.name}</T>
                {ride.driver.rating != null && <T size={14} color={colors.muted}>★ {ride.driver.rating.toFixed(1)}</T>}
              </View>
              {ride.driver.phone && (
                <Pressable accessibilityRole="button" accessibilityLabel="התקשר לנהג" onPress={() => Linking.openURL(`tel:${ride.driver!.phone}`)}
                  style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.ink, alignItems: 'center', justifyContent: 'center' }}>
                  <T w="bold" size={13} color="#FFFFFF">חייג</T>
                </Pressable>
              )}
            </View>
          </>
        )}

        {ride.status === 'completed' && !rated && (
          <View style={{ gap: 10 }}>
            <T w="bold" size={18}>איך היה עם {ride.driver?.name ?? 'הנהג'}?</T>
            <View style={{ flexDirection: 'row', gap: 8 }}>
              {[1, 2, 3, 4, 5].map((n) => (
                <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} כוכבים`} onPress={() => rate(n)}
                  style={{ flex: 1, height: 56, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: n <= stars ? colors.lime : colors.card }}>
                  <T w="black" size={22}>★</T>
                </Pressable>
              ))}
            </View>
          </View>
        )}

        {['accepted', 'arrived', 'searching'].includes(ride.status) && (
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button title="שתף מסלול" variant="ghost" height={48} style={{ flex: 1 }}
              onPress={() => Linking.openURL(`sms:?body=${encodeURIComponent(`אני בנסיעה עם ${ride.driver?.name ?? 'דרך'}, רכב ${ride.driver?.vehicle.plate ?? ''}`)}`)} />
            <Button title="ביטול" variant="danger" height={48} style={{ flex: 1 }} onPress={cancel} />
          </View>
        )}

        {done && <Button title={ride.status === 'no_driver' ? 'לנסות שוב' : 'סיום'} variant="lime" onPress={() => router.replace('/home')} />}
      </SafeAreaView>
    </View>
  );
}
