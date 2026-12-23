import { ActivityIndicator, View } from 'react-native';

import { colors } from '@/theme';
import { Backdrop } from './Backdrop';
import { T } from './T';

/** Shown while a new version of the app downloads on launch. */
export function UpdatingScreen() {
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 16, padding: 32 }}>
      <Backdrop />
      <ActivityIndicator size="large" color={colors.cyan} />
      <T w="black" size={26} style={{ textAlign: 'center' }}>מעדכנים את האפליקציה</T>
      <T size={16} color={colors.muted} style={{ textAlign: 'center' }}>זה ייקח רק כמה שניות, והאפליקציה תיפתח מחדש לבד.</T>
    </View>
  );
}
