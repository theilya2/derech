import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Pressable, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { RideMap } from '@/components/RideMap';
import { SlideToConfirm } from '@/components/SlideToConfirm';
import { T } from '@/components/T';
import { WhenPicker } from '@/components/WhenPicker';
import { api, ApiError } from '@/lib/api';
import { km, minutes, shekels } from '@/lib/format';
import { addressFor, useMyLocation } from '@/lib/location';
import type { Quote } from '@/lib/types';
import { colors, radius } from '@/theme';

export default function Book() {
  const params = useLocalSearchParams<{ lat: string; lng: string; address?: string }>();
  const dropoff = useMemo(() => ({ lat: Number(params.lat), lng: Number(params.lng), address: params.address || null }), [params.lat, params.lng, params.address]);
  const { location } = useMyLocation();
  const [pickupAddress, setPickupAddress] = useState<string | null>(null);
  const [quote, setQuote] = useState<Quote | null>(null);
  const [payment, setPayment] = useState<'cash' | 'bit'>('cash');
  const [vehicle, setVehicle] = useState<'taxi' | 'private'>('taxi');
  const privateOn = quote?.private_drivers_enabled === true;
  const [scheduledAt, setScheduledAt] = useState<Date | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!location) return;
    addressFor(location).then(setPickupAddress);
    api.estimate(location, dropoff).then(setQuote).catch(() => setError('לא הצלחנו לחשב מחיר'));
  }, [location, dropoff]);

  async function book() {
    if (!location) return;
    setBusy(true);
    setError(null);
    try {
      const res = await api.requestRide({ ...location, address: pickupAddress }, dropoff, payment, scheduledAt?.toISOString(), privateOn ? vehicle : 'taxi');
      router.replace({ pathname: '/ride', params: { id: String(res.data.id) } });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  const eta = quote ? new Date(Date.now() + quote.duration_s * 1000) : null;

  return (
    <View style={{ flex: 1 }}>
      <RideMap me={location} pickup={location} dropoff={dropoff} style={{ height: 400 }} />
      <SafeAreaView edges={['top']} style={{ position: 'absolute', top: 0, right: 16 }}>
        <Pressable accessibilityRole="button" accessibilityLabel="חזרה" onPress={() => router.back()}
          style={{ width: 48, height: 48, borderRadius: 24, backgroundColor: colors.card, alignItems: 'center', justifyContent: 'center', marginTop: 8 }}>
          <T w="black" size={22}>›</T>
        </Pressable>
      </SafeAreaView>
      {eta && (
        <View style={{ position: 'absolute', top: 250, left: 24, backgroundColor: colors.ink, borderRadius: 16, paddingHorizontal: 12, paddingVertical: 8 }}>
          <T size={12} color={colors.indigoSoft}>הגעה משוערת</T>
          <T w="black" size={18} color="#FFFFFF">{eta.toLocaleTimeString('he-IL', { hour: '2-digit', minute: '2-digit' })}</T>
        </View>
      )}

      <SafeAreaView edges={['bottom']} style={{ position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: colors.ground, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, paddingHorizontal: 16, paddingTop: 20, paddingBottom: 12, gap: 14 }}>
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 10, paddingHorizontal: 4 }}>
          <View style={{ flex: 1, gap: 2 }}>
            <T size={14} color={colors.muted}>{pickupAddress ? `מ${pickupAddress} אל` : 'מהמיקום שלך אל'}</T>
            <T w="black" size={26} numberOfLines={1}>{dropoff.address || 'היעד שבחרת'}</T>
          </View>
          {quote && <T w="medium" size={14} color={colors.muted}>{km(quote.distance_m)} · {minutes(quote.duration_s)}</T>}
        </View>

        <View style={{ flexDirection: 'row', gap: 10 }}>
          {(['taxi', 'private'] as const).map((v) => {
            const available = v === 'taxi' || privateOn;
            const chosen = available && (privateOn ? vehicle : 'taxi') === v;
            return (
              <Pressable key={v} accessibilityRole="radio" accessibilityState={{ checked: chosen, disabled: !available }}
                disabled={!available} onPress={() => setVehicle(v)}
                style={{ flex: 1, borderRadius: radius.m, padding: 14, gap: 8,
                  borderWidth: chosen ? 2 : 1, borderStyle: available ? 'solid' : 'dashed',
                  borderColor: chosen ? colors.ink : '#B9B5AD', backgroundColor: chosen ? colors.card : 'transparent' }}>
                <T w="black" size={17} color={available ? colors.ink : colors.muted}>{v === 'taxi' ? 'מונית' : 'רכב פרטי'}</T>
                {available ? (
                  <>
                    <T w="black" size={28}>{quote ? shekels(quote.fare) : '…'}</T>
                    <T size={13} color={colors.muted}>משוער · הנהגים יציעו מחיר ותבחר</T>
                  </>
                ) : (
                  <>
                    <T w="bold" size={20} color={colors.muted}>בקרוב</T>
                    <T size={13} color={colors.muted}>כשהחוק יאפשר</T>
                  </>
                )}
              </Pressable>
            );
          })}
        </View>

        <WhenPicker value={scheduledAt} onChange={setScheduledAt} minAheadMin={quote?.schedule_min_ahead_min ?? 390} />

        <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', backgroundColor: colors.soft, borderRadius: 20, padding: 4 }}>
          {(['cash', 'bit'] as const).map((m) => (
            <Pressable key={m} accessibilityRole="radio" accessibilityState={{ checked: payment === m }} onPress={() => setPayment(m)}
              style={{ flex: 1, height: 40, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: payment === m ? colors.card : 'transparent' }}>
              <T w={payment === m ? 'bold' : 'medium'} size={14}>{m === 'cash' ? 'מזומן' : 'ביט'}</T>
            </Pressable>
          ))}
        </View>

        {error && <T w="medium" color={colors.danger}>{error}</T>}
        <SlideToConfirm label={scheduledAt ? 'החלק להזמנה מראש' : 'החלק להזמנה'} onConfirm={book} loading={busy} />
      </SafeAreaView>
    </View>
  );
}
