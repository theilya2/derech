import { ActivityIndicator, Pressable, type PressableProps, type StyleProp, type ViewStyle } from 'react-native';

import { colors, radius } from '@/theme';
import { T } from './T';

type Variant = 'primary' | 'lime' | 'ghost' | 'danger' | 'nightGhost';

const styles: Record<Variant, { bg: string; fg: string; border?: string }> = {
  primary: { bg: colors.ink, fg: '#FFFFFF' },
  lime: { bg: colors.lime, fg: colors.ink },
  ghost: { bg: 'transparent', fg: colors.ink, border: colors.line },
  danger: { bg: 'transparent', fg: colors.danger, border: colors.line },
  nightGhost: { bg: 'transparent', fg: '#FFFFFF', border: colors.nightLine },
};

export function Button({
  title, variant = 'primary', loading, height = 56, style, disabled, ...rest
}: PressableProps & { title: string; variant?: Variant; loading?: boolean; height?: number; style?: StyleProp<ViewStyle> }) {
  const s = styles[variant];
  return (
    <Pressable
      accessibilityRole="button"
      disabled={disabled || loading}
      style={({ pressed }) => [{
        height,
        borderRadius: radius.pill,
        backgroundColor: s.bg,
        borderWidth: s.border ? 1 : 0,
        borderColor: s.border,
        alignItems: 'center',
        justifyContent: 'center',
        paddingHorizontal: 20,
        opacity: disabled ? 0.45 : pressed ? 0.85 : 1,
      }, style]}
      {...rest}
    >
      {loading ? <ActivityIndicator color={s.fg} /> : <T w="bold" size={height >= 56 ? 18 : 15} color={s.fg}>{title}</T>}
    </Pressable>
  );
}
