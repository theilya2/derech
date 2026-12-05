import { View, type StyleProp, type ViewStyle } from 'react-native';
import MapView, { Marker, Polyline } from 'react-native-maps';

import type { LatLng } from '@/lib/types';
import { mapsEnabled } from '@/lib/maps';
import { colors } from '@/theme';

type Props = {
  me?: LatLng | null;
  pickup?: LatLng | null;
  dropoff?: LatLng | null;
  car?: LatLng | null;
  cars?: LatLng[];
  style?: StyleProp<ViewStyle>;
  dark?: boolean;
};

const ll = (p: LatLng) => ({ latitude: p.lat, longitude: p.lng });

/** Map with optional pickup, dropoff, the assigned car and nearby cars. */
export function RideMap({ me, pickup, dropoff, car, cars = [], style, dark }: Props) {
  const points = [me, pickup, dropoff, car].filter(Boolean) as LatLng[];
  const center = points[0] ?? { lat: 32.0853, lng: 34.7818 };

  return (
    <View style={[{ overflow: 'hidden', backgroundColor: dark ? colors.nightCard : colors.map }, style]}>
      {mapsEnabled && <MapView
        style={{ flex: 1 }}
        initialRegion={{ ...ll(center), latitudeDelta: 0.03, longitudeDelta: 0.03 }}
        showsUserLocation={!!me}
        userInterfaceStyle={dark ? 'dark' : 'light'}
        toolbarEnabled={false}
        onMapReady={undefined}
      >
        {pickup && <Marker coordinate={ll(pickup)} title="איסוף" pinColor={colors.indigo} />}
        {dropoff && <Marker coordinate={ll(dropoff)} title="יעד" pinColor={colors.lime} />}
        {pickup && dropoff && <Polyline coordinates={[ll(pickup), ll(dropoff)]} strokeColor={colors.indigo} strokeWidth={5} />}
        {car && <Marker coordinate={ll(car)} title="הנהג" pinColor={colors.ink} />}
        {cars.map((c, i) => <Marker key={i} coordinate={ll(c)} pinColor={colors.ink} />)}
      </MapView>}
    </View>
  );
}
