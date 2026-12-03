import { Redirect } from 'expo-router';

import { useAuth } from '@/lib/auth';
import { APP_VARIANT } from '@/lib/config';

export default function Index() {
  const { user } = useAuth();
  if (!user) return <Redirect href="/login" />;
  return <Redirect href={APP_VARIANT === 'driver' ? '/driver' : '/home'} />;
}
