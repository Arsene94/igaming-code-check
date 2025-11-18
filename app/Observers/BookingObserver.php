<?php

namespace App\Observers;

use App\Models\Booking;
use App\Services\Mail\BookingMailService;
use App\Services\Messaging\WhatsAppService;
use Illuminate\Support\Facades\DB;

class BookingObserver
{
    public function __construct(
        private readonly BookingMailService $mailService,
        private readonly WhatsAppService $whatsAppService,
    ) {}

    public function created(Booking $booking): void
    {
        DB::afterCommit(function () use ($booking) {
            $fresh = $booking->fresh();
            if (! $fresh) {
                return;
            }

            if ($this->shouldSendRequestMail($fresh)) {
                $this->mailService->sendReservationRequest($fresh);
                $this->whatsAppService->sendBookingRequestNotification($fresh);
            }

            $this->sendStatusMail($fresh);
        });
    }

    public function updated(Booking $booking): void
    {
        if (! $booking->wasChanged('status')) {
            return;
        }

        DB::afterCommit(function () use ($booking) {
            $fresh = $booking->fresh();
            if (! $fresh) {
                return;
            }

            $this->sendStatusMail($fresh);
        });
    }

    protected function sendStatusMail(Booking $booking): void
    {
        if ($booking->status === Booking::ST_RESERVED) {
            $this->mailService->sendReservedConfirmation($booking);

            return;
        }

        if ($booking->status === Booking::ST_WAITING_ADVANCE_PAYMENT) {
            $this->mailService->sendWaitingAdvancePayment($booking);
        }
    }

    protected function shouldSendRequestMail(Booking $booking): bool
    {
        $status = $booking->status;

        return $status === null
            || $status === ''
            || $status === Booking::ST_PENDING;
    }
}
