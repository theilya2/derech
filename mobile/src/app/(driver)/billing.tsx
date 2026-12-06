import { router, useFocusEffect } from 'expo-router';
import { useCallback, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Button } from '@/components/Button';
import { T } from '@/components/T';
import { api, ApiError } from '@/lib/api';
import { shekels } from '@/lib/format';
import type { BillingEntry, DriverBilling } from '@/lib/types';
import { colors, radius } from '@/theme';

/** The driver's account with Derech: what they owe, how to pay, and every charge and payment. */
export default function DriverBillingScreen() {
  const [data, setData] = useState<(DriverBilling & { entries: BillingEntry[] }) | null>(null);
  const [error, setError] = useState<string | null>(null);

  useFocusEffect(useCallback(() => {
    api.driverBilling()
      .then((r) => setData(r.data))
      .catch((e) => setError(e instanceof ApiError ? e.message : 'אין חיבור לשרת'));
  }, []));

  const owes = (data?.balance ?? 0) > 0;
  const date = (iso: string) => {
    const d = new Date(iso);
    return `${d.getDate()}.${d.getMonth() + 1}.${d.getFullYear()}`;
  };

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.night }}>
      <ScrollView contentContainerStyle={{ padding: 20, gap: 14, paddingBottom: 40 }}>
        <T w="black" size={30} color="#FFFFFF" style={{ marginTop: 12 }}>החשבון שלי מול דרך</T>
        {error && <T w="medium" color="#FF8A80">{error}</T>}

        {data && (
          <>
            <View style={{ backgroundColor: owes ? '#3A1F1F' : colors.nightCard, borderRadius: radius.l, padding: 18, gap: 4 }}>
              <T size={14} color={colors.nightMuted}>{owes ? 'לתשלום' : data.balance < 0 ? 'זיכוי לזכותך' : 'אין חוב'}</T>
              <T w="black" size={40} color={owes ? '#FF8A80' : colors.lime}>{shekels(Math.abs(data.balance))}</T>
              {data.blocked && (
                <T w="bold" size={14} color="#FF8A80">עברת את תקרת החוב ({shekels(data.debt_limit)}). אחרי התשלום תוכל להתחבר שוב.</T>
              )}
            </View>

            <View style={{ backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 14, gap: 6 }}>
              <T w="bold" size={16} color="#FFFFFF">מה משלמים</T>
              {data.subscription > 0 && <T size={14} color="#FFFFFF">מנוי חודשי: {shekels(data.subscription)}, נרשם ב־1 לכל חודש</T>}
              {data.commission_percent > 0 && <T size={14} color="#FFFFFF">עמלה: {data.commission_percent}% ממחיר כל נסיעה שהסתיימה</T>}
              {data.subscription === 0 && data.commission_percent === 0 && <T size={14} color="#FFFFFF">כרגע אין חיובים.</T>}
              {data.pay_instructions !== '' && (
                <>
                  <T w="bold" size={16} color="#FFFFFF" style={{ marginTop: 8 }}>איך משלמים</T>
                  <T size={14} color="#FFFFFF">{data.pay_instructions}</T>
                </>
              )}
            </View>

            <T w="bold" size={16} color="#FFFFFF" style={{ marginTop: 4 }}>פירוט</T>
            {data.entries.length === 0 ? (
              <T size={14} color={colors.nightMuted}>עוד אין חיובים או תשלומים.</T>
            ) : data.entries.map((e) => (
              <View key={e.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: colors.nightCard, borderRadius: radius.m, padding: 12 }}>
                <View style={{ flex: 1, gap: 2 }}>
                  <T w="bold" size={15} color="#FFFFFF">{e.label}</T>
                  <T size={12} color={colors.nightMuted}>{date(e.created_at)}{e.note ? ` · ${e.note}` : ''}</T>
                </View>
                <T w="black" size={17} color={e.amount < 0 ? colors.lime : '#FFFFFF'}>
                  {e.amount < 0 ? '−' : '+'}{shekels(Math.abs(e.amount))}
                </T>
              </View>
            ))}
          </>
        )}

        <Button title="חזרה" variant="nightGhost" height={52} onPress={() => router.back()} style={{ marginTop: 8 }} />
      </ScrollView>
    </SafeAreaView>
  );
}
