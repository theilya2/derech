export type LatLng = { lat: number; lng: number };
export type Place = LatLng & { address?: string | null };

export type RideStatus =
  | 'searching' | 'accepted' | 'arrived' | 'in_progress'
  | 'completed' | 'cancelled' | 'no_driver';

export type User = {
  id: number;
  name: string | null;
  phone: string | null;
  email: string | null;
  role: 'passenger' | 'driver' | 'admin';
  rating: number | null;
  is_driver: boolean;
};

export type DriverPublic = {
  id: number;
  name: string | null;
  phone: string | null;
  rating: number | null;
  type: 'taxi' | 'private';
  vehicle: { make: string | null; model: string | null; color: string | null; year: number | null; plate: string | null };
  location: (LatLng & { heading: number | null }) | null;
};

export type DriverProfile = DriverPublic & {
  status: 'pending' | 'approved' | 'rejected' | 'suspended';
  is_online: boolean;
  admin_note: string | null;
};

export type Ride = {
  id: number;
  status: RideStatus;
  pickup: Place;
  dropoff: Place;
  estimated_distance_m: number;
  estimated_duration_s: number;
  estimated_fare: number;
  final_fare: number | null;
  currency: string;
  payment_method: 'cash' | 'card';
  driver?: DriverPublic | null;
  passenger?: { name: string | null; phone: string | null; rating: number | null };
  cancelled_by: string | null;
};

export type Quote = { distance_m: number; duration_s: number; fare: number; currency: string };
