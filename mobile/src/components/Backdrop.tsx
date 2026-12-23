import { View } from 'react-native';

import { backdrop, colors } from '@/theme';

/** The dark ground with two soft lights, behind every screen. */
export function Backdrop() {
  return <View pointerEvents="none" style={[{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: colors.bg }, backdrop]} />;
}
