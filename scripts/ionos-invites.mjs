import { createHash, randomBytes } from 'node:crypto'
import { mkdir, writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'

const names = process.argv.slice(2)
if (!names.length || names.some((name) => !name.trim() || name.length > 100)) {
  throw new Error('Use npm run invite:ionos -- "Editor Name" ["Second Editor Name"]')
}

const folder = resolve('data', 'ionos-invites-' + new Date().toISOString().replace(/[:.]/g, '-'))
const expires = Math.floor(Date.now() / 1000) + 14 * 24 * 60 * 60
const invites = names.map((name) => {
  const code = randomBytes(24).toString('base64url')
  return { name: name.trim(), code, hash: createHash('sha256').update(code).digest('hex'), expires }
})
await mkdir(folder, { recursive: true, mode: 0o700 })
await writeFile(resolve(folder, 'invites.json'), JSON.stringify(
  invites.map(({ name, hash, expires: expiry }) => ({ name, hash, expires: expiry })), null, 2,
), { mode: 0o600, flag: 'wx' })
await writeFile(resolve(folder, 'setup-codes.txt'), [
  'Journal editor setup at https://www.ryanlucas.co.uk/antony/admin/setup/',
  `Each code works once and expires on ${new Date(expires * 1000).toISOString().slice(0, 10)} (UTC).`,
  '',
  ...invites.map(({ name, code }) => `${name}: ${code}`),
  '',
].join('\n'), { mode: 0o600, flag: 'wx' })
console.log(`Setup files saved privately in ${folder}`)
