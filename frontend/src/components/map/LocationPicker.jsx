/** Provides the reusable location picker component used by SERBISYOLINK screens. */

import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Circle, MapContainer, Marker, TileLayer, useMap, useMapEvents } from 'react-leaflet';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { Button } from '@/components/ui/Button';
import { BOOKING_PIN_RADIUS_KM } from '@/utils/bookingPinRange';

// Leaflet's default marker image paths assume a specific bundler layout that
// Vite does not reproduce. A plain SVG divIcon sidesteps the broken asset
// path entirely instead of wiring up leaflet's PNG marker images.
const PIN_ICON = L.divIcon({
  className: '',
  html: `<svg width="30" height="30" viewBox="0 0 24 24" fill="#d1471f" stroke="white" stroke-width="1.2">
    <path d="M12 21s7-6.3 7-11a7 7 0 10-14 0c0 4.7 7 11 7 11z"/>
    <circle cx="12" cy="10" r="2.5" fill="white" stroke="none"/>
  </svg>`,
  iconSize: [30, 30],
  iconAnchor: [15, 28],
});

const TANZA_CENTER = [14.3292, 120.8553];

/**
 * Handles click to place for location picker. Receives onPick.
 */
function ClickToPlace({ onPick }) {
  useMapEvents({
    /**
     * Handles click for location picker. Receives event.
     */
    click(event) {
      onPick(event.latlng.lat, event.latlng.lng);
    },
  });

  return null;
}

/**
 * Handles keep map sized for location picker. Receives latitude, longitude, suggestedCenter.
 */
function KeepMapSized({ latitude, longitude, suggestedCenter }) {
  const map = useMap();
  const suggestedLatitude = suggestedCenter?.latitude;
  const suggestedLongitude = suggestedCenter?.longitude;
  useEffect(() => {
    const observer = new ResizeObserver(() => map.invalidateSize());
    observer.observe(map.getContainer());
    map.invalidateSize();
    return () => observer.disconnect();
  }, [map]);
  useEffect(() => {
    if (latitude != null && longitude != null) map.setView([latitude, longitude], 16);
    else if (suggestedLatitude != null && suggestedLongitude != null) {
      map.setView([suggestedLatitude, suggestedLongitude], 14);
    }
  }, [map, latitude, longitude, suggestedLatitude, suggestedLongitude]);
  return null;
}

/**
 * A pin-drop location picker. No API key: OpenStreetMap raster tiles, per the
 * thesis scope note (manual pin placement, not a mapping-API integration).
 */
export function LocationPicker({
  latitude,
  longitude,
  onChange,
  onLocationUsed,
  onLocationError,
  suggestedCenter,
  height = 260,
}) {
  const [locating, setLocating] = useState(false);
  const onChangeRef = useRef(onChange);
  useLayoutEffect(() => { onChangeRef.current = onChange; }, [onChange]);
  const hasPin = latitude != null && longitude != null;
  const center = hasPin ? [latitude, longitude] : suggestedCenter?.latitude != null && suggestedCenter?.longitude != null
    ? [suggestedCenter.latitude, suggestedCenter.longitude] : TANZA_CENTER;

  const handlePick = useCallback(
    (lat, lng) => onChangeRef.current(Number(lat.toFixed(7)), Number(lng.toFixed(7))),
    [],
  );

  /**
   * Shares my location behavior with the calling component.
   */
  const useMyLocation = () => {
    if (!navigator.geolocation) {
      onLocationError?.('Location access is not supported by this browser.');
      return;
    }

    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (position) => {
        const latitude = Number(position.coords.latitude.toFixed(7));
        const longitude = Number(position.coords.longitude.toFixed(7));
        handlePick(latitude, longitude);
        onLocationUsed?.(latitude, longitude);
        setLocating(false);
      },
      (error) => {
        setLocating(false);
        onLocationError?.(
          error.code === error.PERMISSION_DENIED
            ? 'Allow location access in your browser, then try again.'
            : 'Could not get your current location. Check GPS and try again.',
        );
      },
      { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 },
    );
  };

  return (
    <div className="min-w-0 space-y-2">
      <div className="relative z-0 w-full min-w-0 overflow-hidden rounded-lg border border-line" style={{ height }}>
        <MapContainer center={center} zoom={hasPin ? 16 : 13} style={{ height: '100%', width: '100%' }}>
          <KeepMapSized latitude={latitude} longitude={longitude} suggestedCenter={suggestedCenter} />
          <TileLayer
            attribution="&copy; OpenStreetMap contributors"
            url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
          />
          <ClickToPlace onPick={handlePick} />
          {suggestedCenter?.latitude != null && suggestedCenter?.longitude != null && (
            <Circle
              center={[suggestedCenter.latitude, suggestedCenter.longitude]}
              radius={BOOKING_PIN_RADIUS_KM * 1000}
              pathOptions={{ color: '#0f2557', fillColor: '#0f2557', fillOpacity: 0.08 }}
            />
          )}
          {hasPin && <Marker position={[latitude, longitude]} icon={PIN_ICON} />}
        </MapContainer>
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-xs text-ink-muted">
          {hasPin ? `Pin set at ${latitude.toFixed(5)}, ${longitude.toFixed(5)}` : 'Tap the map to drop a pin.'}
        </p>
        <Button type="button" size="sm" variant="outline" onClick={useMyLocation} loading={locating}>
          Use my location
        </Button>
      </div>
      <p className="text-xs text-ink-muted">
        {suggestedCenter ? 'Place the pin inside the circle, within 3 km of the selected barangay.' : 'Select a barangay to show the allowed pin area.'}
      </p>
    </div>
  );
}
