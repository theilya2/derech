import { ActivityIndicator, Pressable, type PressableProps, type StyleProp, type ViewStyle } from 'react-native';

import { accent, colors, glow, radius } from '@/theme';
import { T } from './T';

type Variant = 'primary' | 'ghost' | 'danger';

const styles: Record<Variant, { fg: string; border?: string }> = {
  primary: { fg: colors.onAccent },
  ghost: { fg: colors.text, border: colors.lineStrong },
  danger: { fg: colors.danger, border: colors.dangerLine },
};

export function Button({
  title, variant = 'primary', loading, height = 56, style, disabled, ...rest
}: PressableProps & { title: string; variant?: Variant; loading?: boolean; height?: number; style?: StyleProp<ViewStyle> }) {
  const s = styles[variant];
  const primary = variant === 'primary';
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled || loading}
      style={({ pressed }) => [{
        height,
        borderRadius: radius.pill,
        backgroundColor: primary ? colors.pink : 'transparent',
        borderWidth: s.border ? 1 : 0,
        borderColor: s.border,
        alignItems: 'center',
        justifyContent: 'center',
        paddingHorizontal: 20,
        opacity: disabled ? 0.4 : pressed ? 0.85 : 1,
        transform: [{ scale: pressed ? 0.98 : 1 }],
      }, primary && accent, primary && !disabled && glow, style]}
      {...rest}
    >
      {loading ? <ActivityIndicator color={s.fg} /> : <T w={primary ? 'heavy' : 'bold'} size={height >= 80 ? 24 : height >= 56 ? 18 : 15} color={s.fg}>{title}</T>}
    </Pressable>
  );
}
