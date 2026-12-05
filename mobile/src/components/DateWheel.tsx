import { useEffect, useMemo, useRef, useState, type ComponentRef } from 'react';
import { Modal, Pressable, ScrollView, View, type NativeScrollEvent, type NativeSyntheticEvent } from 'react-native';

import { colors, radius } from '@/theme';
import { Button } from './Button';
import { T } from './T';

const ITEM = 44;
const VISIBLE = 5;
const MONTHS = ['ינואר', 'פברואר', 'מרץ', 'אפריל', 'מאי', 'יוני', 'יולי', 'אוגוסט', 'ספטמבר', 'אוקטובר', 'נובמבר', 'דצמבר'];

const pad = (n: number) => String(n).padStart(2, '0');
const daysIn = (y: number, m: number) => new Date(y, m, 0).getDate();

/** "YYYY-MM-DD" -> "DD/MM/YYYY" for display. */
export function showDate(v?: string) {
  const m = v?.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  return m ? `${m[3]}/${m[2]}/${m[1]}` : '';
}

export function Column({ items, index, onChange, light, flex = 1 }: { items: string[]; index: number; onChange: (i: number) => void; light?: boolean; flex?: number }) {
  const ref = useRef<ComponentRef<typeof ScrollView>>(null);
  useEffect(() => {
    ref.current?.scrollTo({ y: index * ITEM, animated: false });
  }, [index, items.length]);

  const settle = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    const i = Math.max(0, Math.min(items.length - 1, Math.round(e.nativeEvent.contentOffset.y / ITEM)));
    if (i !== index) onChange(i);
  };

  return (
    <View style={{ flex, height: ITEM * VISIBLE }}>
      <ScrollView
        ref={ref}
        showsVerticalScrollIndicator={false}
        snapToInterval={ITEM}
        decelerationRate="fast"
        nestedScrollEnabled
        onMomentumScrollEnd={settle}
        onScrollEndDrag={(e) => { if (!e.nativeEvent.velocity?.y) settle(e); }}
        contentContainerStyle={{ paddingVertical: ITEM * ((VISIBLE - 1) / 2) }}
      >
        {items.map((label, i) => (
          <Pressable key={label + i} onPress={() => onChange(i)} style={{ height: ITEM, alignItems: 'center', justifyContent: 'center' }}>
            <T w={i === index ? 'bold' : 'regular'} size={i === index ? 20 : 17} color={i === index ? (light ? colors.ink : '#FFFFFF') : (light ? colors.muted : colors.nightMuted)} style={{ textAlign: 'center' }}>{label}</T>
          </Pressable>
        ))}
      </ScrollView>
    </View>
  );
}

type Props = {
  label: string;
  value?: string; // YYYY-MM-DD, or YYYY when yearOnly
  onChange: (v: string) => void;
  /** Years offered, oldest first. */
  fromYear: number;
  toYear: number;
  /** Pick only a year (e.g. the car's model year). */
  yearOnly?: boolean;
  /** Where the wheels start when empty, in years from today (e.g. -1 for a past date). */
  initialYearsFromNow?: number;
};

/** A date field that opens day / month / year wheels instead of typing. */
export function DateWheel({ label, value, onChange, fromYear, toYear, yearOnly, initialYearsFromNow = 0 }: Props) {
  const [open, setOpen] = useState(false);
  const years = useMemo(() => Array.from({ length: toYear - fromYear + 1 }, (_, i) => fromYear + i), [fromYear, toYear]);

  const initial = () => {
    const m = value?.match(/^(\d{4})(?:-(\d{2})-(\d{2}))?$/);
    if (m) return { y: +m[1], m: m[2] ? +m[2] : 1, d: m[3] ? +m[3] : 1 };
    const now = new Date();
    const y = Math.min(Math.max(now.getFullYear() + initialYearsFromNow, fromYear), toYear);
    return { y, m: now.getMonth() + 1, d: now.getDate() };
  };
  const [sel, setSel] = useState(initial);

  const maxDay = daysIn(sel.y, sel.m);
  const day = Math.min(sel.d, maxDay);
  const days = Array.from({ length: maxDay }, (_, i) => String(i + 1));

  return (
    <View style={{ gap: 6 }}>
      <T w="medium" size={14} color={colors.nightMuted}>{label}</T>
      <Pressable
        accessibilityRole="button"
        accessibilityLabel={label}
        onPress={() => { setSel(initial()); setOpen(true); }}
        style={{ height: 56, borderRadius: radius.s, backgroundColor: colors.nightCard, paddingHorizontal: 16, justifyContent: 'center' }}
      >
        <T w="medium" size={17} color={value ? '#FFFFFF' : colors.nightLine}>
          {value ? (yearOnly ? value : showDate(value)) : yearOnly ? 'בחירת שנה' : 'בחירת תאריך'}
        </T>
      </Pressable>

      <Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
        <Pressable style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.5)' }} onPress={() => setOpen(false)} />
        <View style={{ backgroundColor: colors.night, borderTopLeftRadius: radius.l, borderTopRightRadius: radius.l, padding: 20, gap: 16 }}>
          <T w="black" size={22} color="#FFFFFF">{label}</T>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View pointerEvents="none" style={{ position: 'absolute', left: 0, right: 0, top: ITEM * ((VISIBLE - 1) / 2), height: ITEM, borderRadius: radius.s, backgroundColor: colors.nightCard }} />
            {!yearOnly && <Column items={days} index={day - 1} onChange={(i) => setSel((s) => ({ ...s, d: i + 1 }))} />}
            {!yearOnly && <Column items={MONTHS} index={sel.m - 1} onChange={(i) => setSel((s) => ({ ...s, m: i + 1 }))} />}
            <Column items={years.map(String)} index={years.indexOf(sel.y)} onChange={(i) => setSel((s) => ({ ...s, y: years[i] }))} />
          </View>
          <Button
            title="אישור"
            variant="lime"
            height={56}
            onPress={() => { onChange(yearOnly ? String(sel.y) : `${sel.y}-${pad(sel.m)}-${pad(day)}`); setOpen(false); }}
          />
        </View>
      </Modal>
    </View>
  );
}
