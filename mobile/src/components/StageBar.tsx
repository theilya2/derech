import { View } from 'react-native';

import type { RideStatus } from '@/lib/types';
import { colors } from '@/theme';
import { T } from './T';

const STAGES: { key: RideStatus[]; label: string }[] = [
  { key: ['searching'], label: 'הוזמן' },
  { key: ['accepted'], label: 'בדרך אליך' },
  { key: ['arrived'], label: 'הגיע' },
  { key: ['in_progress'], label: 'בנסיעה' },
];

/** The ride's progress as four segments. */
export function StageBar({ status }: { status: RideStatus }) {
  const current = Math.max(0, STAGES.findIndex((s) => s.key.includes(status)));
  return (
    <View accessibilityLabel={`שלב: ${STAGES[current].label}`} style={{ flexDirection: 'row', gap: 6 }}>
      {STAGES.map((s, i) => (
        <View key={s.label} style={{ flex: 1, gap: 6 }}>
          <View style={{ height: 6, borderRadius: 3, backgroundColor: i <= current ? colors.lime : 'rgba(255,255,255,0.25)' }} />
          <T size={12} w={i === current ? 'bold' : 'regular'} color={i === current ? '#FFFFFF' : colors.indigoSoft}>{s.label}</T>
        </View>
      ))}
    </View>
  );
}
