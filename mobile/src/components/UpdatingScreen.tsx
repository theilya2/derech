import { ActivityIndicator, View } from 'react-native';

import { colors } from '@/theme';
import { T } from './T';

/** Shown while a new version of the app downloads on launch. */
export function UpdatingScreen({ dark }: { dark: boolean }) {
  const fg = dark ? '#FFFFFF' : colors.ink;
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16, padding: 32, backgroundColor: dark ? colors.night : colors.ground }}>
      <ActivityIndicator size="large" color={dark ? colors.lime : colors.indigo} />
      <T w="black" size={26} color={fg} style={{ textAlign: 'center' }}>מעדכנים את האפליקציה</T>
      <T size={16} color={dark ? colors.nightMuted : colors.muted} style={{ textAlign: 'center' }}>זה ייקח רק כמה שניות, והאפליקציה תיפתח מחדש לבד.</T>
    </View>
  );
}
