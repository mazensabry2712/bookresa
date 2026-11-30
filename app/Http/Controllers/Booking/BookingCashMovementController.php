<?php

namespace App\Http\Controllers\Booking;

use App\Domain\Booking\Models\Booking;
use App\Domain\Payment\Actions\RecordBookingCashMovement;
use App\Domain\Tenant\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

final class BookingCashMovementController
{
    public function store(
        Request $request,
        Tenant $tenant,
        Booking $booking,
        RecordBookingCashMovement $recordCashMovement,
    ): RedirectResponse {
        abort_unless($request->user()?->can('bookings.update'), 403);

        if ($request->user()?->hasRole('staff')) {
            abort_unless((int) $booking->staff?->user_id === (int) $request->user()->getKey(), 403);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:collection,refund'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'external_reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        try {
            $movement = $recordCashMovement->handle(
                $booking,
                $validated['type'],
                $amountMinor,
                isset($validated['external_reference']) ? (string) $validated['external_reference'] : null,
                isset($validated['notes']) ? (string) $validated['notes'] : null,
            );
        } catch (LogicException|RuntimeException $exception) {
            return back()->withErrors(['cash' => $exception->getMessage()])->withInput();
        }

        return to_route('booking.management.show', [
            'tenant' => $tenant->slug,
            'booking' => $booking,
        ])->with(
            'status',
            $movement->type === 'collection'
                ? __('Cash collection recorded successfully.')
                : __('Cash refund recorded successfully.'),
        );
    }

    private function moneyToMinor(string $value): int
    {
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw ValidationException::withMessages([
                'amount' => __('Enter an amount with no more than two decimal places.'),
            ]);
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
