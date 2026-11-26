CREATE TABLE IF NOT EXISTS tour_slots (
    id TEXT PRIMARY KEY,
    date TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL CHECK (end_time > start_time),
    kind TEXT NOT NULL CHECK (kind IN ('booking', 'available', 'unavailable')),
    client_name TEXT NOT NULL DEFAULT '',
    city TEXT NOT NULL DEFAULT '',
    party_size INTEGER,
    label TEXT NOT NULL DEFAULT '',
    revision INTEGER NOT NULL DEFAULT 1,
    CHECK (
        (kind = 'booking' AND client_name <> '' AND city <> ''
            AND party_size IS NOT NULL AND party_size BETWEEN 1 AND 6 AND label = '')
        OR (kind <> 'booking' AND client_name = '' AND party_size IS NULL)
    )
);
CREATE INDEX IF NOT EXISTS tour_slots_by_date ON tour_slots(date, start_time);
