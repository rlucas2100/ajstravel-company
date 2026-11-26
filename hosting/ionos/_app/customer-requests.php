<?php
declare(strict_types=1);

function initializeCustomerRequests(PDO $db): void
{
    if ($db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'customer_booking_requests'")->fetchColumn()) {
        return;
    }

    transaction($db, fn () => $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS customer_booking_requests (
            id TEXT PRIMARY KEY,
            customer_id INTEGER NOT NULL REFERENCES customers(id),
            slot_id TEXT NOT NULL,
            slot_revision INTEGER NOT NULL,
            date TEXT NOT NULL,
            start_time TEXT NOT NULL,
            end_time TEXT NOT NULL,
            city TEXT NOT NULL,
            client_name TEXT NOT NULL,
            party_size INTEGER NOT NULL CHECK (party_size BETWEEN 1 AND 6),
            status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'declined')),
            requested_at INTEGER NOT NULL,
            decided_at INTEGER,
            UNIQUE (customer_id, slot_id, slot_revision)
        );
        CREATE INDEX IF NOT EXISTS customer_booking_requests_by_status ON customer_booking_requests(status, date, start_time);
        SQL));
}

function customerBookingNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/London'));
}

function customerOpenSlots(PDO $db): array
{
    $now = customerBookingNow();
    return query($db, <<<'SQL'
        SELECT id, date, start_time, end_time, city, revision FROM tour_slots
        WHERE kind = 'available' AND (date, start_time) > (?, ?)
        ORDER BY date, start_time, id
        SQL, [$now->format('Y-m-d'), $now->format('H:i')])->fetchAll();
}

function customerRequests(PDO $db, int $customerId): array
{
    return query($db, <<<'SQL'
        SELECT id, date, start_time, end_time, city, party_size, status FROM customer_booking_requests
        WHERE customer_id = ? ORDER BY date DESC, start_time DESC, id
        SQL, [$customerId])->fetchAll();
}

function customerSlotCanBeRequested(?array $slot, string $revision, DateTimeImmutable $now): bool
{
    return $slot !== null && $slot['kind'] === 'available' && (string) $slot['revision'] === $revision
        && $slot['date'] . 'T' . $slot['start_time'] > $now->format('Y-m-d\TH:i');
}

function submitCustomerRequest(PDO $db, array $customer, array $form, array $cities): void
{
    $name = bookingText($form['client_name'] ?? '', 'the client name');
    if ($name === '') {
        throw new BookingInput('Enter the name for this booking.');
    }
    $size = $form['party_size'] ?? null;
    if (!in_array($size, ['1', '2', '3', '4', '5', '6'], true)) {
        throw new BookingInput('Choose a group size between 1 and 6.');
    }

    transaction($db, function () use ($db, $customer, $form, $cities, $name, $size): void {
        $slot = calendarEntry($db, $form['slot_id'] ?? null);
        if (!customerSlotCanBeRequested($slot, bookingString($form['revision'] ?? null), customerBookingNow())) {
            throw new BookingInput('This slot is no longer available. Choose another time from the calendar.', 409);
        }
        $city = bookingString($form['city'] ?? null);
        if ($slot['city'] !== '' && ($city === '' || $city === $slot['city'])) {
            $city = $slot['city'];
        }
        if (!in_array($city, $cities, true) || ($slot['city'] !== '' && $city !== $slot['city'])) {
            throw new BookingInput('Choose a city offered for this slot.');
        }

        $result = query($db, <<<'SQL'
            INSERT INTO customer_booking_requests
                (id, customer_id, slot_id, slot_revision, date, start_time, end_time, city, client_name, party_size, requested_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(customer_id, slot_id, slot_revision) DO NOTHING
            SQL, [bin2hex(random_bytes(16)), $customer['id'], $slot['id'], $slot['revision'], $slot['date'], $slot['start_time'],
            $slot['end_time'], $city, $name, (int) $size, time()]);
        if ($result->rowCount() !== 1) {
            throw new BookingInput('You already have a request for this slot. Check its status in your account.', 409);
        }
    });
}

function reviewCustomerRequest(PDO $db, mixed $id, mixed $intent): array
{
    if (!is_string($id) || preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1) {
        throw new BookingInput('Choose a booking request to review.');
    }
    $status = match ($intent) {
        'approve' => 'approved',
        'decline' => 'declined',
        default => throw new BookingInput('Choose whether to approve or decline the request.'),
    };

    return transaction($db, function () use ($db, $id, $status): array {
        $request = query($db, <<<'SQL'
            SELECT request.*, customers.email FROM customer_booking_requests AS request
            JOIN customers ON customers.id = request.customer_id WHERE request.id = ?
            SQL, [$id])->fetch();
        if (!$request || $request['status'] !== 'pending') {
            throw new BookingInput('This request has already been reviewed or is unavailable.', 409);
        }

        if ($status === 'approved') {
            $now = customerBookingNow();
            $slot = query($db, <<<'SQL'
                SELECT id FROM tour_slots WHERE id = ? AND kind = 'available' AND revision = ?
                AND date = ? AND start_time = ? AND end_time = ? AND (city = '' OR city = ?)
                AND (date, start_time) > (?, ?)
                SQL, [$request['slot_id'], $request['slot_revision'], $request['date'], $request['start_time'],
                $request['end_time'], $request['city'], $now->format('Y-m-d'), $now->format('H:i')])->fetchColumn();
            if (!$slot) {
                throw new BookingInput('The requested time has changed or passed. Review the calendar before deciding.', 409);
            }
            $booking = query($db, <<<'SQL'
                UPDATE tour_slots SET kind = 'booking', client_name = ?, city = ?, party_size = ?, label = '', revision = revision + 1
                WHERE id = ? AND revision = ? AND kind = 'available' AND NOT EXISTS (
                    SELECT 1 FROM tour_slots AS other WHERE other.id <> tour_slots.id AND other.date = tour_slots.date
                    AND other.start_time < tour_slots.end_time AND other.end_time > tour_slots.start_time
                )
                SQL, [$request['client_name'], $request['city'], $request['party_size'], $slot, $request['slot_revision']]);
            if ($booking->rowCount() !== 1) {
                throw new BookingInput('This request conflicts with another calendar entry. Review the calendar before deciding.', 409);
            }
        }

        query($db, 'UPDATE customer_booking_requests SET status = ?, decided_at = ? WHERE id = ? AND status = ?',
            [$status, time(), $id, 'pending']);
        $request['status'] = $status;
        return $request;
    });
}
