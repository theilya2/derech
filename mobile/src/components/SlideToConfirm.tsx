import { useRef, useState } from 'react';
import { ActivityIndicator, Animated, I18nManager, PanResponder, View, type LayoutChangeEvent } from 'react-native';

import { accent, colors, glow } from '@/theme';
import { T } from './T';

const KNOB = 48;
const PAD = 8;

/**
 * Slide the knob across to confirm. Prevents accidental orders.
 * In RTL the knob starts on the right and slides left.
 */
export function SlideToConfirm({ label, onConfirm, loading }: { label: string; onConfirm: () => void; loading?: boolean }) {
  const [width, setWidth] = useState(0);
  const x = useRef(new Animated.Value(0)).current;
  const max = Math.max(0, width - KNOB - PAD * 2);
  const dir = I18nManager.isRTL ? -1 : 1;
  const maxRef = useRef(max);
  maxRef.current = max;
  const confirmRef = useRef(onConfirm);
  confirmRef.current = onConfirm;

  const responder = useRef(
    PanResponder.create({
      onStartShouldSetPanResponder: () => true,
      onMoveShouldSetPanResponder: () => true,
      onPanResponderMove: (_, g) => x.setValue(Math.min(Math.max(0, g.dx * dir), maxRef.current)),
      onPanResponderRelease: (_, g) => {
        if (g.dx * dir > maxRef.current * 0.8) {
          Animated.timing(x, { toValue: maxRef.current, duration: 120, useNativeDriver: true }).start(() => {
            confirmRef.current();
            x.setValue(0);
          });
        } else {
          Animated.spring(x, { toValue: 0, useNativeDriver: true }).start();
        }
      },
    }),
  ).current;

  return (
    <View
      accessible
      accessibilityRole="button"
      accessibilityLabel={label}
      accessibilityActions={[{ name: 'activate' }]}
      onAccessibilityAction={() => onConfirm()}
      onLayout={(e: LayoutChangeEvent) => setWidth(e.nativeEvent.layout.width)}
      style={{ height: 64, borderRadius: 32, backgroundColor: 'rgba(255,255,255,0.04)', borderWidth: 1, borderColor: 'rgba(217,124,249,0.35)', justifyContent: 'center', padding: PAD - 1 }}
    >
      <T w="bold" size={17} color={colors.soft} style={{ position: 'absolute', alignSelf: 'center' }}>
        {loading ? '' : label}
      </T>
      <Animated.View
        {...responder.panHandlers}
        style={[{
          width: KNOB, height: KNOB, borderRadius: KNOB / 2, backgroundColor: colors.pink,
          alignItems: 'center', justifyContent: 'center',
          transform: [{ translateX: Animated.multiply(x, I18nManager.isRTL ? -1 : 1) }],
        }, accent, glow]}
      >
        {loading ? <ActivityIndicator color={colors.onAccent} /> : <T w="black" size={22} color={colors.onAccent}>{I18nManager.isRTL ? '‹' : '›'}</T>}
      </Animated.View>
    </View>
  );
}
