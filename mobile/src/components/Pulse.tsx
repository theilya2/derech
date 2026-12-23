import { useEffect, useRef } from 'react';
import { AccessibilityInfo, Animated, View } from 'react-native';

import { accent, colors, glow } from '@/theme';
import { T } from './T';

/** A glowing dot with rings that spread out, for "waiting for rides". */
export function Pulse({ glyph }: { glyph: string }) {
  const a = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    let loop: Animated.CompositeAnimation | null = null;
    AccessibilityInfo.isReduceMotionEnabled().then((reduce) => {
      if (reduce) return;
      loop = Animated.loop(Animated.timing(a, { toValue: 1, duration: 2400, useNativeDriver: true }));
      loop.start();
    }).catch(() => null);
    return () => loop?.stop();
  }, [a]);
  const ring = (offset: number, color: string) => {
    const t = Animated.modulo(Animated.add(a, offset), 1);
    return (
      <Animated.View style={{ position: 'absolute', width: 60, height: 60, borderRadius: 30, borderWidth: 2, borderColor: color,
        opacity: t.interpolate({ inputRange: [0, 1], outputRange: [0.9, 0] }),
        transform: [{ scale: t.interpolate({ inputRange: [0, 1], outputRange: [0.6, 2.2] }) }] }} />
    );
  };
  return (
    <View style={{ width: 130, height: 130, alignItems: 'center', justifyContent: 'center' }}>
      {ring(0, colors.cyan)}
      {ring(0.5, colors.pink)}
      <View style={[{ width: 56, height: 56, borderRadius: 28, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.pink }, accent, glow]}>
        <T w="black" size={22} color={colors.onAccent}>{glyph}</T>
      </View>
    </View>
  );
}
