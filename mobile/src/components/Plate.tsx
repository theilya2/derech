import { View } from 'react-native';

import { colors } from '@/theme';
import { T } from './T';

/** An Israeli licence plate, big enough to spot the car from the curb. */
export function Plate({ value, size = 26 }: { value: string | null; size?: number }) {
  if (!value) return null;
  return (
    <View style={{ backgroundColor: colors.plate, borderWidth: 2, borderColor: colors.ink, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 4 }}>
      <T w="black" size={size} style={{ writingDirection: 'ltr', textAlign: 'center', letterSpacing: 1 }}>{value}</T>
    </View>
  );
}
