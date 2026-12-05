import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, ScrollView, TextInput, View, type KeyboardTypeOptions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { DateWheel } from '@/components/DateWheel';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { colors, fonts, radius } from '@/theme';

type Field = {
  key: string; label: string; placeholder?: string; keyboard?: KeyboardTypeOptions; taxiOnly?: boolean;
  /** Picked from wheels instead of typed: years offered relative to this year. */
  date?: { from: number; to: number; yearOnly?: boolean; initialYearsFromNow?: number };
};

const FIELDS: Field[] = [
  { key: 'name', label: 'שם מלא' },
  { key: 'id_number', label: 'תעודת זהות', keyboard: 'number-pad' },
  { key: 'license_number', label: 'מספר רישיון נהיגה', keyboard: 'number-pad' },
  { key: 'license_issued_at', label: 'תאריך הוצאת רישיון', date: { from: -70, to: 0, initialYearsFromNow: -1 } },
  { key: 'taxi_license_number', label: 'מספר רישיון מונית', keyboard: 'number-pad', taxiOnly: true },
  { key: 'vehicle_make', label: 'יצרן הרכב', placeholder: 'סקודה' },
  { key: 'vehicle_model', label: 'דגם', placeholder: 'אוקטביה' },
  { key: 'vehicle_color', label: 'צבע', placeholder: 'לבן' },
  { key: 'vehicle_year', label: 'שנת ייצור', date: { from: -36, to: 1, yearOnly: true } },
  { key: 'plate_number', label: 'מספר רכב', placeholder: '12-345-67' },
  { key: 'insurance_expires_at', label: 'הביטוח בתוקף עד', date: { from: 0, to: 3, initialYearsFromNow: 1 } },
];

const THIS_YEAR = new Date().getFullYear();

export default function Apply() {
  const [type, setType] = useState<'taxi' | 'private'>('taxi');
  const [values, setValues] = useState<Record<string, string>>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    setBusy(true);
    setError(null);
    setErrors({});
    try {
      await api.driverApply({ ...values, type, vehicle_year: Number(values.vehicle_year) || undefined });
      router.replace('/driver');
    } catch (e) {
      if (e instanceof ApiError) {
        setErrors(e.errors);
        setError(e.message);
      } else setError('אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.night }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }} keyboardShouldPersistTaps="handled">
          <T w="black" size={32} color="#FFFFFF">הרשמה כנהג</T>

          <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', backgroundColor: colors.nightCard, borderRadius: 20, padding: 4 }}>
            {(['taxi', 'private'] as const).map((t) => (
              <Pressable key={t} accessibilityRole="radio" accessibilityState={{ checked: type === t }} onPress={() => setType(t)}
                style={{ flex: 1, height: 44, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: type === t ? colors.lime : 'transparent' }}>
                <T w="bold" size={15} color={type === t ? colors.ink : '#FFFFFF'}>{t === 'taxi' ? 'מונית מורשית' : 'רכב פרטי'}</T>
              </Pressable>
            ))}
          </View>
          {type === 'private' && (
            <T size={14} color={colors.nightMuted}>נהגים פרטיים יוכלו לקבל נסיעות רק אחרי שהחוק יאפשר זאת. אפשר להירשם כבר עכשיו.</T>
          )}

          {FIELDS.filter((f) => !f.taxiOnly || type === 'taxi').map((f) => f.date ? (
            <View key={f.key} style={{ gap: 6 }}>
              <DateWheel
                label={f.label}
                value={values[f.key]}
                onChange={(v) => setValues((s) => ({ ...s, [f.key]: v }))}
                fromYear={THIS_YEAR + f.date.from}
                toYear={THIS_YEAR + f.date.to}
                yearOnly={f.date.yearOnly}
                initialYearsFromNow={f.date.initialYearsFromNow}
              />
              {errors[f.key]?.[0] && <T size={13} color="#FF8A80">{errors[f.key][0]}</T>}
            </View>
          ) : (
            <View key={f.key} style={{ gap: 6 }}>
              <T w="medium" size={14} color={colors.nightMuted}>{f.label}</T>
              <TextInput
                value={values[f.key] ?? ''}
                onChangeText={(v) => setValues((s) => ({ ...s, [f.key]: v }))}
                placeholder={f.placeholder}
                placeholderTextColor={colors.nightLine}
                keyboardType={f.keyboard}
                accessibilityLabel={f.label}
                style={{ height: 56, borderRadius: radius.s, backgroundColor: colors.nightCard, paddingHorizontal: 16, color: '#FFFFFF', fontFamily: fonts.medium, fontSize: 17, textAlign: 'right' }}
              />
              {errors[f.key]?.[0] && <T size={13} color="#FF8A80">{errors[f.key][0]}</T>}
            </View>
          ))}

          {error && <T w="medium" color="#FF8A80">{error}</T>}
          <Button title="שליחה לאישור" variant="lime" onPress={submit} loading={busy} height={64} />
          <Button title="חזרה" variant="nightGhost" onPress={() => router.back()} height={48} />
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
