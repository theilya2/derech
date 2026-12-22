export type PaymentMethod = 'cash' | 'bit' | 'card';

export type LatLng = { lat: number; lng: number };
export type Place = LatLng & { address?: string | null };

export type RideStatus =
  | 'searching' | 'scheduled' | 'accepted' | 'arrived' | 'in_progress'
  | 'completed' | 'cancelled' | 'no_driver';

export type User = {
  id: number;
  name: string | null;
  phone: string;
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
  /** Permanent number for contacting us; null for licensed taxis. */
  driver_number?: string | null;
  is_online: boolean;
  admin_note: string | null;
  has_license_photos?: boolean;
  /** Rides now within this many km; 0 = all rides. */
  ride_radius_km: number;
  ride_radius_is_default: boolean;
  warnings_count: number;
  billing?: DriverBilling;
};

/** The driver's account with the platform (subscription + commission), agorot. */
export type DriverBilling = {
  enabled: boolean;
  /** What the driver owes; negative = credit. */
  balance: number;
  subscription: number;
  commission_percent: number;
  debt_limit: number;
  /** Over the debt limit: can't go online or offer prices. */
  blocked: boolean;
  pay_instructions: string;
};

export type BillingEntry = {
  id: number;
  type: 'subscription' | 'commission' | 'payment' | 'adjustment';
  label: string;
  amount: number;
  note: string | null;
  ride_id: number | null;
  created_at: string;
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
  /** Price agreed from the chosen driver's offer, in agorot. */
  agreed_fare: number | null;
  scheduled_at: string | null;
  passenger_can_cancel?: boolean;
  bidding_ends_at: string | null;
  arrive_by: string | null;
  currency: string;
  payment_method: PaymentMethod;
  driver?: DriverPublic | null;
  passenger?: { name: string | null; phone: string; rating: number | null };
  cancelled_by: string | null;
};

export type Quote = { distance_m: number; duration_s: number; fare: number; currency: string; schedule_min_ahead_min?: number; private_drivers_enabled?: boolean };

/** A driver's price offer, as the passenger sees it. */
export type Bid = {
  id: number;
  amount: number;
  distance_m: number;
  eta_s: number;
  driver: DriverPublic;
};

/** A ride open for offers, as a driver sees it. */
export type OpenRide = Ride & { my_bid: number | null; distance_m: number };
