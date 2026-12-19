import * as SecureStore from 'expo-secure-store';

import { API_URL } from './config';
import type { Bid, BillingEntry, DriverBilling, DriverProfile, OpenRide, Place, Quote, Ride, User } from './types';

const TOKEN_KEY = 'derech.token';

let token: string | null = null;

export async function loadToken(): Promise<string | null> {
  token = await SecureStore.getItemAsync(TOKEN_KEY);
  return token;
}

export async function saveToken(value: string | null): Promise<void> {
  token = value;
  if (value) await SecureStore.setItemAsync(TOKEN_KEY, value);
  else await SecureStore.deleteItemAsync(TOKEN_KEY);
}

export function currentToken(): string | null {
  return token;
}

export class ApiError extends Error {
  constructor(message: string, public status: number, public errors: Record<string, string[]> = {}) {
    super(message);
  }
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const form = body instanceof FormData;
  const res = await fetch(`${API_URL}/api/v1${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      // FormData sets its own multipart boundary.
      ...(form ? {} : { 'Content-Type': 'application/json' }),
      'Accept-Language': 'he',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body === undefined ? undefined : form ? body : JSON.stringify(body),
  });

  const data = await res.json().catch(() => ({}));
  if (res.status === 429) throw new ApiError('יותר מדי ניסיונות. נסו שוב בעוד כמה דקות', 429);
  if (!res.ok) {
    const errors = (data?.errors ?? {}) as Record<string, string[]>;
    const first = Object.values(errors)[0]?.[0];
    throw new ApiError(first ?? data?.message ?? 'משהו השתבש. נסה שוב', res.status, errors);
  }
  return data as T;
}

type One<T> = { data: T };
type Maybe<T> = { data: T | null };

export const api = {
  register: (phone: string, name: string, password: string) =>
    request<{ token: string; user: User; is_new: boolean }>('POST', '/auth/register', { phone, name, password, device_name: 'mobile' }),
  login: (phone: string, password: string) =>
    request<{ token: string; user: User; is_new: boolean }>('POST', '/auth/login', { phone, password, device_name: 'mobile' }),
  changePassword: (current_password: string, password: string) => request('POST', '/me/password', { current_password, password }),
  me: () => request<One<User>>('GET', '/me'),
  updateMe: (data: Partial<Pick<User, 'name'>> & { fcm_token?: string }) => request<One<User>>('PATCH', '/me', data),
  logout: () => request('POST', '/auth/logout'),
  registerPushToken: (token: string, app: 'passenger' | 'driver') => request('POST', '/push-token', { token, app }),
  removePushToken: (token: string) => request('DELETE', '/push-token', { token }),

  // Passenger
  estimate: (pickup: Place, dropoff: Place) => request<Quote>('POST', '/rides/estimate', { pickup, dropoff }),
  requestRide: (pickup: Place, dropoff: Place, payment_method: 'cash' | 'bit' = 'cash', scheduled_at?: string | null, vehicle_type: 'taxi' | 'private' = 'taxi') =>
    request<One<Ride>>('POST', '/rides', { pickup, dropoff, payment_method, scheduled_at: scheduled_at ?? undefined, vehicle_type }),
  upcomingRides: () => request<{ data: Ride[] }>('GET', '/rides/upcoming'),
  rideBids: (id: number) => request<{ data: Bid[]; bidding_ends_at: string | null }>('GET', `/rides/${id}/bids`),
  chooseBid: (rideId: number, bidId: number) => request<One<Ride>>('POST', `/rides/${rideId}/bids/${bidId}/accept`),
  currentRide: () => request<Maybe<Ride>>('GET', '/rides/current'),
  ride: (id: number) => request<One<Ride>>('GET', `/rides/${id}`),
  cancelRide: (id: number, reason?: string) => request<One<Ride>>('POST', `/rides/${id}/cancel`, { reason }),
  rateRide: (id: number, stars: number, comment?: string) => request('POST', `/rides/${id}/rate`, { stars, comment }),

  // Driver
  /** Multipart: fields plus license_front / license_back photos (local file URIs). */
  driverApply: (data: Record<string, string | number | undefined>, photos: { front?: string; back?: string }) => {
    const body = new FormData();
    for (const [k, v] of Object.entries(data)) if (v !== undefined && v !== '') body.append(k, String(v));
    for (const side of ['front', 'back'] as const) {
      const uri = photos[side];
      // React Native's FormData takes { uri, name, type } for files.
      if (uri) body.append(`license_${side}`, { uri, name: `license-${side}.jpg`, type: 'image/jpeg' } as unknown as Blob);
    }
    return request<One<DriverProfile>>('POST', '/driver/apply', body);
  },
  driverMe: () => request<One<DriverProfile>>('GET', '/driver/me'),
  driverOnline: (online: boolean) => request<One<DriverProfile>>('POST', '/driver/online', { online }),
  driverLocation: (lat: number, lng: number, heading?: number | null) =>
    request<{ online?: boolean }>('POST', '/driver/location', { lat, lng, heading: heading == null || heading < 0 ? null : Math.round(heading) % 360 }),
  driverOpenRides: () => request<{ data: OpenRide[]; assigned_ride_id: number | null }>('GET', '/driver/open-rides'),
  driverBid: (rideId: number, amount: number) => request<One<{ id: number; amount: number }>>('POST', `/driver/rides/${rideId}/bid`, { amount }),
  driverScheduled: () => request<{ data: Ride[] }>('GET', '/driver/rides/scheduled'),
  driverPreferences: (ride_radius_km: number) => request<One<DriverProfile>>('POST', '/driver/preferences', { ride_radius_km }),
  driverOffer: () => request<Maybe<Ride> & { expires_at: string | null }>('GET', '/driver/offer'),
  driverAccept: (id: number) => request<One<Ride>>('POST', `/driver/rides/${id}/accept`),
  driverDecline: (id: number) => request('POST', `/driver/rides/${id}/decline`),
  driverCurrent: () => request<Maybe<Ride>>('GET', '/driver/rides/current'),
  driverAdvance: (id: number, status: 'arrived' | 'in_progress' | 'completed') =>
    request<One<Ride>>('POST', `/driver/rides/${id}/status`, { status }),
  driverCancel: (id: number, reason?: string) => request<One<Ride>>('POST', `/driver/rides/${id}/cancel`, { reason }),
  driverRate: (id: number, stars: number) => request('POST', `/driver/rides/${id}/rate`, { stars }),
  driverBilling: () => request<One<DriverBilling & { entries: BillingEntry[] }>>('GET', '/driver/billing'),
  driverEarnings: () => request<{ today: number; today_rides: number; week: number; week_rides: number }>('GET', '/driver/earnings'),
};
