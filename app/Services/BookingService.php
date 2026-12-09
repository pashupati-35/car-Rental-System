<?php

namespace App\Services;

use App\DTOs\BookingDTO;
use App\Mail\Admin\BookingStatusNotificationMail;
use App\Models\BookingCar;
use App\Models\Car;
use App\Models\Payment;
use App\Repositories\BookingRepositoryInterface;
use App\Services\Admin\AdminCountCacheService;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        private BookingRepositoryInterface $bookingRepository,
        private FinanceJournalService $journal,
    ) {}

    public function getBookedAndReservedDates(int $carId): array
    {
        $bookings = $this->bookingRepository->getBookingsForCar($carId);
        $bookedDates = [];
        $reservedDates = [];

        foreach ($bookings as $booking) {
            $start = Carbon::parse($booking->pick_up_date);
            $end = Carbon::parse($booking->last_date);

            while ($start <= $end) {
                if (in_array($booking->status, BookingCar::CONFIRMED_STATUSES, true)) {
                    $bookedDates[] = $start->format('Y-m-d');
                } elseif (in_array($booking->status, BookingCar::HOLD_STATUSES, true)) {
                    $reservedDates[] = $start->format('Y-m-d');
                }
                $start->addDay();
            }
        }

        return [
            'booked' => array_values(array_unique($bookedDates)),
            'reserved' => array_values(array_unique($reservedDates)),
        ];
    }

    public function hasDateConflict(int $carId, string $startDate, string $endDate, ?int $exceptId = null): bool
    {
        $query = BookingCar::query()->blocking()
            ->where('car_id', $carId)
            ->where('pick_up_date', '<=', $endDate)
            ->where('last_date', '>=', $startDate)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId));

        return DB::transactionLevel() > 0
            ? $query->lockForUpdate()->first(['id']) !== null
            : $query->exists();
    }

    public function quote(Car $car, string $startDate, string $endDate): array
    {
        $days = (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1;

        return [
            'days' => $days,
            'price_per_day' => (float) $car->car_price_per_day,
            'total_price' => round($days * $car->car_price_per_day, 2),
        ];
    }

    public function reserveCar(BookingDTO $dto): BookingCar
    {
        $booking = DB::transaction(function () use ($dto) {
            $car = Car::query()->rentable()->lockForUpdate()->findOrFail($dto->car_id);
            $data = $dto->toArray();
            $data['status'] = 'reserved';
            $data['total_price'] = $this->quote($car, $data['pick_up_date'], $data['last_date'])['total_price'];
            $this->ensureAvailable(new BookingCar($data));

            return $this->bookingRepository->createBooking($data);
        }, 3);

        AdminCountCacheService::clear();

        return $booking;
    }

    public function ensureAvailable(BookingCar $booking, bool $lockVehicle = false): void
    {
        if (! $booking->car_id || ! $booking->pick_up_date || ! $booking->last_date) {
            throw ValidationException::withMessages(['booking' => 'A vehicle and both rental dates are required.']);
        }

        if ($lockVehicle) {
            Car::query()->lockForUpdate()->findOrFail($booking->car_id);
        }

        $start = $booking->pick_up_date->toDateString();
        $end = $booking->last_date->toDateString();
        if ($end < $start || $this->hasDateConflict($booking->car_id, $start, $end, $booking->id)) {
            throw ValidationException::withMessages(['booking' => 'The selected dates are invalid or already reserved.']);
        }
    }

    public function getOwnerBookings(int $ownerId): Collection
    {
        return $this->bookingRepository->getByOwner($ownerId);
    }

    public function getCustomerBookings(int $customerId): Collection
    {
        return $this->bookingRepository->getCustomerBookings($customerId);
    }

    public function getBookingById(int $id): ?BookingCar
    {
        return $this->bookingRepository->find($id);
    }

    public function getBookingWithCar(int $id): ?BookingCar
    {
        return $this->bookingRepository->find($id);
    }

    public function cancelBookingByCustomer(int $bookingId, int $customerId): BookingCar
    {
        $booking = DB::transaction(function () use ($bookingId, $customerId) {
            $booking = BookingCar::where('customer_id', $customerId)->lockForUpdate()->findOrFail($bookingId);
            if (in_array($booking->status, [...BookingCar::CANCELED_STATUSES, 'completed'], true)) {
                throw ValidationException::withMessages(['booking' => 'This booking cannot be canceled.']);
            }

            $this->journal->syncInvoice($booking);
            $booking->update(['status' => 'cancelled']);
            $this->journal->syncInvoice($booking);

            return $booking;
        }, 3);
        AdminCountCacheService::clear();

        return $booking;
    }

    public function getCustomerBooking(int $customerId, int $bookingId): BookingCar
    {
        return BookingCar::with(['car', 'payment'])
            ->where('customer_id', $customerId)
            ->findOrFail($bookingId);
    }

    public function getAvailabilityCalendar(?int $carId = null): Collection
    {
        return BookingCar::with('car:id,car_name,car_model,car_photo')
            ->whereHas('car', fn ($query) => $query->rentable())
            ->blocking()
            ->when($carId, fn ($query) => $query->where('car_id', $carId))
            ->whereNotNull('pick_up_date')->whereNotNull('last_date')
            ->get(['id', 'car_id', 'pick_up_date', 'last_date', 'status'])
            ->map(fn (BookingCar $booking) => [
                'id' => $booking->id,
                'car_id' => $booking->car_id,
                'car' => $booking->car,
                'pick_up_date' => $booking->pick_up_date?->toDateString(),
                'last_date' => $booking->last_date?->toDateString(),
                'status' => $booking->status,
            ]);
    }

    public function getDisabledDatesForCar(int $carId): array
    {
        $bookings = $this->bookingRepository->getDisabledBookings($carId);
        $disabledDates = [];

        foreach ($bookings as $b) {
            $curr = Carbon::parse($b->pick_up_date);
            $end = Carbon::parse($b->last_date);
            while ($curr <= $end) {
                $disabledDates[] = $curr->format('Y-m-d');
                $curr->addDay();
            }
        }

        return array_values(array_unique($disabledDates));
    }

    public function getCalendarBookings(?int $carId = null)
    {
        return $this->bookingRepository->getCalendarBookings($carId);
    }

    public function getActiveBookingDates(int $carId): array
    {
        $bookings = $this->bookingRepository->getActiveBookingsByCar($carId);

        $dates = [
            'booked' => [],
            'reserved' => [],
        ];

        foreach ($bookings as $booking) {
            $currentDate = $booking->pick_up_date;
            while (strtotime($currentDate) <= strtotime($booking->last_date)) {
                if (in_array($booking->status, ['booked', 'confirm', 'confirmed'])) {
                    $dates['booked'][] = $currentDate;
                } else {
                    $dates['reserved'][] = $currentDate;
                }
                $currentDate = date('Y-m-d', strtotime($currentDate.' +1 day'));
            }
        }

        return $dates;
    }

    public function getTotalBookingsCount(): int
    {
        return $this->bookingRepository->count();
    }

    public function getAdminBookings(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return $this->bookingRepository->getAdminPaginatedBookings($filters, $perPage);
    }

    public function getBookingStatusCounts(): array
    {
        return $this->bookingRepository->getBookingStatusCounts();
    }

    public function confirmAdminBookingAndNotify(int $id): BookingCar
    {
        $booking = $this->confirmRental($id);

        $recipientEmail = $booking->customer->email ?? $booking->email ?? null;
        if (filled($recipientEmail)) {
            try {
                Mail::to($recipientEmail)->send(new BookingStatusNotificationMail($booking, 'confirm'));
            } catch (\Throwable $e) {
                Log::warning('Failed to send booking confirmation email to customer: '.$e->getMessage());
            }
        }

        AdminCountCacheService::clear();

        return $booking;
    }

    public function cancelAdminBookingAndNotify(int $id): BookingCar
    {
        $booking = $this->cancelRental($id);

        $recipientEmail = $booking->customer->email ?? $booking->email ?? null;
        if (filled($recipientEmail)) {
            try {
                Mail::to($recipientEmail)->send(new BookingStatusNotificationMail($booking, 'cancel'));
            } catch (\Throwable $e) {
                Log::warning('Failed to send booking cancellation email to customer: '.$e->getMessage());
            }
        }

        AdminCountCacheService::clear();

        return $booking;
    }

    public function deleteBooking(int $id): bool
    {
        $result = DB::transaction(function () use ($id) {
            $booking = BookingCar::query()->lockForUpdate()->findOrFail($id);
            $this->journal->syncInvoice($booking);
            $deleted = (bool) $booking->delete();
            $this->journal->syncInvoice($booking);

            return $deleted;
        }, 3);
        AdminCountCacheService::clear();

        return $result;
    }

    public function createCustomerBooking(int $customerId, array $data): BookingCar
    {
        $booking = $this->saveCustomerBooking(new BookingCar(['customer_id' => $customerId]), $data);
        AdminCountCacheService::clear();

        return $booking;
    }

    public function updateCustomerBooking(int $customerId, int $bookingId, array $data): BookingCar
    {
        $booking = $this->saveCustomerBooking($this->getCustomerBooking($customerId, $bookingId), $data);
        AdminCountCacheService::clear();

        return $booking;
    }

    private function saveCustomerBooking(BookingCar $booking, array $data): BookingCar
    {
        return DB::transaction(function () use ($booking, $data) {
            $booking = $booking->exists
                ? BookingCar::where('customer_id', $booking->customer_id)->lockForUpdate()->findOrFail($booking->id)
                : $booking;
            if ($booking->exists) {
                $this->journal->syncInvoice($booking);
            }
            $booking->fill($data);
            $booking->status ??= 'pending';
            $booking->total_price ??= 0;
            if ($booking->exists && $booking->isDirty(['car_id', 'pick_up_date', 'last_date', 'total_price'])
                && $booking->payments()->where('source', Payment::SOURCE_MANUAL)->exists()) {
                throw ValidationException::withMessages(['booking' => 'Rental dates, vehicle, and total cannot change while recorded payments are attached.']);
            }

            if (in_array($booking->status, [...BookingCar::HOLD_STATUSES, ...BookingCar::CONFIRMED_STATUSES], true)) {
                $this->ensureAvailable($booking, lockVehicle: true);
            }

            $booking->save();
            $this->journal->syncInvoice($booking);

            return $booking;
        }, 3);
    }

    public function deleteCustomerBooking(int $customerId, int $bookingId): bool
    {
        return $this->deleteBooking($this->getCustomerBooking($customerId, $bookingId)->id);
    }

    public function getRecentBookings(int $perPage = 8): LengthAwarePaginator
    {
        return $this->bookingRepository->getRecentBookings($perPage);
    }

    public function getBookingTrends(): array
    {
        return $this->bookingRepository->getBookingTrends();
    }

    public function getTotalRevenue(): float
    {
        return $this->bookingRepository->getTotalRevenue();
    }

    public function getConfirmedBookingsCount(): int
    {
        return $this->bookingRepository->getConfirmedBookingsCount();
    }

    public function getPendingBookingsCount(): int
    {
        return $this->bookingRepository->getPendingBookingsCount();
    }

    public function getBookingsByCarIds(array $carIds): Collection
    {
        return $this->bookingRepository->getBookingsByCarIds($carIds);
    }

    public function getOwnerPaginatedBookings(int $ownerId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $carIds = Car::where('owner_id', $ownerId)->pluck('id')->toArray();
        $status = $filters['status'] ?? 'all';
        $search = $filters['search'] ?? null;

        $query = BookingCar::with([
            'car:id,car_name,car_model,car_number,car_photo,car_price_per_day,owner_id',
            'customer:id,first_name,last_name,name,email,mobile,phone_number,address',
            'payment',
        ])->whereIn('car_id', $carIds);

        if (! empty($status) && $status !== 'all') {
            $statuses = match ($status) {
                'pending' => BookingCar::HOLD_STATUSES,
                'confirmed' => array_diff(BookingCar::CONFIRMED_STATUSES, ['completed']),
                'cancelled' => BookingCar::CANCELED_STATUSES,
                default => [$status],
            };
            $query->whereIn('status', $statuses);
        }

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('pickup_location', 'like', "%{$search}%")
                    ->orWhere('drop_location', 'like', "%{$search}%")
                    ->orWhereHas('car', function ($cq) use ($search) {
                        $cq->where('car_name', 'like', "%{$search}%")
                            ->orWhere('car_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        return $query->latest()->paginate($perPage)->withQueryString();
    }

    public function getOwnerBookingStatusCounts(int $ownerId): array
    {
        $carIds = Car::where('owner_id', $ownerId)->pluck('id')->toArray();

        return [
            'all' => empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)->count(),
            'pending' => empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)->whereIn('status', BookingCar::HOLD_STATUSES)->count(),
            'confirmed' => empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)->whereIn('status', array_diff(BookingCar::CONFIRMED_STATUSES, ['completed']))->count(),
            'completed' => empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)->where('status', 'completed')->count(),
            'cancelled' => empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)->whereIn('status', BookingCar::CANCELED_STATUSES)->count(),
        ];
    }

    public function confirmOwnerBooking(int $ownerId, int $bookingId): BookingCar
    {
        return $this->confirmRental($bookingId, $ownerId);
    }

    private function confirmRental(int $bookingId, ?int $ownerId = null): BookingCar
    {
        $booking = DB::transaction(function () use ($bookingId, $ownerId) {
            $booking = BookingCar::query()->lockForUpdate()->findOrFail($bookingId);
            $car = Car::query()->lockForUpdate()->findOrFail($booking->car_id);
            abort_if($ownerId !== null && (int) $car->owner_id !== $ownerId, 404);
            if (in_array($booking->status, BookingCar::CONFIRMED_STATUSES, true)) {
                $this->journal->syncInvoice($booking);

                return $booking;
            }

            $this->ensureOpenHold($booking);
            $this->ensureAvailable($booking);
            $booking->update(['status' => 'confirmed']);
            $this->journal->syncInvoice($booking);

            return $booking;
        }, 3);
        AdminCountCacheService::clear();

        return $booking;
    }

    public function ensureOpenHold(BookingCar $booking): void
    {
        if (! in_array($booking->status, BookingCar::HOLD_STATUSES, true)
            || ! $booking->created_at?->isAfter(now()->subHours(2))) {
            throw ValidationException::withMessages(['booking' => 'This reservation is no longer open.']);
        }
    }

    public function cancelOwnerBooking(int $ownerId, int $bookingId): BookingCar
    {
        return $this->cancelRental($bookingId, $ownerId);
    }

    private function cancelRental(int $bookingId, ?int $ownerId = null): BookingCar
    {
        $booking = DB::transaction(function () use ($bookingId, $ownerId) {
            $booking = BookingCar::query()
                ->when($ownerId !== null, fn ($query) => $query->whereHas('car', fn ($car) => $car->where('owner_id', $ownerId)))
                ->lockForUpdate()->findOrFail($bookingId);
            $this->journal->syncInvoice($booking);
            $booking->update(['status' => 'cancelled']);
            $this->journal->syncInvoice($booking);

            return $booking;
        }, 3);
        AdminCountCacheService::clear();

        return $booking;
    }

    public function getOwnerCalendarData(int $ownerId, ?int $carId = null): array
    {
        $cars = Car::where('owner_id', $ownerId)
            ->select(['id', 'car_name', 'car_model', 'car_number', 'car_price_per_day', 'car_photo', 'status', 'available'])
            ->get();

        $carIds = $cars->pluck('id')->toArray();
        $selectedCarId = null;
        if ($carId && in_array((int) $carId, $carIds)) {
            $selectedCarId = (int) $carId;
        }

        $bookingsQuery = BookingCar::with([
            'car:id,car_name,car_model,car_number,car_photo,car_price_per_day,owner_id',
            'customer:id,first_name,last_name,name,email,mobile,phone_number',
        ])
            ->whereIn('car_id', $carIds)
            ->blocking();

        if ($selectedCarId) {
            $bookingsQuery->where('car_id', $selectedCarId);
        }

        $bookings = $bookingsQuery->get();

        $thisMonthBookings = empty($carIds) ? 0 : BookingCar::whereIn('car_id', $carIds)
            ->whereMonth('created_at', Carbon::now()->month)
            ->whereYear('created_at', Carbon::now()->year)
            ->count();

        $stats = [
            'totalCars' => $cars->count(),
            'thisMonthBookings' => $thisMonthBookings,
            'activeBookings' => $bookings->count(),
        ];

        return [
            'carId' => $selectedCarId,
            'cars' => $cars,
            'bookings' => $bookings,
            'stats' => $stats,
        ];
    }

    public function getBookedRangesForCar(int $carId): Collection
    {
        return BookingCar::where('car_id', $carId)
            ->blocking()
            ->get(['pick_up_date', 'last_date', 'status'])
            ->map(function ($b) {
                return [
                    'start' => $b->pick_up_date?->toDateString(),
                    'end' => $b->last_date?->toDateString(),
                    'status' => $b->status,
                ];
            });
    }
}
