<?php
declare(strict_types=1);

const AJ_BOOKING_KINDS = ['booking' => 'Booked', 'available' => 'Available', 'unavailable' => 'Unavailable'];

final class BookingInput extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}

function initializeBookings(PDO $db): void
{
    if ($db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'tour_slots'")->fetchColumn()) {
        return;
    }
    $schema = file_get_contents(__DIR__ . '/bookings.sql');
    if ($schema === false) {
        throw new RuntimeException('The bookings schema is unavailable.');
    }
    transaction($db, fn () => $db->exec($schema));
}

function bookingCities(): array
{
    $data = file_get_contents(__DIR__ . '/booking-cities.json');
    if ($data === false) {
        throw new RuntimeException('The booking cities are unavailable.');
    }
    return json_decode($data, true, flags: JSON_THROW_ON_ERROR);
}

function validBookingDate(mixed $date): bool
{
    return is_string($date) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) === 1
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function bookingString(mixed $input): string
{
    return is_string($input) ? $input : '';
}

function bookingText(mixed $input, string $label): string
{
    $message = "Use up to 100 characters of plain text for $label.";
    if (!is_string($input) || !mb_check_encoding($input, 'UTF-8')) {
        throw new BookingInput($message);
    }
    $text = preg_replace('/\A[\s\x{FEFF}]+|[\s\x{FEFF}]+\z/u', '', $input);
    if (mb_strlen($text, 'UTF-8') > 100 || preg_match('/[\x00-\x1f\x7f]/', $text)) {
        throw new BookingInput($message);
    }
    return $text;
}

function bookingTime(mixed $time, string $label): string
{
    if (!is_string($time) || preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $time) !== 1) {
        throw new BookingInput("Enter a valid $label.");
    }
    return $time;
}

function calendarEntry(PDO $db, mixed $id): ?array
{
    if (!is_string($id) || preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1) {
        return null;
    }
    return query($db, 'SELECT * FROM tour_slots WHERE id = ?', [$id])->fetch() ?: null;
}

function describeBooking(array $entry): array
{
    $period = match (true) {
        $entry['start_time'] < '12:00' => 'morning',
        $entry['start_time'] < '17:00' => 'afternoon',
        default => 'evening',
    };
    return $entry + [
        'period' => $period,
        'periodLabel' => ucfirst($period),
        'kindLabel' => AJ_BOOKING_KINDS[$entry['kind']],
        'timeLabel' => $entry['start_time'] . '–' . $entry['end_time'],
    ];
}

function bookingMonthDate(DateTimeImmutable $date): ?string
{
    $year = (int) $date->format('Y');
    return $year >= 1 && $year <= 9999 ? $date->format('Y-m-d') : null;
}

function bookingDayLabel(DateTimeImmutable $day): string
{
    return $day->format('l, j F ') . (int) $day->format('Y');
}

function bookingCalendar(
    PDO $db,
    array $cities,
    string $adminName,
    mixed $date,
    ?array $entry,
    ?array $submission = null,
    string $error = '',
    mixed $saved = null,
    bool $confirmDelete = false,
): array {
    $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/London')))->format('Y-m-d');
    $date = validBookingDate($date) ? $date : ($entry['date'] ?? $today);
    $utc = new DateTimeZone('UTC');
    $month = substr($date, 0, 7);
    $first = new DateTimeImmutable($month . '-01', $utc);
    $days = (int) $first->format('t');
    $rows = query($db, 'SELECT * FROM tour_slots WHERE date BETWEEN ? AND ? ORDER BY date, start_time',
        [$month . '-01', $month . '-' . $days])->fetchAll();

    $emptyCounts = array_fill_keys(array_keys(AJ_BOOKING_KINDS), 0);
    $counts = [];
    $entries = [];
    foreach ($rows as $row) {
        $counts[$row['date']] ??= $emptyCounts;
        $counts[$row['date']][$row['kind']]++;
        if ($row['date'] === $date) {
            $entries[] = describeBooking($row);
        }
    }
    $cells = array_fill(0, (int) $first->format('N') - 1, null);
    for ($number = 1, $day = $first; $number <= $days; $number++, $day = $day->modify('+1 day')) {
        $key = $day->format('Y-m-d');
        $cells[] = ['date' => $key, 'number' => $number, 'label' => bookingDayLabel($day), 'counts' => $counts[$key] ?? $emptyCounts];
    }
    while (count($cells) % 7 !== 0) {
        $cells[] = null;
    }

    $form = ($entry ?? []) + [
        'id' => '', 'revision' => 0, 'date' => $date, 'start_time' => '09:00', 'end_time' => '12:00',
        'kind' => 'booking', 'client_name' => '', 'party_size' => '1', 'city' => '', 'label' => '',
    ];
    if ($submission !== null) {
        foreach ($form as $key => &$value) {
            if ($key !== 'id') {
                $value = bookingString($submission[$key] ?? null);
            }
        }
        unset($value);
    }
    $notices = ['saved' => 'Calendar entry saved.', 'deleted' => 'Calendar entry deleted.'];

    return [
        'adminName' => $adminName, 'cities' => $cities, 'date' => $date, 'today' => $today,
        'weeks' => array_chunk($cells, 7), 'error' => $error, 'form' => $form, 'confirmDelete' => $confirmDelete,
        'entry' => $entry ? describeBooking($entry) : null,
        'dateLabel' => bookingDayLabel(new DateTimeImmutable($date, $utc)),
        'monthLabel' => $first->format('F ') . (int) $first->format('Y'),
        'previousDate' => bookingMonthDate($first->modify('-1 month')),
        'nextDate' => bookingMonthDate($first->modify('+1 month')),
        'entries' => $entries, 'notice' => $notices[bookingString($saved)] ?? '',
    ];
}

function writeCalendarEntry(PDO $db, ?array $entry, array $form, array $cities): array
{
    $changed = 'This entry changed while you were editing. Reopen it from the calendar.';
    if ($entry && ($form['revision'] ?? null) !== (string) $entry['revision']) {
        throw new BookingInput($changed, 409);
    }
    $intent = $form['intent'] ?? null;
    if ($intent === 'delete' && $entry) {
        $result = query($db, 'DELETE FROM tour_slots WHERE id = ? AND revision = ?', [$entry['id'], $entry['revision']]);
        if ($result->rowCount() !== 1) {
            throw new BookingInput($changed, 409);
        }
        return ['date' => $entry['date'], 'saved' => 'deleted'];
    }
    if ($intent !== 'save') {
        throw new BookingInput('Choose how to update the calendar.');
    }

    $date = $form['date'] ?? null;
    $kind = $form['kind'] ?? null;
    if (!validBookingDate($date)) {
        throw new BookingInput('Enter a valid date.');
    }
    if (!is_string($kind) || !isset(AJ_BOOKING_KINDS[$kind])) {
        throw new BookingInput('Choose an entry type.');
    }
    $start = bookingTime($form['start_time'] ?? null, 'start time');
    $end = bookingTime($form['end_time'] ?? null, 'end time');
    if ($end <= $start) {
        throw new BookingInput('Choose an end time after the start time on the same day.');
    }
    $booking = $kind === 'booking';
    $city = bookingString($form['city'] ?? null);
    if (($booking || $city !== '') && !in_array($city, $cities, true)) {
        throw new BookingInput('Choose a city from the list.');
    }
    $name = $booking ? bookingText($form['client_name'] ?? '', 'the client name') : '';
    if ($booking && $name === '') {
        throw new BookingInput('Enter the client’s name.');
    }
    $party = $form['party_size'] ?? null;
    if ($booking && !in_array($party, ['1', '2', '3', '4', '5', '6'], true)) {
        throw new BookingInput('Choose a group size between 1 and 6.');
    }
    $label = $booking ? '' : bookingText($form['label'] ?? '', 'the calendar label');
    $fields = [$date, $start, $end, $kind, $name, $city, $booking ? (int) $party : null, $label];

    transaction($db, function () use ($db, $date, $start, $end, $entry, $fields, $changed): void {
        $overlap = query($db, <<<'SQL'
            SELECT id FROM tour_slots WHERE date = ? AND start_time < ? AND end_time > ? AND id <> ? LIMIT 1
            SQL, [$date, $end, $start, $entry['id'] ?? ''])->fetchColumn();
        if ($overlap !== false) {
            throw new BookingInput('Those times overlap an existing entry. Choose different times or edit the existing entry.', 409);
        }
        if ($entry) {
            $result = query($db, <<<'SQL'
                UPDATE tour_slots SET date = ?, start_time = ?, end_time = ?, kind = ?, client_name = ?, city = ?, party_size = ?, label = ?,
                    revision = revision + 1 WHERE id = ? AND revision = ?
                SQL, [...$fields, $entry['id'], $entry['revision']]);
            if ($result->rowCount() !== 1) {
                throw new BookingInput($changed, 409);
            }
        } else {
            query($db, <<<'SQL'
                INSERT INTO tour_slots (date, start_time, end_time, kind, client_name, city, party_size, label, id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                SQL, [...$fields, bin2hex(random_bytes(16))]);
        }
    });
    return ['date' => $date, 'saved' => 'saved'];
}
