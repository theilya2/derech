import { useMemo, useState } from 'react';
import { Modal, Pressable, View } from 'react-native';

import { when as whenLabel } from '@/lib/format';
import { colors, radius } from '@/theme';
import { Button } from './Button';
import { Column } from './DateWheel';
import { T } from './T';

const DAYS_AHEAD = 30;
const MINUTES = [0, 15, 30, 45];
const HOURS = Array.from({ length: 24 }, (_, h) => h);
const pad = (n: number) => String(n).padStart(2, '0');
const DAY_NAMES = ['א׳', 'ב׳', 'ג׳', 'ד׳', 'ה׳', 'ו׳', 'ש׳'];

type Props = {
  /** null = now. */
  value: Date | null;
  onChange: (d: Date | null) => void;
  /** Earliest bookable time, in minutes from now (the server sets the rule). */
  minAheadMin: number;
};

/** "עכשיו" or a day and time from wheels, for booking ahead. */
export function WhenPicker({ value, onChange, minAheadMin }: Props) {
  const [open, setOpen] = useState(false);
  const earliest = () => {
    const d = new Date(Date.now() + minAheadMin * 60000);
    d.setMinutes(Math.ceil(d.getMinutes() / 15) * 15, 0, 0);
    return d;
  };

  const days = useMemo(() => Array.from({ length: DAYS_AHEAD + 1 }, (_, i) => {
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    d.setDate(d.getDate() + i);
    return d;
  }), []);
  const dayLabels = days.map((d, i) => (i === 0 ? 'היום' : i === 1 ? 'מחר' : `${DAY_NAMES[d.getDay()]} ${d.getDate()}.${d.getMonth() + 1}`));

  const [sel, setSel] = useState({ day: 0, hour: 0, min: 0 });
  function startEditing() {
    const base = value ?? earliest();
    const day = Math.max(0, days.findIndex((d) => d.toDateString() === base.toDateString()));
    setSel({ day, hour: base.getHours(), min: Math.max(0, MINUTES.indexOf(base.getMinutes())) });
    setOpen(true);
  }

  const picked = () => {
    const d = new Date(days[sel.day]);
    d.setHours(HOURS[sel.hour], MINUTES[sel.min], 0, 0);
    return d;
  };
  const tooSoon = picked().getTime() < earliest().getTime() - 60000;

  return (
    <>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', backgroundColor: 'rgba(255,255,255,0.04)', borderWidth: 1, borderColor: colors.line, borderRadius: 18, padding: 4 }}>
        <Pressable accessibilityRole="radio" accessibilityState={{ checked: !value }} onPress={() => onChange(null)}
          style={{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: !value ? colors.raised : 'transparent', borderWidth: 1, borderColor: !value ? 'rgba(93,212,242,0.35)' : 'transparent' }}>
          <T w={!value ? 'bold' : 'medium'} size={14} color={!value ? colors.text : colors.muted}>עכשיו</T>
        </Pressable>
        <Pressable accessibilityRole="radio" accessibilityState={{ checked: !!value }} onPress={startEditing}
          style={{ flex: 1, height: 40, borderRadius: 14, alignItems: 'center', justifyContent: 'center', backgroundColor: value ? colors.raised : 'transparent', borderWidth: 1, borderColor: value ? 'rgba(93,212,242,0.35)' : 'transparent' }}>
          <T w={value ? 'bold' : 'medium'} size={14} color={value ? colors.text : colors.muted}>{value ? whenLabel(value) : 'מראש: יום ושעה'}</T>
        </Pressable>
      </View>

      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <Pressable style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.6)' }} onPress={() => setOpen(false)} />
        <View style={{ backgroundColor: colors.card, borderTopWidth: 1, borderColor: colors.line, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 20, gap: 16 }}>
          <T w="black" size={22}>מתי לאסוף אותך?</T>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View pointerEvents="none" style={{ position: 'absolute', left: 0, right: 0, top: 88, height: 44, borderRadius: radius.s, backgroundColor: colors.raised }} />
            <Column flex={2} items={dayLabels} index={sel.day} onChange={(i) => setSel((s) => ({ ...s, day: i }))} />
            <Column items={HOURS.map(pad)} index={sel.hour} onChange={(i) => setSel((s) => ({ ...s, hour: i }))} />
            <Column items={MINUTES.map(pad)} index={sel.min} onChange={(i) => setSel((s) => ({ ...s, min: i }))} />
          </View>
          {tooSoon && (
            <T size={14} color={colors.danger}>
              הזמנה מראש אפשרית מ־{whenLabel(earliest())}. לנסיעה קרובה יותר בחרו "עכשיו".
            </T>
          )}
          <Button title="אישור" variant="primary" height={56} disabled={tooSoon} onPress={() => { onChange(picked()); setOpen(false); }} />
        </View>
      </Modal>
    </>
  );
}
