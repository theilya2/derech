import { router, useLocalSearchParams } from 'expo-router';
import { useRef, useState, type ComponentRef } from 'react';
import { ActivityIndicator, Keyboard, Pressable, TextInput, View } from 'react-native';
import MapView from 'react-native-maps';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { addressFor, searchAddress, useMyLocation } from '@/lib/location';
import { mapsEnabled } from '@/lib/maps';
import { setSaved, type SavedKind } from '@/lib/places';
import type { LatLng } from '@/lib/types';
import { accent, colors, darkMapStyle, fonts, glow, radius } from '@/theme';

/**
 * Choose a destination: type an address and pick a match, or move the map
 * under the fixed pin.
 */
export default function Pick() {
  const { save } = useLocalSearchParams<{ save?: SavedKind }>();
  const { location } = useMyLocation();
  const [center, setCenter] = useState<LatLng | null>(null);
  const [address, setAddress] = useState<string | null>(null);
  const start = location ?? { lat: 32.0853, lng: 34.7818 };
  const map = useRef<ComponentRef<typeof MapView>>(null);
  const skipNextMove = useRef(false);
  const [query, setQuery] = useState('');
  const [results, setResults] = useState<{ lat: number; lng: number; address: string }[] | null>(null);
  const [searching, setSearching] = useState(false);

  async function search() {
    Keyboard.dismiss();
    setSearching(true);
    setResults(await searchAddress(query));
    setSearching(false);
  }

  function choose(r: { lat: number; lng: number; address: string }) {
    setCenter({ lat: r.lat, lng: r.lng });
    setAddress(r.address);
    setResults(null);
    setQuery(r.address);
    if (map.current) {
      skipNextMove.current = true; // keep the label the passenger chose
      map.current.animateToRegion({ latitude: r.lat, longitude: r.lng, latitudeDelta: 0.008, longitudeDelta: 0.008 }, 400);
    }
  }

  async function confirm() {
    const p = center ?? start;
    const place = { ...p, address };
    if (save) await setSaved(save, place);
    router.replace({ pathname: '/book', params: { lat: String(p.lat), lng: String(p.lng), address: address ?? '' } });
  }

  return (
    <View style={{ flex: 1 }}>
      {mapsEnabled ? <MapView
        ref={map}
        style={{ flex: 1 }}
        initialRegion={{ latitude: start.lat, longitude: start.lng, latitudeDelta: 0.02, longitudeDelta: 0.02 }}
        showsUserLocation
        userInterfaceStyle="dark"
        customMapStyle={darkMapStyle}
        onRegionChangeComplete={async (r) => {
          if (skipNextMove.current) { skipNextMove.current = false; return; }
          const p = { lat: r.latitude, lng: r.longitude };
          setCenter(p);
          setAddress(await addressFor(p));
        }}
      /> : <View style={{ flex: 1, backgroundColor: colors.map }} />}
      <View pointerEvents="none" style={{ position: 'absolute', top: '50%', alignSelf: 'center', marginTop: -36 }}>
        <View style={[{ width: 28, height: 28, borderRadius: 14, backgroundColor: colors.pink, borderWidth: 4, borderColor: colors.bg }, accent, glow]} />
        <View style={{ width: 4, height: 16, backgroundColor: colors.text, alignSelf: 'center' }} />
      </View>
      <SafeAreaView edges={['top']} style={{ position: 'absolute', top: 0, left: 0, right: 0, paddingHorizontal: 16, paddingTop: 8, gap: 8 }}>
        <View style={{ flexDirection: 'row', alignItems: 'center', backgroundColor: colors.card, borderRadius: 28, paddingHorizontal: 8, height: 56, gap: 6,
          borderWidth: 1, borderColor: colors.lineStrong, boxShadow: '0 6px 20px 0 rgba(0,0,0,0.45)' }}>
          <TextInput
            value={query}
            onChangeText={(v) => { setQuery(v); setResults(null); }}
            onSubmitEditing={search}
            returnKeyType="search"
            placeholder="הקלד כתובת: רחוב, מספר ועיר"
            placeholderTextColor={colors.muted}
            accessibilityLabel="חיפוש כתובת"
            style={{ flex: 1, height: 56, paddingHorizontal: 12, fontFamily: fonts.medium, fontSize: 16, color: colors.text, textAlign: 'right' }}
          />
          <Pressable accessibilityRole="button" accessibilityLabel="חפש" onPress={search} disabled={query.trim().length < 2}
            style={[{ height: 44, paddingHorizontal: 16, borderRadius: 22, backgroundColor: colors.pink, alignItems: 'center', justifyContent: 'center', opacity: query.trim().length < 2 ? 0.4 : 1 }, accent]}>
            {searching ? <ActivityIndicator color={colors.onAccent} /> : <T w="heavy" size={15} color={colors.onAccent}>חפש</T>}
          </Pressable>
        </View>
        {results && (
          <View style={{ backgroundColor: colors.card, borderWidth: 1, borderColor: colors.lineStrong, borderRadius: radius.m, overflow: 'hidden' }}>
            {results.length === 0 ? (
              <T size={15} color={colors.muted} style={{ padding: 16 }}>לא מצאנו את הכתובת. נסו להוסיף מספר בית ועיר.</T>
            ) : results.map((r, i) => (
              <Pressable key={`${r.lat},${r.lng}`} accessibilityRole="button" onPress={() => choose(r)}
                style={{ padding: 16, borderTopWidth: i ? 1 : 0, borderTopColor: colors.line }}>
                <T w="medium" size={16}>{r.address}</T>
              </Pressable>
            ))}
          </View>
        )}
      </SafeAreaView>

      <SafeAreaView edges={['bottom']} style={{ position: 'absolute', bottom: 0, left: 0, right: 0, backgroundColor: colors.card, borderTopWidth: 1, borderColor: colors.line, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 16, gap: 14 }}>
        <View style={{ gap: 2, paddingHorizontal: 4 }}>
          <T size={14} color={colors.muted}>{save === 'home' ? 'הכתובת של הבית' : save === 'work' ? 'הכתובת של העבודה' : 'היעד'}</T>
          <T w="black" size={24}>{address ?? (mapsEnabled ? 'הקלד כתובת או הזז את המפה' : 'הקלד כתובת למעלה')}</T>
        </View>
        <Button title={save ? 'שמור והמשך' : 'זה היעד'} variant="primary" onPress={confirm} height={64} disabled={!mapsEnabled && !center} />
        <Button title="חזרה" variant="ghost" onPress={() => router.back()} height={48} />
      </SafeAreaView>
    </View>
  );
}
