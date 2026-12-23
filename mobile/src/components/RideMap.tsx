import { View, type StyleProp, type ViewStyle } from 'react-native';
import MapView, { Marker, Polyline } from 'react-native-maps';

import type { LatLng } from '@/lib/types';
import { mapsEnabled } from '@/lib/maps';
import { colors, darkMapStyle } from '@/theme';

type Props = {
  me?: LatLng | null;
  pickup?: LatLng | null;
  dropoff?: LatLng | null;
  car?: LatLng | null;
  cars?: LatLng[];
  style?: StyleProp<ViewStyle>;
};

const ll = (p: LatLng) => ({ latitude: p.lat, longitude: p.lng });

/** Dark map with optional pickup, dropoff, the assigned car and nearby cars. */
export function RideMap({ me, pickup, dropoff, car, cars = [], style }: Props) {
  const points = [me, pickup, dropoff, car].filter(Boolean) as LatLng[];
  const center = points[0] ?? { lat: 32.0853, lng: 34.7818 };

  return (
    <View style={[{ overflow: 'hidden', backgroundColor: colors.map, borderWidth: 1, borderColor: colors.line }, style]}>
      {mapsEnabled && <MapView
        style={{ flex: 1 }}
        initialRegion={{ ...ll(center), latitudeDelta: 0.03, longitudeDelta: 0.03 }}
        showsUserLocation={!!me}
        userInterfaceStyle="dark"
        customMapStyle={darkMapStyle}
        toolbarEnabled={false}
      >
        {pickup && dropoff && <Polyline coordinates={[ll(pickup), ll(dropoff)]} strokeColor="rgba(217,124,249,0.25)" strokeWidth={12} />}
        {pickup && dropoff && <Polyline coordinates={[ll(pickup), ll(dropoff)]} strokeColor={colors.cyan} strokeWidth={5} />}
        {pickup && <Marker coordinate={ll(pickup)} title="איסוף" pinColor={colors.pink} />}
        {dropoff && <Marker coordinate={ll(dropoff)} title="יעד" pinColor={colors.cyan} />}
        {car && <Marker coordinate={ll(car)} title="הנהג" pinColor="#FFFFFF" />}
        {cars.map((c, i) => <Marker key={i} coordinate={ll(c)} pinColor={colors.soft} />)}
      </MapView>}
    </View>
  );
}
