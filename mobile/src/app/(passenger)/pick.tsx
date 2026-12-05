import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import MapView from 'react-native-maps';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { addressFor, useMyLocation } from '@/lib/location';
import { mapsEnabled } from '@/lib/maps';
import { setSaved, type SavedKind } from '@/lib/places';
import type { LatLng } from '@/lib/types';
import { colors, radius } from '@/theme';

/**
 * Choose a destination by moving the map under a fixed pin.
 * (Address search comes with the Google Places key.)
 */
export default function Pick() {
  const { save } = useLocalSearchParams<{ save?: SavedKind }>();
  const { location } = useMyLocation();
  const [center, setCenter] = useState<LatLng | null>(null);
  const [address, setAddress] = useState<string | null>(null);
  const start = location ?? { lat: 32.0853, lng: 34.7818 };

  async function confirm() {
    const p = center ?? start;
    const place = { ...p, address };
    if (save) await setSaved(save, place);
    router.replace({ pathname: '/book', params: { lat: String(p.lat), lng: String(p.lng), address: address ?? '' } });
  }

  return (
    <View style={{ flex: 1 }}>
      {mapsEnabled ? <MapView
        style={{ flex: 1 }}
        initialRegion={{ latitude: start.lat, longitude: start.lng, latitudeDelta: 0.02, longitudeDelta: 0.02 }}
        showsUserLocation
        onRegionChangeComplete={async (r) => {
          const p = { lat: r.latitude, lng: r.longitude };
          setCenter(p);
          setAddress(await addressFor(p));
        }}
      /> : <View style={{ flex: 1, backgroundColor: colors.map }} />}
      <View pointerEvents="none" style={{ position: 'absolute', top: '50%', alignSelf: 'center', marginTop: -36 }}>
        <View style={{ width: 28, height: 28, borderRadius: 14, backgroundColor: colors.lime, borderWidth: 4, borderColor: colors.ink }} />
        <View style={{ width: 4, height: 16, backgroundColor: colors.ink, alignSelf: 'center' }} />
      </View>
      <SafeAreaView edges={['bottom']} style={{ position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: colors.ground, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 16, gap: 14 }}>
        <View style={{ gap: 2, paddingHorizontal: 4 }}>
          <T size={14} color={colors.muted}>{save === 'home' ? 'הכתובת של הבית' : save === 'work' ? 'הכתובת של העבודה' : 'היעד'}</T>
          <T w="black" size={24}>{address ?? (mapsEnabled ? 'הזז את המפה אל היעד' : 'המיקום הנוכחי שלך')}</T>
        </View>
        <Button title={save ? 'שמור והמשך' : 'זה היעד'} variant="lime" onPress={confirm} height={64} />
        <Button title="חזרה" variant="ghost" onPress={() => router.back()} height={48} />
      </SafeAreaView>
    </View>
  );
}
