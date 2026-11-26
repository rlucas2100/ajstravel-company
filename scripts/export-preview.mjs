import { createHash } from 'node:crypto'
import { copyFile, cp, mkdir, readFile, writeFile } from 'node:fs/promises'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import ejs from 'ejs'
import { certificates, email, faqs, journalFilters, officialSite, services, social, starterArticle } from '../lib/content.mjs'
import { basketPages, demoOffers, formatPounds, groupTrips, loadTestLinks, luxuryCities, luxuryTiers, planningPackages, ukCities } from '../lib/packages.mjs'

const project = fileURLToPath(new URL('..', import.meta.url))
const hosted = process.argv[2] === '--ionos'
const slug = process.argv[3] || 'antony'
if (!/^antony(?:-verify-[a-f0-9]{8})?$/.test(slug)) throw new Error('Invalid deployment path.')
const output = join(project, 'dist', hosted ? (slug === 'antony' ? 'ionos' : slug) : 'portfolio')
const prefix = `/${slug}/`
const journal = { title: 'Travel journal', filters: journalFilters }
const postUrl = `/journal/${starterArticle.slug}`
const testLinks = await loadTestLinks()
const pages = [
  { url: '/', directory: '', view: 'home', data: { title: 'Accessible travel, at your pace', posts: [starterArticle] } },
  { url: '/experience', directory: 'experience/', view: 'experience', data: { title: 'Experience and qualifications' } },
  { url: '/cookies', directory: 'cookies/', view: 'cookies', data: { title: 'Cookies and browser storage' } },
  { url: '/services', directory: 'services/', view: 'services', data: { title: 'Services and packages', groupTrips, luxuryCities, luxuryTiers, planningPackages, ukCities, formatPounds } },
  ...demoOffers.map((offer) => ({
    url: `/services/demo/${offer.id}`,
    directory: `services/demo/${offer.id}/`,
    view: 'package-demo',
    data: { title: 'Test checkout', offer, formatPounds, testLink: testLinks[offer.id] },
  })),
  ...basketPages.map(({ url, title, step }) => ({
    url, directory: url.slice(1) + '/', view: 'basket', data: { title, step },
  })),
  { url: '/journal', directory: 'journal/', view: 'journal', data: { ...journal, filter: '', posts: [starterArticle] } },
  { url: postUrl, directory: `journal/${starterArticle.slug}/`, view: 'post', data: { title: starterArticle.title, post: starterArticle } },
  { url: '/destination-guides', directory: 'destination-guides/', view: 'destinations', data: { title: 'Destination guides' } },
  ...Object.entries(journalFilters).map(([key, label]) => ({
    url: `/journal?type=${key}`,
    directory: `journal/${label.toLowerCase()}/`,
    view: 'journal',
    data: { ...journal, filter: key, posts: key === 'article' ? [starterArticle] : [] },
  })),
]
const publicRoutes = new Map(pages.map(({ url, directory }) => [url, directory]))
if (hosted) publicRoutes.set('/admin/login', 'admin/login/')

function previewLinks(html) {
  return html.replace(/((?:href|src|srcset)=")(\/(?!\/)[^"]*)/g, (_match, attribute, value) => {
    const location = new URL(value, 'https://preview.invalid')
    const directory = publicRoutes.get(location.pathname + location.search)
    if (directory !== undefined) return attribute + prefix + directory + location.hash
    if (location.pathname.startsWith('/assets/') || ['/site.css', '/basket.js'].includes(location.pathname)) {
      return attribute + prefix + value.slice(1)
    }
    throw new Error(`Preview path has no export: ${value}`)
  })
}

await mkdir(output, { recursive: true })
const basketScript = await readFile(join(project, 'public', 'basket.js'))
await writeFile(join(output, 'basket.js'), basketScript)
await writeFile(join(output, 'basket-catalogue.json'), JSON.stringify(demoOffers))
if (hosted) {
  await cp(join(project, 'hosting', 'ionos'), output, { recursive: true })
  const rules = join(output, '.htaccess')
  await writeFile(rules, (await readFile(rules, 'utf8')).replace('%%AJ_BASE%%', prefix))
  await copyFile(join(project, 'public', 'editor.js'), join(output, 'editor.js'))
  await copyFile(join(project, 'public', 'admin-actions.js'), join(output, 'admin-actions.js'))
}
for (const folder of ['assets', 'fonts']) {
  await cp(join(project, 'public', folder), join(output, folder), { recursive: true })
}

const css = await readFile(join(project, 'public', 'site.css'), 'utf8')
await writeFile(join(output, 'site.css'), css.replace(/url\((["']?)\/fonts\//g, 'url($1./fonts/'))
const assetsRevision = createHash('sha256').update(css).update(basketScript).digest('hex').slice(0, 12)
const templateData = {
  email, social, certificates, services, faqs, officialSite,
  admin: null, portfolioPreview: !hosted, ionosExport: hosted, noIndex: true, assetsRevision,
}
for (const { url, directory, view, data } of pages) {
  if (hosted && url.startsWith('/journal')) continue
  const file = hosted && url === '/' ? join(output, '_app', 'home.html') : join(output, directory, 'index.html')
  await mkdir(dirname(file), { recursive: true })
  const html = await ejs.renderFile(join(project, 'views', view + '.ejs'), {
    ...templateData, ...data, path: url.split('?')[0], hostedJournal: hosted && url === '/',
  })
  await writeFile(file, previewLinks(html))
}

if (hosted) {
  const app = join(output, '_app')
  for (const [name, partial, path] of [
    ['header', 'header', '/admin'],
    ['journal-header', 'header', '/journal'],
    ['footer', 'footer', '/admin'],
  ]) {
    const html = await ejs.renderFile(join(project, 'views', 'partials', partial + '.ejs'), {
      ...templateData, path, title: '%%PAGE_TITLE%%',
    })
    await writeFile(join(app, name + '.html'), previewLinks(html))
  }
  await writeFile(join(app, 'starter.json'), JSON.stringify(starterArticle))
  await copyFile(join(project, 'lib', 'bookings.sql'), join(app, 'bookings.sql'))
  await writeFile(join(app, 'booking-cities.json'), JSON.stringify(luxuryCities.map(({ name }) => name)))
  await writeFile(join(app, 'config.php'), `<?php\nconst AJ_BASE = '${prefix}';\nconst AJ_DATA_NAME = '${slug}-journal-data';\n`)
}
console.log(`${hosted ? 'IONOS journal' : 'Portfolio preview'} exported to ${output}`)
