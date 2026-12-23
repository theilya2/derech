import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { Alert, Linking, Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { Plate } from '@/components/Plate';
import { RideMap } from '@/components/RideMap';
import { StageBar } from '@/components/StageBar';
import { Rise } from '@/components/Rise';
import { T } from '@/components/T';
import { Tag } from '@/components/Tag';
import { api } from '@/lib/api';
import { distanceM, km, localPhone, shekels, when } from '@/lib/format';
import { usePolling } from '@/lib/usePolling';
import { usePrivateEvent } from '@/lib/realtime';
import type { Bid, LatLng, Ride } from '@/lib/types';
import { accent, colors, radius } from '@/theme';

const CITY_SPEED_MS = 30 * 1000 / 3600;

export default function RideScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const [ride, setRide] = useState<Ride | null>(null);
  const [car, setCar] = useState<LatLng | null>(null);
  const [stars, setStars] = useState(0);
  const [rated, setRated] = useState(false);
  const [bids, setBids] = useState<Bid[]>([]);
  const [choosing, setChoosing] = useState<number | null>(null);
  const [bidError, setBidError] = useState<string | null>(null);
  const [now, setNow] = useState(Date.now());

  const done = ride && ['completed', 'cancelled', 'no_driver'].includes(ride.status);

  usePolling(async () => {
    const r = (await api.ride(Number(id))).data;
    setRide(r);
    if (r.driver?.location) setCar(r.driver.location);
  }, 5000, !done || !ride);

  usePrivateEvent<{ ride: Ride }>(`rides.${id}`, 'ride.updated', (e) => setRide(e.ride));

  // Price offers from drivers while the ride is open.
  const searching = ride?.status === 'searching';
  const loadBids = async () => setBids((await api.rideBids(Number(id))).data);
  usePolling(loadBids, 3000, searching);
  usePrivateEvent(`rides.${id}`, 'ride.bids', () => { loadBids().catch(() => null); });
  usePolling(() => setNow(Date.now()), 1000, searching);

  async function choose(bid: Bid) {
    setChoosing(bid.id);
    setBidError(null);
    try {
      setRide((await api.chooseBid(Number(id), bid.id)).data);
    } catch (e) {
      setBidError(e instanceof Error ? e.message : 'אין חיבור לשרת');
      loadBids().catch(() => null);
    } finally {
      setChoosing(null);
    }
  }
  usePrivateEvent<LatLng>(`rides.${id}`, 'driver.location', (e) => setCar({ lat: e.lat, lng: e.lng }));

  if (!ride) return <View style={{ flex: 1 }} />;

  const target = ride.status === 'in_progress' ? ride.dropoff : ride.pickup;
  const etaMin = car ? Math.max(1, Math.round(distanceM(car, target) * 1.3 / CITY_SPEED_MS / 60)) : null;

  const headline = {
    searching: [ride.scheduled_at ? `הזמנה ל${when(ride.scheduled_at)} · מחכים להצעות` : 'מחכים להצעות מחיר מנהגים', null],
    scheduled: [`הנסיעה נקבעה ל${when(ride.scheduled_at ?? new Date().toISOString())}`, null],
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
    <View style={{ flex: 1 }}>
      <SafeAreaView edges={['top']} style={{ paddingHorizontal: 22, paddingTop: 16, gap: 8 }}>
        <Rise style={{ gap: 6 }}>
        <Tag label={headline[0]} dot={colors.pink} />
        {headline[1] != null ? (
          <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 10 }}>
            <T w="black" size={92} color={colors.pink} style={{ lineHeight: 98 }}>{headline[1]}</T>
            <T w="heavy" size={28}>דקות</T>
          </View>
        ) : (
          <T w="black" size={44} style={{ lineHeight: 52 }}>
            {ride.status === 'completed' ? shekels(ride.final_fare)
              : ride.status === 'searching' ? (bids.length ? `${bids.length} הצעות` : '…')
              : ride.status === 'scheduled' ? shekels(ride.agreed_fare) : ''}
          </T>
        )}
        {!done && ride.status !== 'scheduled' && <View style={{ marginTop: 8 }}><StageBar status={ride.status} /></View>}
        </Rise>
      </SafeAreaView>

      <RideMap pickup={ride.pickup} dropoff={ride.dropoff} car={car} style={{ height: 180, marginHorizontal: 16, marginTop: 18, borderRadius: 24 }} />

      <SafeAreaView edges={['bottom']} style={{ marginTop: 'auto', backgroundColor: '#0B0F17', borderTopWidth: 1, borderColor: colors.line, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 16, gap: 12 }}>
        {ride.driver && !done && (
          <>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
              <Plate value={ride.driver.vehicle.plate} />
              <View>
                <T w="bold" size={16}>{[ride.driver.vehicle.make, ride.driver.vehicle.model].filter(Boolean).join(' ')}</T>
                <T size={14} color={colors.muted}>{ride.driver.vehicle.color} · {ride.driver.type === 'taxi' ? 'מונית' : 'רכב פרטי'}</T>
              </View>
            </View>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: 20, padding: 12 }}>
              <View style={[{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.pink, alignItems: 'center', justifyContent: 'center' }, accent]}>
                <T w="black" size={18} color={colors.onAccent}>{ride.driver.name?.slice(0, 1) ?? '?'}</T>
              </View>
              <View style={{ flex: 1 }}>
                <T w="bold" size={17}>{ride.driver.name}</T>
                {ride.driver.rating != null && <T size={14} color={colors.muted}><T size={14} color={colors.star}>★</T> {ride.driver.rating.toFixed(1)}</T>}
              </View>
              {ride.driver.phone && (
                <Pressable accessibilityRole="button" accessibilityLabel="התקשר לנהג" onPress={() => Linking.openURL(`tel:${ride.driver!.phone}`)}
                  style={{ width: 52, height: 52, borderRadius: 26, backgroundColor: '#0F1A24', borderWidth: 1, borderColor: 'rgba(93,212,242,0.4)', alignItems: 'center', justifyContent: 'center', boxShadow: '0 0 16px 0 rgba(93,212,242,0.25)' }}>
                  <T w="bold" size={13} color={colors.cyan}>חייג</T>
                </Pressable>
              )}
            </View>
          </>
        )}

        {searching && (
          <View style={{ gap: 10 }}>
            {bids.length === 0 ? (
              <T w="medium" size={16} color={colors.muted}>
                עוד אין הצעות.{ride.bidding_ends_at && !ride.scheduled_at
                  ? ` נשארו ${Math.max(0, Math.ceil((Date.parse(ride.bidding_ends_at) - now) / 1000))} שניות.`
                  : ' נהגים יכולים להציע עד 6 שעות לפני הנסיעה.'}
              </T>
            ) : (
              <T w="bold" size={17}>בחר את ההצעה שמתאימה לך</T>
            )}
            {bids.map((b) => (
              <View key={b.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: 20, padding: 12 }}>
                <View style={{ flex: 1, gap: 2 }}>
                  <T w="bold" size={16}>{b.driver.name ?? 'נהג'}{b.driver.rating != null ? ` · ★ ${b.driver.rating.toFixed(1)}` : ''}</T>
                  <T size={13} color={colors.muted}>
                    {[b.driver.vehicle.make, b.driver.vehicle.model, b.driver.vehicle.color].filter(Boolean).join(' ')}
                    {!ride.scheduled_at ? ` · ${km(b.distance_m)} · ${Math.max(1, Math.round(b.eta_s / 60))} דק׳ הגעה` : ''}
                  </T>
                </View>
                <T w="black" size={24} color={colors.pink}>{shekels(b.amount)}</T>
                <Button title="בחר" variant="primary" height={44} loading={choosing === b.id} disabled={choosing !== null} onPress={() => choose(b)} />
              </View>
            ))}
            {bidError && <T w="medium" color={colors.danger}>{bidError}</T>}
          </View>
        )}

        {ride.payment_method === 'bit' && ride.driver?.phone && ['accepted', 'arrived', 'in_progress', 'completed'].includes(ride.status) && (
          <View style={{ backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: 20, padding: 14, gap: 4 }}>
            <T w="bold" size={16}>{ride.status === 'completed' ? `לתשלום בביט: ${shekels(ride.final_fare)}` : 'תשלום בביט בסוף הנסיעה'}</T>
            <T size={15} color={colors.muted}>למספר שאיתו {ride.driver.name ?? 'הנהג'} נרשם: <T w="bold" size={17} selectable>{localPhone(ride.driver.phone)}</T></T>
          </View>
        )}

        {ride.status === 'completed' && !rated && (
          <View style={{ gap: 10 }}>
            <T w="bold" size={18}>איך היה עם {ride.driver?.name ?? 'הנהג'}?</T>
            <View style={{ flexDirection: 'row', gap: 8 }}>
              {[1, 2, 3, 4, 5].map((n) => (
                <Pressable key={n} accessibilityRole="button" accessibilityLabel={`${n} כוכבים`} onPress={() => rate(n)}
                  style={{ flex: 1, height: 56, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: n <= stars ? 'rgba(251,191,36,0.14)' : colors.card, borderWidth: 1, borderColor: n <= stars ? 'rgba(251,191,36,0.5)' : colors.line }}>
                  <T w="black" size={22} color={n <= stars ? colors.star : colors.muted}>★</T>
                </Pressable>
              ))}
            </View>
          </View>
        )}

        {ride.scheduled_at && ['searching', 'scheduled'].includes(ride.status) && (
          <Button title="למסך הראשי" variant="ghost" height={48} onPress={() => router.replace('/home')} />
        )}

        {['accepted', 'arrived', 'searching', 'scheduled'].includes(ride.status) && (
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button title="שתף מסלול" variant="ghost" height={48} style={{ flex: 1 }}
              onPress={() => Linking.openURL(`sms:?body=${encodeURIComponent(`אני בנסיעה עם ${ride.driver?.name ?? 'דרך'}, רכב ${ride.driver?.vehicle.plate ?? ''}`)}`)} />
            {ride.passenger_can_cancel !== false && (
              <Button title="ביטול" variant="danger" height={48} style={{ flex: 1 }} onPress={cancel} />
            )}
          </View>
        )}

        {done && <Button title={ride.status === 'no_driver' ? 'לנסות שוב' : 'סיום'} variant="primary" onPress={() => router.replace('/home')} />}
      </SafeAreaView>
    </View>
  );
}
