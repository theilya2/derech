import { router } from 'expo-router';
import { useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { APP_VARIANT } from '@/lib/config';
import { colors, fonts, radius } from '@/theme';

export default function Login() {
  const { signIn } = useAuth();
  const dark = APP_VARIANT === 'driver';
  const fg = dark ? '#FFFFFF' : colors.ink;
  const [step, setStep] = useState<'phone' | 'code'>('phone');
  const [method, setMethod] = useState<'phone' | 'email'>('phone');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const to = method === 'email' ? { email: email.trim() } : { phone };
  const ready = method === 'email' ? /^\S+@\S+\.\S+$/.test(email.trim()) : phone.length >= 9;
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const input = {
    height: 64, borderRadius: radius.m, backgroundColor: dark ? colors.nightCard : colors.card,
    paddingHorizontal: 20, fontFamily: fonts.bold, fontSize: 22, color: fg, textAlign: 'right' as const,
  };

  async function sendCode() {
    setBusy(true);
    setError(null);
    try {
      await api.requestCode(to);
      setStep('code');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  async function verify() {
    setBusy(true);
    setError(null);
    try {
      const res = await api.verifyCode(to, code, name || undefined);
      await signIn(res.token, res.user);
      router.replace('/');
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת');
    } finally {
      setBusy(false);
    }
  }

  return (
    <SafeAreaView style={{ flex: 1 }}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, padding: 20, gap: 16 }}>
        <View style={{ marginTop: 40, gap: 6 }}>
          <T w="medium" size={16} color={dark ? colors.nightMuted : colors.muted}>{dark ? 'דרך לנהגים' : 'דרך'}</T>
          <T w="black" size={40} color={fg} style={{ lineHeight: 44 }}>{step === 'code' ? 'הקוד ששלחנו' : method === 'email' ? 'מה המייל שלך?' : 'מה המספר שלך?'}</T>
          {step === 'code' && (
            <T size={15} color={dark ? colors.nightMuted : colors.muted}>
              {method === 'email' ? `שלחנו קוד למייל ${email.trim()}. אם הוא לא מופיע, בדקו גם בספאם.` : `שלחנו קוד ל־${phone}`}
            </T>
          )}
        </View>

        {step === 'phone' && (
          <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', backgroundColor: dark ? colors.nightCard : colors.card, borderRadius: 20, padding: 4 }}>
            {(['phone', 'email'] as const).map((m) => (
              <Pressable key={m} accessibilityRole="radio" accessibilityState={{ checked: method === m }} onPress={() => { setMethod(m); setError(null); }}
                style={{ flex: 1, height: 44, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: method === m ? colors.lime : 'transparent' }}>
                <T w="bold" size={15} color={method === m ? colors.ink : fg}>{m === 'phone' ? 'קוד ב־SMS' : 'קוד במייל'}</T>
              </Pressable>
            ))}
          </View>
        )}

        {step === 'phone' && method === 'email' ? (
          <TextInput
            value={email}
            onChangeText={setEmail}
            placeholder="name@gmail.com"
            placeholderTextColor={dark ? colors.nightMuted : colors.muted}
            keyboardType="email-address"
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete="email"
            accessibilityLabel="כתובת מייל"
            style={[input, { fontSize: 18, textAlign: 'left' }]}
          />
        ) : step === 'phone' ? (
          <TextInput
            value={phone}
            onChangeText={setPhone}
            placeholder="050-1234567"
            placeholderTextColor={dark ? colors.nightMuted : colors.muted}
            keyboardType="phone-pad"
            autoComplete="tel"
            accessibilityLabel="מספר טלפון"
            style={input}
          />
        ) : (
          <>
            <TextInput
              value={code}
              onChangeText={setCode}
              placeholder="000000"
              placeholderTextColor={dark ? colors.nightMuted : colors.muted}
              keyboardType="number-pad"
              autoComplete="sms-otp"
              textContentType="oneTimeCode"
              maxLength={6}
              accessibilityLabel="קוד אימות"
              style={[input, { letterSpacing: 8, textAlign: 'center' }]}
            />
            <TextInput
              value={name}
              onChangeText={setName}
              placeholder="איך לקרוא לך? (לא חובה)"
              placeholderTextColor={dark ? colors.nightMuted : colors.muted}
              accessibilityLabel="שם"
              style={[input, { fontSize: 18, fontFamily: fonts.medium }]}
            />
          </>
        )}

        {error && <T w="medium" color={colors.danger}>{error}</T>}

        <View style={{ marginTop: 'auto', gap: 10 }}>
          {step === 'phone' ? (
            <Button title="שלחו לי קוד" variant="lime" onPress={sendCode} loading={busy} disabled={!ready} height={64} />
          ) : (
            <>
              <Button title="כניסה" variant="lime" onPress={verify} loading={busy} disabled={code.length < 4} height={64} />
              <Button title={method === 'email' ? 'שינוי מייל' : 'שינוי מספר'} variant={dark ? 'nightGhost' : 'ghost'} onPress={() => setStep('phone')} height={48} />
            </>
          )}
        </View>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
