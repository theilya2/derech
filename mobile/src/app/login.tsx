import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { APP_VARIANT } from '@/lib/config';
import { colors, fonts, radius } from '@/theme';

const MIN_PASSWORD = 8;

export default function Login() {
  const { signIn } = useAuth();
  const dark = APP_VARIANT === 'driver';
  const fg = dark ? '#FFFFFF' : colors.ink;
  const muted = dark ? colors.nightMuted : colors.muted;
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [forgot, setForgot] = useState(false);

  const input = {
    height: 64, borderRadius: radius.m, backgroundColor: dark ? colors.nightCard : colors.card,
    paddingHorizontal: 20, fontFamily: fonts.bold, fontSize: 22, color: fg, textAlign: 'right' as const,
  };

  const registering = mode === 'register';
  const ready = phone.length >= 9 && password.length >= (registering ? MIN_PASSWORD : 1) && (!registering || name.trim().length > 0);

  async function submit() {
    setBusy(true);
    setError(null);
    try {
      const res = registering ? await api.register(phone, name.trim(), password) : await api.login(phone, password);
      await signIn(res.token, res.user);
      router.replace('/');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  function switchMode() {
    setMode(registering ? 'login' : 'register');
    setError(null);
    setForgot(false);
  }

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
        <ScrollView contentContainerStyle={{ flexGrow: 1, padding: 20, gap: 16 }} keyboardShouldPersistTaps="handled">
          <View style={{ marginTop: 40, gap: 6 }}>
            <T w="medium" size={16} color={muted}>{dark ? 'דרך לנהגים' : 'דרך'}</T>
            <T w="black" size={40} color={fg} style={{ lineHeight: 44 }}>{registering ? 'נעים להכיר' : 'כניסה'}</T>
          </View>

          {registering && (
            <TextInput
              value={name}
              onChangeText={setName}
              placeholder="השם שלך"
              placeholderTextColor={muted}
              autoComplete="name"
              accessibilityLabel="שם"
              style={[input, { fontSize: 18, fontFamily: fonts.medium }]}
            />
          )}
          <TextInput
            value={phone}
            onChangeText={setPhone}
            placeholder="050-1234567"
            placeholderTextColor={muted}
            keyboardType="phone-pad"
            autoComplete="tel"
            accessibilityLabel="מספר טלפון"
            style={input}
          />
          <TextInput
            value={password}
            onChangeText={setPassword}
            placeholder={registering ? `בחרו סיסמה (לפחות ${MIN_PASSWORD} תווים)` : 'סיסמה'}
            placeholderTextColor={muted}
            secureTextEntry
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete={registering ? 'new-password' : 'current-password'}
            textContentType={registering ? 'newPassword' : 'password'}
            accessibilityLabel="סיסמה"
            style={[input, { fontSize: 18 }]}
          />

          {error && <T w="medium" color={colors.danger}>{error}</T>}
          {forgot && (
            <T size={15} color={muted}>
              שכחתם את הסיסמה? פנו לשירות של דרך ונאפס לכם אותה. אחרי הכניסה אפשר לבחור סיסמה חדשה.
            </T>
          )}

          <View style={{ marginTop: 'auto', gap: 10 }}>
            <Button title={registering ? 'הרשמה' : 'התחבר'} variant="lime" onPress={submit} loading={busy} disabled={!ready} height={64} />
            <Button
              title={registering ? 'כבר רשומים? כניסה' : 'פעם ראשונה? הרשמה'}
              variant={dark ? 'nightGhost' : 'ghost'}
              onPress={switchMode}
              height={48}
            />
            {!registering && !forgot && (
              <Button title="שכחתי סיסמה" variant={dark ? 'nightGhost' : 'ghost'} onPress={() => setForgot(true)} height={44} />
            )}
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
