import { View } from 'react-native';

import { colors, radius } from '@/theme';
import { T } from './T';

/** The permanent number a private driver gives when contacting us. Long-press copies it. */
export function DriverNumber({ number }: { number: string }) {
  return (
    <View style={{ backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: radius.m, padding: 14, gap: 2 }}>
      <T size={13} color={colors.muted}>מספר הנהג שלך</T>
      <T selectable w="black" size={30} color={colors.cyan} accessibilityLabel={`מספר הנהג שלך: ${number.split('').join(' ')}`} style={{ letterSpacing: 3 }}>{number}</T>
      <T size={13} color={colors.muted}>המספר קבוע. בכל פנייה אלינו, אמור לנו אותו.</T>
    </View>
  );
}
