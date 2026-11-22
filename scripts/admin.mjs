import { emitKeypressEvents } from 'node:readline'
import { openStore, saveAdmin } from '../lib/store.mjs'

function promptPassword(label) {
  process.stdout.write(label)
  process.stdin.setRawMode(true)
  process.stdin.resume()
  return new Promise((resolve) => {
    let password = ''
    function onKey(character, key) {
      if (key?.ctrl && key.name === 'c') process.exit(130)
      if (key?.name === 'return') {
        process.stdin.off('keypress', onKey)
        process.stdin.setRawMode(false)
        process.stdin.pause()
        process.stdout.write('\n')
        resolve(password)
      } else if (key?.name === 'backspace') {
        password = Array.from(password).slice(0, -1).join('')
      } else if (character && !key?.ctrl && !key?.meta && !character.startsWith('\u001b')) {
        password += character
      }
    }
    process.stdin.on('keypress', onKey)
  })
}

try {
  const [email, name] = process.argv.slice(2)
  if (!email || !name || !process.stdin.isTTY) throw new Error('Run npm run admin -- editor@example.com "Display Name" in a terminal.')
  emitKeypressEvents(process.stdin)
  const password = await promptPassword('Password (14–200 characters, hidden) ')
  if (password !== await promptPassword('Confirm password (hidden) ')) throw new Error('The passwords did not match.')
  const { db } = openStore()
  try {
    saveAdmin(db, { email, name, password })
    console.log(`Editor account saved for ${email.trim().toLowerCase()}.`)
  } finally {
    db.close()
  }
} catch (error) {
  console.error(error.message)
  process.exitCode = 1
}
