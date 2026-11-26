import { randomBytes } from 'node:crypto'
import { readFileSync } from 'node:fs'

const headings = { booking: 'Booked', available: 'Available', unavailable: 'Unavailable' }
const notices = { saved: 'Calendar entry saved.', deleted: 'Calendar entry deleted.' }
const todayFormat = new Intl.DateTimeFormat('en-CA', { dateStyle: 'short', timeZone: 'Europe/London' })
const dayFormat = new Intl.DateTimeFormat('en-GB', { dateStyle: 'full', timeZone: 'UTC' })
const monthFormat = new Intl.DateTimeFormat('en-GB', { year: 'numeric', month: 'long', timeZone: 'UTC' })
const schema = readFileSync(new URL('bookings.sql', import.meta.url), 'utf8')

export function initializeBookings(db) {
  db.exec(schema)
}

export class BookingInput extends Error {
  constructor(message, status = 400) {
    super(message)
    this.status = status
  }
}

const value = (input) => typeof input === 'string' ? input : ''
const isoDate = (date) => date.toISOString().slice(0, 10)
const asDate = (date) => new Date(`${date}T00:00:00Z`)

function validDate(date) {
  if (typeof date !== 'string' || date.length !== 10 || !/^\d{4}-\d{2}-\d{2}$/.test(date) || date.startsWith('0000')) return false
  const parsed = asDate(date)
  return !Number.isNaN(parsed.getTime()) && isoDate(parsed) === date
}

function textField(input, max, label) {
  const text = value(input).trim()
  if ((input !== undefined && typeof input !== 'string') || [...text].length > max || /[\u0000-\u001f\u007f]/.test(text)) {
    throw new BookingInput(`Use up to ${max} characters of plain text for ${label}.`)
  }
  return text
}

function timeField(time, label) {
  if (typeof time !== 'string' || time.length !== 5 || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(time)) {
    throw new BookingInput(`Enter a valid ${label}.`)
  }
  return time
}

export function calendarEntry(db, id) {
  if (typeof id !== 'string' || id.length !== 32 || !/^[a-f0-9]+$/.test(id)) return null
  return db.prepare('SELECT * FROM tour_slots WHERE id = ?').get(id) ?? null
}

function describeEntry(entry) {
  const period = entry.start_time < '12:00' ? 'morning' : entry.start_time < '17:00' ? 'afternoon' : 'evening'
  return {
    ...entry,
    period,
    periodLabel: period[0].toUpperCase() + period.slice(1),
    kindLabel: headings[entry.kind],
    timeLabel: `${entry.start_time}–${entry.end_time}`,
  }
}

function adjacentMonth(first, offset) {
  const target = new Date(first)
  target.setUTCMonth(target.getUTCMonth() + offset)
  return target.getUTCFullYear() >= 1 && target.getUTCFullYear() <= 9999 ? isoDate(target) : null
}

export function bookingCalendar(db, { cities, date, entry, submission, error = '', saved, confirmDelete = false, adminName }) {
  const today = todayFormat.format(new Date())
  date = validDate(date) ? date : entry?.date ?? today
  const first = asDate(`${date.slice(0, 7)}-01`)
  const rows = db.prepare('SELECT * FROM tour_slots WHERE date BETWEEN ? AND ? ORDER BY date, start_time')
    .all(isoDate(first), `${date.slice(0, 7)}-31`)
  const counts = new Map()
  for (const row of rows) {
    if (!counts.has(row.date)) counts.set(row.date, { booking: 0, available: 0, unavailable: 0 })
    counts.get(row.date)[row.kind]++
  }
  const cells = Array((first.getUTCDay() + 6) % 7).fill(null)
  for (const day = new Date(first); day.getUTCMonth() === first.getUTCMonth(); day.setUTCDate(day.getUTCDate() + 1)) {
    const key = isoDate(day)
    cells.push({ date: key, number: day.getUTCDate(), label: dayFormat.format(day), counts: counts.get(key) ?? { booking: 0, available: 0, unavailable: 0 } })
  }
  while (cells.length % 7) cells.push(null)
  const weeks = []
  for (let index = 0; index < cells.length; index += 7) weeks.push(cells.slice(index, index + 7))

  const form = {
    id: '', revision: 0, date, start_time: '09:00', end_time: '12:00', kind: 'booking',
    client_name: '', party_size: '1', city: '', label: '', ...entry,
  }
  if (submission) {
    for (const key of Object.keys(form)) {
      if (key !== 'id') form[key] = value(submission[key])
    }
  }
  return {
    adminName, cities, date, today, weeks, error, form, confirmDelete,
    entry: entry ? describeEntry(entry) : null,
    dateLabel: dayFormat.format(asDate(date)),
    monthLabel: monthFormat.format(first),
    previousDate: adjacentMonth(first, -1),
    nextDate: adjacentMonth(first, 1),
    entries: rows.filter((row) => row.date === date).map(describeEntry),
    notice: typeof saved === 'string' && Object.hasOwn(notices, saved) ? notices[saved] : '',
  }
}

export function writeCalendarEntry(db, entry, form, cities) {
  const changed = () => new BookingInput('This entry changed while you were editing. Reopen it from the calendar.', 409)
  if (entry && form.revision !== String(entry.revision)) throw changed()
  if (form.intent === 'delete' && entry) {
    const result = db.prepare('DELETE FROM tour_slots WHERE id = ? AND revision = ?').run(entry.id, entry.revision)
    if (!result.changes) throw changed()
    return { date: entry.date, saved: 'deleted' }
  }
  if (form.intent !== 'save') throw new BookingInput('Choose how to update the calendar.')

  const { date, kind } = form
  if (!validDate(date)) throw new BookingInput('Enter a valid date.')
  if (typeof kind !== 'string' || !Object.hasOwn(headings, kind)) throw new BookingInput('Choose an entry type.')
  const start = timeField(form.start_time, 'start time')
  const end = timeField(form.end_time, 'end time')
  if (end <= start) throw new BookingInput('Choose an end time after the start time on the same day.')
  const city = value(form.city)
  if ((kind === 'booking' || city !== '') && !cities.includes(city)) throw new BookingInput('Choose a city from the list.')
  const name = kind === 'booking' ? textField(form.client_name, 100, 'the client name') : ''
  if (kind === 'booking' && !name) throw new BookingInput('Enter the client’s name.')
  if (kind === 'booking' && !['1', '2', '3', '4', '5', '6'].includes(form.party_size)) {
    throw new BookingInput('Choose a group size between 1 and 6.')
  }
  const partySize = kind === 'booking' ? Number(form.party_size) : null
  const label = kind === 'booking' ? '' : textField(form.label, 100, 'the calendar label')
  const fields = [date, start, end, kind, name, city, partySize, label]

  db.exec('BEGIN IMMEDIATE')
  try {
    const overlap = db.prepare(`
      SELECT id FROM tour_slots WHERE date = ? AND start_time < ? AND end_time > ? AND id <> ? LIMIT 1
    `).get(date, end, start, entry?.id ?? '')
    if (overlap) throw new BookingInput('Those times overlap an existing entry. Choose different times or edit the existing entry.', 409)
    if (entry) {
      const result = db.prepare(`
        UPDATE tour_slots SET date = ?, start_time = ?, end_time = ?, kind = ?, client_name = ?, city = ?, party_size = ?, label = ?,
          revision = revision + 1 WHERE id = ? AND revision = ?
      `).run(...fields, entry.id, entry.revision)
      if (!result.changes) throw changed()
    } else {
      db.prepare(`
        INSERT INTO tour_slots (date, start_time, end_time, kind, client_name, city, party_size, label, id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(...fields, randomBytes(16).toString('hex'))
    }
    db.exec('COMMIT')
  } catch (error) {
    db.exec('ROLLBACK')
    throw error
  }
  return { date, saved: 'saved' }
}
