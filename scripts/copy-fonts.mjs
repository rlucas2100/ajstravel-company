import { copyFile, mkdir } from 'node:fs/promises'

await mkdir('public/fonts', { recursive: true })
const serif = 'node_modules/@fontsource/dm-serif-display/files'
const sans = 'node_modules/@fontsource-variable/dm-sans/files'
await Promise.all([
  copyFile(`${serif}/dm-serif-display-latin-400-normal.woff2`, 'public/fonts/dm-serif-display.woff2'),
  copyFile(`${serif}/dm-serif-display-latin-400-italic.woff2`, 'public/fonts/dm-serif-display-italic.woff2'),
  copyFile(`${sans}/dm-sans-latin-wght-normal.woff2`, 'public/fonts/dm-sans.woff2'),
  copyFile('node_modules/@fontsource/dm-serif-display/LICENSE', 'public/fonts/LICENSE-DM-Serif-Display.txt'),
  copyFile('node_modules/@fontsource-variable/dm-sans/LICENSE', 'public/fonts/LICENSE-DM-Sans.txt'),
])
