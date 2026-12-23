import { View } from 'react-native';

import { colors } from '@/theme';
import { T } from './T';

/** A small pill above a heading, with a glowing dot. */
export function Tag({ label, dot = colors.cyan }: { label: string; dot?: string }) {
  return (
    <View style={{ alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 8, height: 30, paddingHorizontal: 12,
      borderRadius: 15, borderWidth: 1, borderColor: 'rgba(93,212,242,0.28)', backgroundColor: 'rgba(93,212,242,0.07)' }}>
      <View style={{ width: 7, height: 7, borderRadius: 4, backgroundColor: dot, boxShadow: `0 0 8px 0 ${dot}` }} />
      <T w="bold" size={12} color="#B7E9F7">{label}</T>
    </View>
  );
}
