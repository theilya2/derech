import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { APP_VARIANT } from '@/lib/config';
import { colors, fonts, radius } from '@/theme';

const MIN_PASSWORD = 8;

/** Change password (also how a user replaces a password the admin reset for them). */
export default function ChangePassword() {
  const dark = APP_VARIANT === 'driver';
  const fg = dark ? '#FFFFFF' : colors.ink;
  const muted = dark ? colors.nightMuted : colors.muted;
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);

  const input = {
    height: 64, borderRadius: radius.m, backgroundColor: dark ? colors.nightCard : colors.card,
    paddingHorizontal: 20, fontFamily: fonts.bold, fontSize: 18, color: fg, textAlign: 'right' as const,
  };

  async function save() {
    setBusy(true);
    setError(null);
    try {
      await api.changePassword(current, next);
      setDone(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ flexGrow: 1, padding: 20, gap: 16 }} keyboardShouldPersistTaps="handled">
          <T w="black" size={36} color={fg} style={{ marginTop: 40, lineHeight: 42 }}>שינוי סיסמה</T>

          {done ? (
            <T size={17} color={fg}>הסיסמה הוחלפה. מכשירים אחרים שהיו מחוברים לחשבון נותקו.</T>
          ) : (
            <>
              <TextInput value={current} onChangeText={setCurrent} placeholder="הסיסמה הנוכחית" placeholderTextColor={muted}
                secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="current-password" accessibilityLabel="הסיסמה הנוכחית" style={input} />
              <TextInput value={next} onChangeText={setNext} placeholder={`סיסמה חדשה (לפחות ${MIN_PASSWORD} תווים)`} placeholderTextColor={muted}
                secureTextEntry autoCapitalize="none" autoCorrect={false} autoComplete="new-password" accessibilityLabel="סיסמה חדשה" style={input} />
              {error && <T w="medium" color={colors.danger}>{error}</T>}
            </>
          )}

          <View style={{ marginTop: 'auto', gap: 10 }}>
            {!done && (
              <Button title="שמירה" variant="lime" onPress={save} loading={busy} disabled={!current || next.length < MIN_PASSWORD} height={64} />
            )}
            <Button title="חזרה" variant={dark ? 'nightGhost' : 'ghost'} onPress={() => router.back()} height={48} />
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
