import { randomUUID } from 'node:crypto'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import express from 'express'
import helmet from 'helmet'
import { bookingCalendar, BookingInput, calendarEntry, initializeBookings, writeCalendarEntry } from './lib/bookings.mjs'
import { certificates, email, faqs, journalFilters, services, social, starterArticle } from './lib/content.mjs'
import { basketPages, demoOffers, formatPounds, groupTrips, loadTestLinks, luxuryCities, luxuryTiers, planningPackages, ukCities } from './lib/packages.mjs'
import { authenticate, findAdmin, getPost, listPosts, openStore, revokeSession, savePost, sessionSeconds } from './lib/store.mjs'
import { attachmentLimit, field, InputError, inspectUploads, mediaFields, moveUploads, removeFile, uploader } from './lib/uploads.mjs'

const base = fileURLToPath(new URL('.', import.meta.url))
const production = process.env.NODE_ENV === 'production'
const siteOrigin = process.env.SITE_ORIGIN ? new URL(process.env.SITE_ORIGIN).origin : ''
if (production && !siteOrigin.startsWith('https://')) throw new Error('Set SITE_ORIGIN to the public HTTPS origin in production.')
const { db, mediaDir } = openStore()
initializeBookings(db)
const bookingCities = luxuryCities.map(({ name }) => name)
const upload = uploader(mediaDir)
const cookieName = production ? '__Host-aj-admin' : 'aj-admin'
const cookieOptions = { httpOnly: true, sameSite: 'strict', secure: production, path: '/' }
const dateFormat = new Intl.DateTimeFormat('en-GB', { dateStyle: 'long', timeZone: 'Europe/London' })
const uuid = /^[a-f\d]{8}(-[a-f\d]{4}){3}-[a-f\d]{12}$/
const emptyPost = { title: '', body: '', media: [], revision: 0 }

const app = express()
app.disable('x-powered-by')
if (process.env.TRUST_PROXY === '1') app.set('trust proxy', 1)
app.set('view engine', 'ejs')
app.set('views', join(base, 'views'))
app.use(helmet({ referrerPolicy: { policy: 'same-origin' }, strictTransportSecurity: production ? undefined : false, contentSecurityPolicy: {
  directives: { 'script-src': ["'self'"], 'style-src': ["'self'"], 'img-src': ["'self'", 'data:'], 'media-src': ["'self'"],
    'upgrade-insecure-requests': production ? [] : null },
} }))
app.use(express.static(join(base, 'public'), { index: false, maxAge: production ? '1h' : 0 }))
app.use((req, res, next) => {
  const tokenCookie = req.headers.cookie?.split(';').map((part) => part.trim()).find((part) => part.startsWith(`${cookieName}=`))
  req.sessionToken = tokenCookie?.slice(cookieName.length + 1)
  const admin = findAdmin(db, req.sessionToken)
  if (admin) res.set('Cache-Control', 'private, no-store')
  Object.assign(res.locals, { email, social, services, certificates, faqs, admin, path: req.path, dateFormat })
  next()
})
app.use(express.urlencoded({ extended: false, limit: '12kb' }))

function publicPost(post) {
  const media = post.media.map((item) => ({ ...item, url: `/media/${item.id}` }))
  const kind = media.some((item) => item.kind === 'video') ? 'video' : media.length ? 'photo' : 'article'
  return {
    ...post,
    slug: post.id,
    kind,
    media,
    cover: media.find((item) => item.kind === 'image'),
    excerpt: post.body.replace(/\s+/g, ' ').slice(0, 161).trim() + (post.body.length > 161 ? '…' : ''),
  }
}

app.get('/', (_req, res) => {
  const posts = [...listPosts(db, true, 2).map(publicPost), starterArticle].slice(0, 2)
  res.render('home', { title: 'Accessible travel, at your pace', posts })
})
app.get('/experience', (_req, res) => res.render('experience', { title: 'Experience and qualifications' }))
app.get('/cookies', (_req, res) => res.render('cookies', { title: 'Cookies and browser storage' }))
app.get('/services', (_req, res) => {
  res.render('services', { title: 'Services and packages', groupTrips, luxuryCities, luxuryTiers, planningPackages, ukCities, formatPounds })
})
app.get('/services/demo/:id', async (req, res, next) => {
  const offer = demoOffers.find((item) => item.id === req.params.id)
  if (!offer) return next()
  const links = await loadTestLinks()
  res.render('package-demo', { title: 'Test checkout', offer, formatPounds, testLink: links[offer.id] })
})
app.get('/basket-catalogue.json', (_req, res) => res.json(demoOffers))
for (const { url, title, step } of basketPages) {
  app.get(url, (_req, res) => res.render('basket', { title, step }))
}
app.get('/journal', (req, res) => {
  const filter = typeof req.query.type === 'string' && Object.hasOwn(journalFilters, req.query.type) ? req.query.type : ''
  const entries = [...listPosts(db, true).map(publicPost), starterArticle]
  const posts = filter === 'photo'
    ? entries.filter((post) => post.media.some((item) => item.kind === 'image'))
    : entries.filter((post) => !filter || post.kind === filter)
  res.render('journal', { title: 'Travel journal', posts, filters: journalFilters, filter })
})
app.get('/journal/:slug', (req, res, next) => {
  const post = req.params.slug === starterArticle.slug ? starterArticle : getPost(db, req.params.slug, true)
  if (!post) return next()
  const entry = post === starterArticle ? post : publicPost(post)
  res.render('post', { title: entry.title, post: entry })
})
app.get('/about-us', (_req, res) => res.redirect(301, '/experience'))
app.get('/travel-tips-blog', (_req, res) => res.redirect(301, '/journal'))
app.get('/destination-guides', (_req, res) => res.render('destinations', { title: 'Destination guides' }))
app.get('/success-stories', (_req, res) => res.redirect(301, '/journal'))
app.get('/contact', (_req, res) => res.redirect(301, '/#contact'))

app.get('/media/:id', (req, res, next) => {
  if (!uuid.test(req.params.id)) return next()
  const item = db.prepare(`
    SELECT media.filename, media.content_type, posts.status FROM media JOIN posts ON posts.id = media.post_id
    WHERE media.id = ?
  `).get(req.params.id)
  if (!item || (item.status !== 'published' && !res.locals.admin)) return next()
  res.set({ 'Content-Type': item.content_type, 'Cache-Control': 'private, no-store' })
  res.sendFile(item.filename, { root: mediaDir }, (error) => {
    if (error?.status === 416 && !res.headersSent) return res.set(error.headers).status(416).end()
    if (error) next(error)
  })
})

app.use('/admin', (_req, res, next) => {
  res.set({ 'Cache-Control': 'private, no-store', 'X-Robots-Tag': 'noindex, nofollow' })
  next()
})
app.use('/admin', (req, res, next) => {
  if (req.method === 'POST' && req.get('origin') !== (siteOrigin || `http://${req.get('host')}`)) {
    return res.status(403).render('error', { title: 'Request blocked', message: 'Open the site directly and try again.' })
  }
  next()
})
app.get('/admin/login', (_req, res) => {
  if (res.locals.admin) return res.redirect('/admin')
  res.render('login', { title: 'Editor sign in', error: '', address: '' })
})
app.post('/admin/login', (req, res) => {
  const address = typeof req.body?.email === 'string' ? req.body.email.slice(0, 254) : ''
  const result = authenticate(db, req.body?.email, req.body?.password, req.ip)
  if (result.status === 'success') {
    revokeSession(db, req.sessionToken)
    res.cookie(cookieName, result.token, { ...cookieOptions, maxAge: sessionSeconds * 1000 })
    return res.redirect(303, '/admin')
  }
  const limited = result.status === 'limited'
  res.status(limited ? 429 : 401).render('login', {
    title: 'Editor sign in',
    error: limited ? 'Too many attempts. Try again in 15 minutes.' : 'Check your email address and password.',
    address,
  })
})
app.post('/admin/logout', (req, res) => {
  revokeSession(db, req.sessionToken)
  res.clearCookie(cookieName, cookieOptions)
  res.redirect(303, '/journal')
})
app.use('/admin', (_req, res, next) => {
  if (!res.locals.admin) return res.redirect(303, '/admin/login')
  next()
})
app.get('/admin', (req, res) => {
  const feedback = { draft: 'Draft saved.', published: 'Post published.', unpublished: 'Post moved back to drafts.' }
  const notice = typeof req.query.saved === 'string' && Object.hasOwn(feedback, req.query.saved) ? feedback[req.query.saved] : ''
  res.render('admin', { title: 'Journal dashboard', posts: listPosts(db), notice })
})

function renderBookings(res, settings, status = 200) {
  const calendar = bookingCalendar(db, { ...settings, cities: bookingCities, adminName: res.locals.admin.name })
  res.status(status).render('bookings', { title: 'Tour bookings', calendar })
}

app.get('/admin/bookings', (req, res, next) => {
  const entry = calendarEntry(db, req.query.edit)
  if (req.query.edit !== undefined && !entry) return next()
  renderBookings(res, {
    date: entry?.date ?? req.query.date, entry, saved: req.query.saved,
    confirmDelete: Boolean(entry && req.query.confirm === 'delete'),
  })
})

app.post('/admin/bookings', (req, res, next) => {
  const form = req.body ?? {}
  const entry = calendarEntry(db, form.id)
  if (form.id !== undefined && form.id !== '' && !entry) return next()
  try {
    const { date, saved } = writeCalendarEntry(db, entry, form, bookingCities)
    res.redirect(303, `/admin/bookings?date=${date}&saved=${saved}#booking-agenda`)
  } catch (error) {
    if (!(error instanceof BookingInput)) return next(error)
    renderBookings(res, {
      date: entry?.date ?? form.date, entry, submission: form.intent === 'delete' ? null : form, error: error.message,
    }, error.status)
  }
})

function editPage(res, post, error = '', status = 200, form = {}) {
  return res.status(status).render('edit', { title: post.id ? 'Edit post' : 'Create a post', post, error, form, attachmentLimit })
}

app.get('/admin/posts/new', (_req, res) => editPage(res, emptyPost))
app.get('/admin/posts/:id', (req, res, next) => {
  const post = getPost(db, req.params.id)
  if (!post) return next()
  editPage(res, post)
})
app.post(['/admin/posts', '/admin/posts/:id'], (req, res, next) => {
  const post = req.params.id ? getPost(db, req.params.id) : emptyPost
  if (!post) return next()
  upload(req, res, async (uploadError) => {
    if (uploadError) {
      return editPage(res, post, 'The upload could not be read. Add up to six files, with videos no larger than 75 MB.', 400, req.body)
    }
    const moved = []
    const files = req.files ?? []
    let saved
    try {
      const form = req.body ?? {}
      const title = field(form.title, 140, 'Post title')
      const body = field(form.body, 18000, 'Post text')
      if (!title) throw new InputError('Enter a title for this post.')
      if (String(post.revision) !== form.revision) throw new InputError('This post changed. Reopen it from the dashboard before saving.')
      if (form.intent !== 'draft' && form.intent !== 'published') throw new InputError('Choose how to save this post.')
      const removed = post.media.filter((item) => form[`remove_${item.id}`] === 'yes')
      const kept = post.media.filter((item) => !removed.includes(item)).map((item) => ({
        ...item, ...mediaFields(form, item.id, item.kind),
      }))
      if (kept.length + files.length > attachmentLimit) throw new InputError('Use up to six attachments per post.')
      const attachments = await inspectUploads(files, form)
      if (form.intent === 'published' && !body && !kept.length && !attachments.length) {
        throw new InputError('Add some text or media before publishing.')
      }
      const now = new Date().toISOString()
      moveUploads(attachments, mediaDir, moved)
      savePost(db, {
        ...post, id: post.id || randomUUID(), title, body, status: form.intent,
        author_id: post.author_id || res.locals.admin.id, created_at: post.created_at || now,
        published_at: form.intent === 'published' ? (post.published_at || now) : null,
      }, [...kept, ...attachments], removed)
      removed.forEach((item) => removeFile(join(mediaDir, item.filename)))
      saved = form.intent === 'draft' && post.status === 'published' ? 'unpublished' : form.intent
    } catch (error) {
      moved.forEach(removeFile)
      if (!(error instanceof InputError)) {
        console.error('Unable to save a post', error.message)
        return editPage(res, post, 'The post could not be saved. Reopen it from the dashboard and try again.', 409, req.body)
      }
      return editPage(res, post, error.message, 400, req.body)
    } finally {
      files.forEach((file) => removeFile(file.path))
    }
    res.redirect(303, `/admin?saved=${saved}`)
  })
})

app.use((_req, res) => res.status(404).render('error', { title: 'Page not found', message: 'The page you’re looking for could not be found.' }))
app.use((error, _req, res, next) => {
  if (res.headersSent) return next(error)
  const status = [400, 404, 413].includes(error.status) ? error.status : 500
  if (status === 500) console.error(error)
  const messages = {
    400: ['Request could not be read', 'Check the form and try again.'],
    404: ['File not found', 'This file is unavailable.'],
    413: ['Request is too large', 'Reduce the amount of data submitted and try again.'],
    500: ['Something went wrong', 'Try again in a moment.'],
  }
  const [title, message] = messages[status]
  res.status(status).render('error', {
    title, message,
  })
})

const host = process.env.HOST || '127.0.0.1'
const port = Number(process.env.PORT || 3000)
const server = app.listen(port, host, () => {
  console.log(`AJ's Travel is running at http://${host}:${server.address().port}`)
})
