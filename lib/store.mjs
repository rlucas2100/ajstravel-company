import { createHash, randomBytes, scryptSync, timingSafeEqual } from 'node:crypto'
import { mkdirSync } from 'node:fs'
import { resolve } from 'node:path'
import { DatabaseSync } from 'node:sqlite'

const digest = (value) => createHash('sha256').update(value).digest('hex')
const sessionHours = 12
export const sessionSeconds = sessionHours * 60 * 60
const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export function openStore(dataDir = process.env.DATA_DIR || 'data') {
  const directory = resolve(dataDir)
  const mediaDir = resolve(directory, 'media')
  mkdirSync(mediaDir, { recursive: true, mode: 0o700 })
  const db = new DatabaseSync(resolve(directory, 'site.sqlite'))
  db.exec(`
    PRAGMA busy_timeout = 5000;
    PRAGMA journal_mode = WAL;
    PRAGMA foreign_keys = ON;
    CREATE TABLE IF NOT EXISTS admins (
      id INTEGER PRIMARY KEY,
      email TEXT NOT NULL UNIQUE,
      name TEXT NOT NULL,
      salt TEXT NOT NULL,
      password_hash TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS sessions (
      token_hash TEXT PRIMARY KEY,
      admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE,
      expires_at INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS login_limits (
      key TEXT PRIMARY KEY,
      failures INTEGER NOT NULL,
      expires_at INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS posts (
      id TEXT PRIMARY KEY,
      title TEXT NOT NULL,
      body TEXT NOT NULL,
      status TEXT NOT NULL CHECK (status IN ('draft', 'published')),
      author_id INTEGER NOT NULL REFERENCES admins(id),
      created_at TEXT NOT NULL,
      published_at TEXT,
      revision INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE IF NOT EXISTS media (
      id TEXT PRIMARY KEY,
      post_id TEXT NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
      position INTEGER NOT NULL,
      kind TEXT NOT NULL CHECK (kind IN ('image', 'video')),
      filename TEXT NOT NULL UNIQUE,
      content_type TEXT NOT NULL,
      title TEXT NOT NULL,
      caption TEXT NOT NULL,
      alt TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS media_post_position ON media(post_id, position);
  `)
  return { db, mediaDir }
}

export function saveAdmin(db, { email, name, password }) {
  email = email.trim().toLowerCase()
  name = name.trim()
  if (!emailPattern.test(email) || email.length > 254 || !name || name.length > 100) {
    throw new Error('Enter a valid email address and a display name of up to 100 characters.')
  }
  if (password.length < 14 || password.length > 200) {
    throw new Error('Use a password between 14 and 200 characters.')
  }

  const salt = randomBytes(24).toString('hex')
  const hash = scryptSync(password, salt, 64).toString('hex')
  db.exec('BEGIN IMMEDIATE')
  try {
    db.prepare(`
      INSERT INTO admins (email, name, salt, password_hash) VALUES (?, ?, ?, ?)
      ON CONFLICT (email) DO UPDATE SET
        name = excluded.name, salt = excluded.salt, password_hash = excluded.password_hash
    `).run(email, name, salt, hash)
    db.prepare('DELETE FROM sessions WHERE admin_id = (SELECT id FROM admins WHERE email = ?)').run(email)
    db.exec('COMMIT')
  } catch (error) {
    db.exec('ROLLBACK')
    throw error
  }
}

export function authenticate(db, email, password, ip) {
  if (typeof email !== 'string' || typeof password !== 'string' || email.length > 254 || password.length > 200) {
    return { status: 'invalid' }
  }
  const now = Date.now()
  const account = email.trim().toLowerCase()
  const limits = [
    { key: digest(`ip:${ip}`), max: 20 },
    { key: digest(`account:${account}`), max: 10 },
  ]
  db.prepare('DELETE FROM login_limits WHERE expires_at <= ?').run(now)
  const lookup = db.prepare('SELECT failures FROM login_limits WHERE key = ?')
  if (limits.some(({ key, max }) => (lookup.get(key)?.failures ?? 0) >= max)) return { status: 'limited' }

  const admin = db.prepare('SELECT * FROM admins WHERE email = ?').get(account)
  const salt = admin?.salt ?? 'a3f031063e09da4f402c5cf890b2a6c03c65eefb415d428e'
  const expected = admin ? Buffer.from(admin.password_hash, 'hex') : Buffer.alloc(64)
  if (!timingSafeEqual(scryptSync(password, salt, 64), expected) || !admin) {
    const fail = db.prepare(`
      INSERT INTO login_limits (key, failures, expires_at) VALUES (?, 1, ?)
      ON CONFLICT (key) DO UPDATE SET failures = failures + 1
    `)
    for (const { key } of limits) fail.run(key, now + 15 * 60 * 1000)
    return { status: 'invalid' }
  }

  db.prepare('DELETE FROM login_limits WHERE key = ?').run(limits[1].key)
  db.prepare('DELETE FROM sessions WHERE expires_at <= ?').run(now)
  const token = randomBytes(32).toString('base64url')
  db.prepare('INSERT INTO sessions VALUES (?, ?, ?)').run(digest(token), admin.id, now + sessionSeconds * 1000)
  return { status: 'success', token }
}

export function findAdmin(db, token) {
  if (!/^[\w-]{43}$/.test(token ?? '')) return null
  return db.prepare(`
    SELECT admins.id, admins.name FROM admins
    JOIN sessions ON sessions.admin_id = admins.id
    WHERE sessions.token_hash = ? AND sessions.expires_at > ?
  `).get(digest(token), Date.now())
}

export function revokeSession(db, token) {
  if (token) db.prepare('DELETE FROM sessions WHERE token_hash = ?').run(digest(token))
}

export function getPost(db, id, publicOnly = false) {
  const post = db.prepare(`
    SELECT posts.*, admins.name AS author FROM posts JOIN admins ON admins.id = posts.author_id
    WHERE posts.id = ? AND (? = 0 OR posts.status = 'published')
  `).get(id, Number(publicOnly))
  if (!post) return null
  post.media = db.prepare('SELECT * FROM media WHERE post_id = ? ORDER BY position').all(id)
  return post
}

export function listPosts(db, publicOnly = false, limit = 500) {
  const rows = db.prepare(`
    SELECT id FROM posts WHERE (? = 0 OR status = 'published')
    ORDER BY CASE WHEN ? = 1 THEN published_at ELSE created_at END DESC, id DESC LIMIT ?
  `).all(Number(publicOnly), Number(publicOnly), limit)
  return rows.map(({ id }) => getPost(db, id, publicOnly))
}

export function savePost(db, post, attachments, removed) {
  db.exec('BEGIN IMMEDIATE')
  try {
    const result = db.prepare(`
      INSERT INTO posts (id, title, body, status, author_id, created_at, published_at)
      VALUES (?, ?, ?, ?, ?, ?, ?)
      ON CONFLICT (id) DO UPDATE SET
        title = excluded.title, body = excluded.body, status = excluded.status,
        published_at = excluded.published_at, revision = posts.revision + 1
      WHERE posts.revision = ?
    `).run(post.id, post.title, post.body, post.status, post.author_id, post.created_at, post.published_at, post.revision)
    if (!result.changes) throw new Error('This post changed while you were editing. Reopen it and try again.')
    const attach = db.prepare(`
      INSERT INTO media VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
      ON CONFLICT (id) DO UPDATE SET position = excluded.position, title = excluded.title,
        caption = excluded.caption, alt = excluded.alt
    `)
    attachments.forEach((item, index) => attach.run(
      item.id, post.id, index, item.kind, item.filename, item.content_type, item.title, item.caption, item.alt,
    ))
    const detach = db.prepare('DELETE FROM media WHERE id = ? AND post_id = ?')
    removed.forEach((item) => detach.run(item.id, post.id))
    db.exec('COMMIT')
  } catch (error) {
    db.exec('ROLLBACK')
    throw error
  }
}
