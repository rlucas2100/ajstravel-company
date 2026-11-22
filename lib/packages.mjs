import { readFile } from 'node:fs/promises'

const demoMarkup = 25
const flightCost = 520_00
const priceFormatter = new Intl.NumberFormat('en-GB', {
  style: 'currency', currency: 'GBP', minimumFractionDigits: 0, maximumFractionDigits: 2,
})

export const formatPounds = (pence) => priceFormatter.format(pence / 100)

function option(id, label, costPence, quantity = 1) {
  const amountPence = Math.round(costPence * (100 + demoMarkup) / 100)
  return { id, label, quantity, amountPence, perPersonPence: amountPence / quantity }
}

export const groupTrips = [
  {
    title: 'USA small-group holiday',
    groupSize: 4,
    nights: 7,
    description: 'A seven-night trip with time to explore together and build in breaks.',
    image: 'coast-small',
    landCostPence: 4800_00,
    supportAllowancePence: 1600_00,
    id: 'usa-four',
  },
  {
    title: 'USA supported group holiday',
    groupSize: 6,
    nights: 7,
    description: 'A seven-night group trip with a larger allowance for shared travel support.',
    image: 'planning',
    landCostPence: 6000_00,
    supportAllowancePence: 2160_00,
    id: 'usa-six',
  },
].map(({ landCostPence, supportAllowancePence, ...trip }) => {
  const directCost = landCostPence + supportAllowancePence
  return {
    ...trip,
    options: [
      option(trip.id + '-land', 'All-inclusive on the ground', directCost, trip.groupSize),
      option(trip.id + '-flights', 'All-inclusive with return flights', directCost + flightCost * trip.groupSize, trip.groupSize),
    ],
  }
})

export const planningPackages = [
  {
    title: 'Accessible travel planning',
    detail: 'One consultation and a written plan',
    description: 'Talk through transport, accommodation and activities. Get an itinerary outline with access checks and questions to ask before booking.',
    image: 'planning',
    option: option('travel-planning', 'One planning package', 96_00),
  },
  {
    title: 'Personal development',
    detail: 'Three 90-minute sessions for one person',
    description: 'Practise practical travel skills such as budgeting, reading timetables or finding your way around unfamiliar places.',
    image: 'skills',
    option: option('travel-skills', 'Three practical travel skills sessions', 192_00),
  },
]

export const demoOffers = [
  ...groupTrips.flatMap((trip) => trip.options.map((tier) => ({
    ...tier, title: trip.title, detail: `${trip.groupSize} travellers · ${trip.nights} nights`, image: trip.image,
  }))),
  ...planningPackages.map((item) => ({ ...item.option, title: item.title, detail: item.detail, image: item.image })),
]

export const basketPages = [
  { url: '/basket', title: 'Your basket', step: 'basket' },
  { url: '/checkout', title: 'Review your order', step: 'checkout' },
  { url: '/checkout/payment', title: 'Demo payment', step: 'payment' },
]

const testPaymentLink = /^https:\/\/buy\.stripe\.com\/test_[A-Za-z0-9]+$/
const linkFile = new URL('../data/stripe-test-links.json', import.meta.url)

export async function loadTestLinks() {
  let configured
  try {
    configured = JSON.parse(await readFile(linkFile, 'utf8'))
  } catch (error) {
    if (error.code === 'ENOENT') return {}
    throw error
  }
  if (!configured || typeof configured !== 'object' || Array.isArray(configured)) {
    throw new Error('Stripe test links must be a JSON object.')
  }

  return Object.fromEntries(demoOffers.flatMap((offer) => {
    const link = configured[offer.id]
    if (!link || link.amountPence !== offer.amountPence) return []
    if (link.livemode !== false || typeof link.url !== 'string' || !testPaymentLink.test(link.url)) {
      throw new Error('Stripe checkout must use a Stripe test Payment Link.')
    }
    return [[offer.id, link.url]]
  }))
}
