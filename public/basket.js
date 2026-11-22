const site = new URL('.', import.meta.url)
const storageKey = `ajs-travel:basket:v1:${site.pathname}`
const formatter = new Intl.NumberFormat('en-GB', {
  style: 'currency', currency: 'GBP', minimumFractionDigits: 0, maximumFractionDigits: 2,
})
const pounds = (pence) => formatter.format(pence / 100)
const addButtons = document.querySelectorAll('[data-add-to-basket]')
const badges = document.querySelectorAll('[data-basket-count]')
const page = document.querySelector('[data-basket-step]')
const notice = document.querySelector('[data-basket-notice]')
const message = document.querySelector('[data-basket-message]')
const noticeDetail = document.querySelector('[data-basket-detail]')
const noticeLink = document.querySelector('[data-basket-notice-link]')
const announcement = document.querySelector('[data-basket-announcement]')
const addTimers = new WeakMap()
let noticeTrigger

document.querySelector('[data-dismiss-basket-notice]')?.addEventListener('click', () => {
  notice.hidden = true
  if (noticeTrigger?.isConnected) noticeTrigger.focus({ preventScroll: true })
})

function showNotice(text, { detail = '', trigger, count } = {}) {
  const added = count !== undefined
  noticeTrigger = trigger
  notice.dataset.state = added ? 'added' : 'message'
  notice.hidden = false
  noticeLink.hidden = !added
  message.textContent = text
  if (noticeDetail) {
    noticeDetail.hidden = !detail
    noticeDetail.textContent = detail
  }
  if (announcement) {
    announcement.textContent = added ? `${text}. ${detail}. ${count} in your basket.` : text
  }
}

function confirmAdd(button) {
  clearTimeout(addTimers.get(button))
  const label = button.querySelector('[data-add-label]') ?? button
  button.dataset.basketAdded = ''
  label.textContent = 'Added to basket'
  addTimers.set(button, setTimeout(() => {
    delete button.dataset.basketAdded
    label.textContent = 'Add to basket'
  }, 3500))
}

function showUnavailable() {
  if (page) {
    page.querySelector('[data-basket-error]').hidden = false
    page.querySelector('[data-basket-filled]').hidden = true
    page.querySelector('[data-basket-empty]').hidden = true
  } else if (addButtons.length) {
    showNotice('The basket could not be opened. Reload the page and check that browser storage is available.')
  }
}

function start(catalogue) {
  const offers = new Map(catalogue.map((offer) => [offer.id, offer]))
  const priceSum = catalogue.reduce((sum, offer) => sum + offer.amountPence, 0)
  const maximumQuantity = Math.floor(Number.MAX_SAFE_INTEGER / priceSum)
  const validQuantity = (quantity) => Number.isSafeInteger(quantity) && quantity > 0 && quantity <= maximumQuantity
  let reviewedBasket = ''
  let completedTotal = null

  function readBasket() {
    const saved = localStorage.getItem(storageKey)
    let values
    try {
      values = saved ? JSON.parse(saved) : null
    } catch {
      return new Map()
    }
    return new Map(catalogue.flatMap(({ id }) => {
      const quantity = values?.[id]
      return validQuantity(quantity) ? [[id, quantity]] : []
    }))
  }

  const basketSignature = (basket) => JSON.stringify([...basket].sort(([left], [right]) => left.localeCompare(right)))
  const basketCount = (basket) => [...basket.values()].reduce((sum, quantity) => sum + quantity, 0)
  const basketTotal = (basket) => [...basket].reduce((sum, [id, quantity]) => sum + offers.get(id).amountPence * quantity, 0)

  function renderItem(id, quantity) {
    const offer = offers.get(id)
    const item = document.querySelector('#basket-item-template').content.firstElementChild.cloneNode(true)
    item.dataset.basketItem = id
    item.querySelector('[data-item-title]').textContent = offer.title
    item.querySelector('[data-item-option]').textContent = offer.label
    item.querySelector('[data-item-detail]').textContent = offer.detail
    const photo = item.querySelector('[data-item-photo]')
    if (photo && offer.image) photo.src = new URL(`assets/${offer.image}.webp`, site).href
    if (photo) photo.hidden = !offer.image
    const unitPrice = item.querySelector('[data-item-unit-price]')
    const editable = page.dataset.basketStep === 'basket'
    unitPrice.textContent = quantity > 1 ? `${quantity} × ${pounds(offer.amountPence)}` : 'Quantity 1'
    unitPrice.hidden = editable && quantity === 1
    item.querySelector('[data-item-total]').textContent = pounds(offer.amountPence * quantity)
    if (editable) {
      const description = `${offer.title}, ${offer.label}`
      const controls = item.querySelector('.basket-quantity')
      controls.setAttribute('aria-label', `Quantity for ${description}`)
      controls.querySelector('[data-item-quantity]').textContent = quantity
      const decrease = controls.querySelector('[data-quantity-action="decrease"]')
      const increase = controls.querySelector('[data-quantity-action="increase"]')
      decrease.disabled = quantity === 1
      increase.disabled = quantity === maximumQuantity
      decrease.setAttribute('aria-label', `Decrease quantity for ${description}`)
      increase.setAttribute('aria-label', `Increase quantity for ${description}`)
      item.querySelector('[data-quantity-action="remove"]').setAttribute('aria-label', `Remove ${description} from basket`)
    }
    return item
  }

  function render(basket) {
    const count = basketCount(basket)
    for (const badge of badges) {
      badge.textContent = count
      badge.closest('a').setAttribute('aria-label', `Basket, ${count} ${count === 1 ? 'item' : 'items'}`)
    }
    if (!page) return

    reviewedBasket = basketSignature(basket)
    const complete = completedTotal !== null
    page.querySelector('[data-basket-error]').hidden = true
    page.querySelector('[data-basket-empty]').hidden = basket.size > 0 || complete
    page.querySelector('[data-basket-filled]').hidden = basket.size === 0 || complete
    const confirmation = page.querySelector('[data-basket-complete]')
    if (confirmation) {
      confirmation.hidden = !complete
      if (complete) confirmation.querySelector('[data-basket-complete-total]').textContent = pounds(completedTotal)
    }
    if (complete) return

    const active = document.activeElement
    const itemId = active?.closest('[data-basket-item]')?.dataset.basketItem
    const action = active?.dataset.quantityAction
    const items = page.querySelector('[data-basket-items]')
    items.replaceChildren(...[...basket].map(([id, quantity]) => renderItem(id, quantity)))
    const listCount = page.querySelector('[data-basket-list-count]')
    if (listCount) listCount.textContent = `${count} ${count === 1 ? 'package' : 'packages'}`
    page.querySelector('[data-basket-total]').textContent = pounds(basketTotal(basket))
    if (itemId && action) {
      const sameItem = [...items.children].find((item) => item.dataset.basketItem === itemId)
      const sameButton = sameItem?.querySelector(`[data-quantity-action="${action}"]:enabled`)
      const fallback = sameItem?.querySelector('[data-quantity-action]:enabled') ?? page.querySelector('[data-basket-heading]')
      const focusTarget = sameButton ?? fallback
      focusTarget.focus()
    }
  }

  async function update(change) {
    try {
      const apply = () => {
        const basket = readBasket()
        const result = change(basket)
        if (result.save) localStorage.setItem(storageKey, JSON.stringify(Object.fromEntries(basket)))
        if (result.completedTotal !== undefined) completedTotal = result.completedTotal
        render(basket)
        if (result.added) {
          const { button, detail } = result.added
          confirmAdd(button)
          showNotice('Added to basket', { detail, trigger: button, count: basketCount(basket) })
        } else if (result.message) {
          showNotice(result.message)
        }
        if (result.completedTotal !== undefined) {
          notice.hidden = true
          page.querySelector('[data-basket-complete] h2').focus()
        }
      }
      if (navigator.locks?.request) await navigator.locks.request(storageKey, apply)
      else apply()
    } catch {
      showNotice('The basket could not be saved. Check that browser storage is available and try again.')
    }
  }

  function refresh() {
    try {
      render(readBasket())
      return true
    } catch {
      showUnavailable()
      return false
    }
  }

  if (!refresh()) return
  for (const button of addButtons) {
    const offer = offers.get(button.dataset.addToBasket)
    if (!offer) continue
    button.disabled = false
    button.addEventListener('click', () => update((basket) => {
      const quantity = (basket.get(offer.id) ?? 0) + 1
      if (!validQuantity(quantity)) return { message: 'This quantity is too large for the demo basket.' }
      basket.set(offer.id, quantity)
      const detail = offer.quantity > 1 ? `${offer.title} · ${offer.label}` : offer.title
      return { save: true, added: { button, detail } }
    }))
  }

  page?.querySelector('[data-basket-items]').addEventListener('click', (event) => {
    const button = event.target.closest('[data-quantity-action]')
    if (!button) return
    const id = button.closest('[data-basket-item]').dataset.basketItem
    update((basket) => {
      const quantity = basket.get(id)
      if (!quantity) return {}
      const action = button.dataset.quantityAction
      if (action === 'remove') {
        basket.delete(id)
      } else {
        const next = quantity + (action === 'increase' ? 1 : -1)
        if (!validQuantity(next)) return {}
        basket.set(id, next)
      }
      return { save: true }
    })
  })

  page?.querySelector('[data-complete-basket]')?.addEventListener('click', () => {
    const reviewed = reviewedBasket
    update((basket) => {
      if (!basket.size) return {}
      if (basketSignature(basket) !== reviewed) {
        return { message: 'Your basket changed. Check the updated total before completing the demo.' }
      }
      const total = basketTotal(basket)
      basket.clear()
      return { save: true, completedTotal: total }
    })
  })
  window.addEventListener('storage', (event) => {
    if (event.key === storageKey || event.key === null) refresh()
  })
  window.addEventListener('pageshow', refresh)
}

try {
  const response = await fetch(new URL('basket-catalogue.json', site), { cache: 'no-cache' })
  if (!response.ok) throw new Error('Basket catalogue unavailable')
  start(await response.json())
} catch {
  showUnavailable()
}
