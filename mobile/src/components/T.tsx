import { Text, type TextProps } from 'react-native';

import { colors, fonts } from '@/theme';

type Weight = keyof typeof fonts;

/** Text in Rubik, right-aligned for Hebrew. */
export function T({ w = 'regular', size = 16, color = colors.text, style, ...rest }: TextProps & { w?: Weight; size?: number; color?: string }) {
  return (
    <Text
      {...rest}
      style={[{ fontFamily: fonts[w], fontSize: size, color, textAlign: 'right', writingDirection: 'rtl' }, style]}
    />
  );
}
