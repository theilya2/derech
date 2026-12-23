import { View } from 'react-native';

import { colors } from '@/theme';
import { T } from './T';

/** An Israeli licence plate, big enough to spot the car from the curb. */
export function Plate({ value, size = 24 }: { value: string | null; size?: number }) {
  if (!value) return null;
  return (
    <View style={{ backgroundColor: colors.plate, borderWidth: 2, borderColor: colors.bg, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 4,
      boxShadow: '0 0 0 1px rgba(255,216,77,0.5)' }}>
      <T w="black" size={size} color={colors.bg} style={{ writingDirection: 'ltr', textAlign: 'center', letterSpacing: 1 }}>{value}</T>
    </View>
  );
}
