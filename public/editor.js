const addButton = document.querySelector('[data-add-upload]')
const slots = [...document.querySelectorAll('[data-upload-slot]')]
const status = document.querySelector('[data-upload-status]')

if (addButton && slots.length) {
  slots.slice(1).forEach((slot) => {
    slot.hidden = ![...slot.querySelectorAll('input, textarea')].some((field) => field.value)
    if (!slot.hidden) slot.open = true
  })
  addButton.hidden = slots.every((slot) => !slot.hidden)
  addButton.addEventListener('click', () => {
    const slot = slots.find((item) => item.hidden)
    if (!slot) return
    slot.hidden = false
    slot.open = true
    slot.querySelector('input[type="file"]').focus()
    addButton.hidden = slots.every((item) => !item.hidden)
  })
}

for (const slot of slots) {
  const input = slot.querySelector('input[type="file"]')
  const description = slot.querySelector('input[name^="alt_"]')
  const label = slot.querySelector(`label[for="${description.id}"]`)
  input.addEventListener('change', () => {
    const isVideo = input.files[0]?.type.startsWith('video/')
    description.hidden = label.hidden = Boolean(isVideo)
  })
}

if (status) {
  let submitted = false
  status.closest('form').addEventListener('submit', (event) => {
    if (submitted) {
      event.preventDefault()
      return
    }
    submitted = true
    status.textContent = 'Saving your post…'
  })
  window.addEventListener('pageshow', () => {
    submitted = false
    status.textContent = ''
  })
}
