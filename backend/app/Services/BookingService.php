<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\SettlementMethod;
use App\Exceptions\DomainException;
use App\Models\Booking;
use App\Models\BookingLocation;
use App\Models\BookingStatusHistory;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\ProviderPaymentMethod;
use App\Models\Service;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\AccountEventNotification;
use App\Support\Realtime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a booking. This is the one place R-21 (conflict prevention) is
 * enforced: the overlap check and the insert happen inside the same
 * transaction, with the conflict query taking a row lock, so two concurrent
 * requests for the same slot cannot both succeed.
 */
class BookingService
{
    /**
     * Stores the dependencies or values needed by this object. Receives $slots.
     */
    public function __construct(private readonly SlotGenerator $slots) {}

    /**
     * Handles create for booking. It groups changes in a database transaction, locks rows while the transaction is active, reads matching records, saves changes through the database or model layer, records an audit entry. Receives $client, $data.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $client, array $data): Booking
    {
        $booking = DB::transaction(function () use ($client, $data) {
            $service = Service::query()
                ->published()
                ->active()
                ->whereHas('providerProfile', fn ($q) => $q->verified()->acceptingBookings()
                    ->whereHas('user', fn ($u) => $u->where('status', 'active')
                        ->whereNull('terminated_at')->whereNull('deleted_at')))
                ->find($data['service_id']);

            if (! $service) {
                throw DomainException::unprocessable('This service is not available for booking.');
            }

            $providerProfileId = $service->provider_profile_id;
            // Serialize all booking writers on a row that always exists. A
            // lock on an empty overlap query cannot protect an empty slot.
            ProviderProfile::whereKey($providerProfileId)->lockForUpdate()->firstOrFail();
            $duration = $service->duration_minutes ?? 60;

            $start = Carbon::parse($data['scheduled_start_time']);
            $end = $start->copy()->addMinutes($duration);

            $this->assertLeadTime($data['scheduled_date'], $start);

            $conflict = Booking::query()
                ->where('provider_profile_id', $providerProfileId)
                ->whereDate('scheduled_date', $data['scheduled_date'])
                ->slotBlocking()
                ->where('scheduled_start_time', '<', $end->format('H:i:s'))
                ->where('scheduled_end_time', '>', $start->format('H:i:s'))
                ->lockForUpdate()
                ->exists();

            if ($conflict) {
                throw DomainException::conflict('This time slot is no longer available.');
            }

            if (! $this->slots->isWithinAvailability($providerProfileId, $data['scheduled_date'], $start->format('H:i:s'), $end->format('H:i:s'))) {
                throw DomainException::unprocessable('The provider is not available at the selected date and time.');
            }

            $booking = Booking::create([
                'booking_code' => $this->generateBookingCode(),
                'client_id' => $client->id,
                'provider_profile_id' => $providerProfileId,
                'service_id' => $service->id,
                'scheduled_date' => $data['scheduled_date'],
                'scheduled_start_time' => $start->format('H:i:s'),
                'scheduled_end_time' => $end->format('H:i:s'),
                'quoted_price' => $service->price,
                'client_notes' => $data['client_notes'] ?? null,
            ]);

            BookingLocation::create([
                'booking_id' => $booking->id,
                'barangay_id' => $data['barangay_id'],
                'address_line' => $data['address_line'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'landmark_notes' => $data['landmark_notes'] ?? null,
            ]);

            BookingStatusHistory::create([
                'booking_id' => $booking->id,
                'from_status' => null,
                'to_status' => BookingStatus::Pending,
                'changed_by' => $client->id,
            ]);

            $settlementMethod = SettlementMethod::from($data['settlement_method']);
            $providerPaymentMethodId = null;

            if ($settlementMethod === SettlementMethod::Online) {
                $providerPaymentMethodId = ProviderPaymentMethod::supported()->where('provider_profile_id', $providerProfileId)
                    ->where('is_default', true)
                    ->where('is_active', true)
                    ->value('id');

                if (! $providerPaymentMethodId) {
                    throw DomainException::unprocessable(
                        'This provider has not set up an online payment method yet. Please choose cash instead.'
                    );
                }
            }

            // Every booking settles through exactly one Payment row (Phase 7)
            // - created up front, same as DemoDataSeeder assumes, so
            // GET /bookings/{id}/payment never has to branch on "does one
            // exist yet".
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'client_id' => $client->id,
                'provider_profile_id' => $providerProfileId,
                'provider_payment_method_id' => $providerPaymentMethodId,
                'settlement_method' => $settlementMethod,
                'amount' => $service->price,
            ]);

            \App\Support\AuditLogger::record($client, 'payment.record_created', $payment, ['details' => $booking->booking_code]);

            return $booking->fresh(['service.category', 'providerProfile.user', 'location.barangay']);
        });

        // The client's own list refetches off the mutation; the provider is
        // the one who has to learn about a new request unprompted.
        Realtime::push([$booking->providerProfile->user_id], 'bookings', ['booking_id' => $booking->id]);
        $booking->providerProfile->user?->notify(new AccountEventNotification(
            'booking.created',
            "New booking request from {$client->full_name} for {$booking->service->title}.",
            "/provider/bookings/{$booking->id}",
        ));

        return $booking;
    }

    /**
     * A client editing their own pending request. A slot change re-runs
     * exactly the same lead-time / conflict / availability checks as
     * create(), excluding the booking's own row from the conflict scan.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Booking $booking, array $data): Booking
    {
        $updated = DB::transaction(function () use ($booking, $data) {
            ProviderProfile::whereKey($booking->provider_profile_id)->lockForUpdate()->firstOrFail();
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->status !== BookingStatus::Pending) {
                throw DomainException::conflict('Only a pending booking can be edited.');
            }

            $reschedule = array_key_exists('scheduled_date', $data) || array_key_exists('scheduled_start_time', $data);

            if ($reschedule) {
                $date = $data['scheduled_date'] ?? $booking->scheduled_date->toDateString();
                $start = Carbon::parse($data['scheduled_start_time'] ?? $booking->scheduled_start_time);
                $duration = $booking->service?->duration_minutes ?? 60;
                $end = $start->copy()->addMinutes($duration);

                $this->assertLeadTime($date, $start);

                $conflict = Booking::query()
                    ->where('provider_profile_id', $booking->provider_profile_id)
                    ->whereKeyNot($booking->id)
                    ->whereDate('scheduled_date', $date)
                    ->slotBlocking()
                    ->where('scheduled_start_time', '<', $end->format('H:i:s'))
                    ->where('scheduled_end_time', '>', $start->format('H:i:s'))
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    throw DomainException::conflict('This time slot is no longer available.');
                }

                if (! $this->slots->isWithinAvailability($booking->provider_profile_id, $date, $start->format('H:i:s'), $end->format('H:i:s'))) {
                    throw DomainException::unprocessable('The provider is not available at the selected date and time.');
                }

                $booking->fill([
                    'scheduled_date' => $date,
                    'scheduled_start_time' => $start->format('H:i:s'),
                    'scheduled_end_time' => $end->format('H:i:s'),
                ]);
            }

            if (array_key_exists('client_notes', $data)) {
                $booking->client_notes = $data['client_notes'];
            }

            $booking->save();

            return $booking->fresh(['service.category', 'providerProfile.user', 'client']);
        });

        Realtime::push([$updated->providerProfile->user_id], 'bookings', ['booking_id' => $updated->id]);

        return $updated;
    }

    /**
     * Assert lead time. Receives $date, $startTime.
     */
    private function assertLeadTime(string $date, Carbon $startTime): void
    {
        $minLeadHours = (int) SystemSetting::getValue('booking.min_lead_hours', 0);
        $maxAdvanceDays = (int) SystemSetting::getValue('booking.max_advance_days', 30);

        $scheduledAt = Carbon::parse($date.' '.$startTime->format('H:i:s'));

        if ($scheduledAt->lt(now()->addHours($minLeadHours))) {
            throw DomainException::unprocessable("Bookings must be made at least {$minLeadHours} hours in advance.");
        }

        if ($scheduledAt->gt(now()->addDays($maxAdvanceDays))) {
            throw DomainException::unprocessable("Bookings cannot be made more than {$maxAdvanceDays} days in advance.");
        }
    }

    /**
     * Generate booking code. It reads matching records.
     */
    private function generateBookingCode(): string
    {
        do {
            $code = 'WB-'.Str::upper(Str::random(6));
        } while (Booking::where('booking_code', $code)->exists());

        return $code;
    }
}
