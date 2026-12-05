import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { justUpdated, versionLabel } from '@/lib/version';
import { colors, radius } from '@/theme';
import { T } from './T';

/** Current version at the bottom center of every screen, plus a short note after an update. */
export function VersionTag({ dark }: { dark: boolean }) {
  const insets = useSafeAreaInsets();
  const [updated, setUpdated] = useState(false);

  useEffect(() => {
    let t: ReturnType<typeof setTimeout> | undefined;
    justUpdated().then((yes) => {
      if (!yes) return;
      setUpdated(true);
      t = setTimeout(() => setUpdated(false), 5000);
    });
    return () => clearTimeout(t);
  }, []);

  const label = versionLabel();
  return (
    <>
      {updated && (
        <View pointerEvents="none" style={{ position: 'absolute', top: insets.top + 12, left: 16, right: 16, alignItems: 'center' }}>
          <View style={{ backgroundColor: colors.lime, borderRadius: radius.pill, paddingHorizontal: 18, paddingVertical: 10 }}>
            <T w="bold" size={15} color={colors.ink} style={{ textAlign: 'center' }}>האפליקציה עודכנה ✓ {label}</T>
          </View>
        </View>
      )}
      <View pointerEvents="none" style={{ position: 'absolute', bottom: Math.max(insets.bottom, 4), left: 0, right: 0, alignItems: 'center' }}>
        <T size={10} color={dark ? colors.nightMuted : colors.muted} style={{ textAlign: 'center', opacity: 0.7 }}>{label}</T>
      </View>
    </>
  );
}
