import { router } from 'expo-router';
import { useState } from 'react';
import * as ImagePicker from 'expo-image-picker';
import { Alert, Image, KeyboardAvoidingView, Platform, Pressable, ScrollView, TextInput, View, type KeyboardTypeOptions } from 'react-native';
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

type Side = 'front' | 'back';

async function takePhoto(fromCamera: boolean): Promise<string | null> {
  const perm = fromCamera ? await ImagePicker.requestCameraPermissionsAsync() : await ImagePicker.requestMediaLibraryPermissionsAsync();
  if (!perm.granted) {
    Alert.alert(fromCamera ? 'אין גישה למצלמה' : 'אין גישה לתמונות', 'אפשר לאשר גישה בהגדרות הטלפון.');
    return null;
  }
  const opts: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.6, allowsEditing: false };
  const res = fromCamera ? await ImagePicker.launchCameraAsync(opts) : await ImagePicker.launchImageLibraryAsync(opts);
  return res.canceled ? null : res.assets[0]?.uri ?? null;
}

function LicensePhoto({ side, uri, onPicked, error }: { side: Side; uri?: string; onPicked: (uri: string) => void; error?: string }) {
  const label = side === 'front' ? 'צד קדמי' : 'צד אחורי';
  const pick = () => Alert.alert(`רישיון נהיגה · ${label}`, undefined, [
    { text: 'צילום עכשיו', onPress: async () => { const u = await takePhoto(true); if (u) onPicked(u); } },
    { text: 'בחירה מהתמונות', onPress: async () => { const u = await takePhoto(false); if (u) onPicked(u); } },
    { text: 'ביטול', style: 'cancel' },
  ]);
  return (
    <View style={{ flex: 1, gap: 6 }}>
      <Pressable accessibilityRole="button" accessibilityLabel={`צילום רישיון נהיגה, ${label}`} onPress={pick}
        style={{ height: 120, borderRadius: radius.s, backgroundColor: colors.card, overflow: 'hidden', alignItems: 'center', justifyContent: 'center',
          borderWidth: 2, borderStyle: uri ? 'solid' : 'dashed', borderColor: uri ? colors.cyan : error ? colors.danger : colors.muted }}>
        {uri ? <Image source={{ uri }} style={{ width: '100%', height: '100%' }} resizeMode="cover" /> : (
          <>
            <T w="black" size={28} color={colors.pink}>+</T>
            <T w="medium" size={14} color={colors.text}>{label}</T>
          </>
        )}
      </Pressable>
      {uri && <T size={12} color={colors.muted} style={{ textAlign: 'center' }}>לחיצה להחלפה</T>}
      {error && <T size={13} color={colors.danger}>{error}</T>}
    </View>
  );
}

export default function Apply() {
  const [type, setType] = useState<'taxi' | 'private'>('taxi');
  const [values, setValues] = useState<Record<string, string>>({});
  const [photos, setPhotos] = useState<Partial<Record<Side, string>>>({});
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    setBusy(true);
    setError(null);
    setErrors({});
    try {
      await api.driverApply({ ...values, type, vehicle_year: Number(values.vehicle_year) || undefined }, photos);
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
    <SafeAreaView style={{ flex: 1 }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ padding: 20, gap: 14 }} keyboardShouldPersistTaps="handled">
          <T w="black" size={34}>הרשמה כנהג</T>

          <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, borderRadius: 20, padding: 4 }}>
            {(['taxi', 'private'] as const).map((t) => (
              <Pressable key={t} accessibilityRole="radio" accessibilityState={{ checked: type === t }} onPress={() => setType(t)}
                style={{ flex: 1, height: 44, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: type === t ? colors.raised : 'transparent', borderWidth: 1, borderColor: type === t ? 'rgba(93,212,242,0.35)' : 'transparent' }}>
                <T w="bold" size={15} color={type === t ? colors.text : colors.muted}>{t === 'taxi' ? 'מונית מורשית' : 'רכב פרטי'}</T>
              </Pressable>
            ))}
          </View>
          {type === 'private' && (
            <T size={14} color={colors.muted}>נהגים פרטיים יוכלו לקבל נסיעות רק אחרי שהחוק יאפשר זאת. אפשר להירשם כבר עכשיו.</T>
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
              {errors[f.key]?.[0] && <T size={13} color={colors.danger}>{errors[f.key][0]}</T>}
            </View>
          ) : (
            <View key={f.key} style={{ gap: 6 }}>
              <T w="medium" size={14} color={colors.muted}>{f.label}</T>
              <TextInput
                value={values[f.key] ?? ''}
                onChangeText={(v) => setValues((s) => ({ ...s, [f.key]: v }))}
                placeholder={f.placeholder}
                placeholderTextColor={colors.muted}
                keyboardType={f.keyboard}
                accessibilityLabel={f.label}
                style={{ height: 56, borderRadius: radius.s, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line, paddingHorizontal: 16, color: colors.text, fontFamily: fonts.medium, fontSize: 17, textAlign: 'right' }}
              />
              {errors[f.key]?.[0] && <T size={13} color={colors.danger}>{errors[f.key][0]}</T>}
            </View>
          ))}

          <View style={{ gap: 6 }}>
            <T w="medium" size={14} color={colors.muted}>צילום רישיון הנהיגה, משני הצדדים</T>
            <View style={{ flexDirection: 'row', gap: 10 }}>
              {(['front', 'back'] as const).map((side) => (
                <LicensePhoto key={side} side={side} uri={photos[side]} error={errors[`license_${side}`]?.[0]}
                  onPicked={(uri) => setPhotos((p) => ({ ...p, [side]: uri }))} />
              ))}
            </View>
          </View>

          {error && <T w="medium" color={colors.danger}>{error}</T>}
          <Button title="שליחה לאישור" variant="primary" onPress={submit} loading={busy} height={64} />
          <Button title="חזרה" variant="ghost" onPress={() => router.back()} height={48} />
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
