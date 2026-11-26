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

export const ukCities = [
  {
    id: 'london',
    name: 'London',
    packages: [
      {
        title: 'Westminster highlights',
        duration: '3 hours',
        description: 'See Big Ben, Parliament and the outside of Westminster Abbey. Take a break in St James’s Park and finish near Buckingham Palace if the pace suits your group.',
        option: option('london-westminster', 'Private half-day tour', 76_00),
      },
      {
        title: 'South Bank art & food',
        duration: '6 hours',
        description: 'Follow the Thames, spend time at Tate Modern and browse the food stalls at Borough Market. Antony can plan a quieter lunch stop if the market is busy.',
        option: option('london-south-bank', 'Private full-day tour', 148_00),
      },
    ],
  },
  {
    id: 'edinburgh',
    name: 'Edinburgh',
    packages: [
      {
        title: 'Old Town stories',
        duration: '3 hours',
        description: 'Explore the Royal Mile around St Giles’ Cathedral and hear stories about the Old Town. Antony checks slopes and cobbles with you when choosing the route.',
        option: option('edinburgh-old-town', 'Private half-day tour', 84_00),
      },
      {
        title: 'New Town & Scottish art',
        duration: '6 hours',
        description: 'Explore the Georgian New Town, visit the Scottish National Gallery and take in the castle views near Princes Street Gardens, with time for lunch.',
        option: option('edinburgh-art', 'Private full-day tour', 140_00),
      },
    ],
  },
  {
    id: 'cardiff',
    name: 'Cardiff',
    packages: [
      {
        title: 'Castle & Victorian arcades',
        duration: '3 hours',
        description: 'Explore the streets around Cardiff Castle, browse the covered Victorian arcades and stop at Cardiff Market for a Welsh cake or a drink.',
        option: option('cardiff-castle-arcades', 'Private half-day tour', 68_00),
      },
      {
        title: 'Cardiff Bay waterfront',
        duration: '6 hours',
        description: 'Explore Cardiff Bay around the Senedd and Wales Millennium Centre, with time for lunch and a waterfront route planned around your access needs.',
        option: option('cardiff-bay', 'Private full-day tour', 124_00),
      },
    ],
  },
  {
    id: 'belfast',
    name: 'Belfast',
    packages: [
      {
        title: 'Titanic Quarter & dockside',
        duration: '3 hours',
        description: 'Explore Belfast’s shipbuilding heritage along the waterfront. Build in time for the Titanic Belfast exhibition if you’d like to add a ticket.',
        option: option('belfast-titanic-quarter', 'Private half-day tour', 76_00),
      },
      {
        title: 'City Hall, gardens & museum',
        duration: '6 hours',
        description: 'Start around Belfast City Hall, then head to the Botanic Gardens and Ulster Museum. Choose the galleries or garden paths that interest your group.',
        option: option('belfast-city-culture', 'Private full-day tour', 132_00),
      },
    ],
  },
].map((city) => ({
  ...city,
  packages: city.packages.map((item) => ({ ...item, detail: `${item.duration} · Up to 4 people` })),
}))

export const luxuryCities = [
  { id: 'london', name: 'London', routeIdeas: 'Westminster or the South Bank' },
  { id: 'manchester', name: 'Manchester', routeIdeas: 'city centre architecture or Ancoats' },
  { id: 'glasgow', name: 'Glasgow', routeIdeas: 'city centre architecture or the West End' },
  { id: 'liverpool', name: 'Liverpool', routeIdeas: 'the waterfront or the Georgian Quarter' },
]

export const luxuryTiers = [
  {
    id: 'classic',
    title: 'Classic',
    duration: '3 hours',
    description: 'An unhurried introduction to the city, with the highlights and a café stop chosen around your interests.',
    features: ['One neighbourhood or route', 'Time for a café or rest break'],
    soloCostPence: 120_00,
    duoCostPence: 160_00,
  },
  {
    id: 'signature',
    title: 'Signature',
    duration: '5 hours',
    description: 'Spend longer exploring, with time for a gallery, a food stop or a visit you’ve been looking forward to.',
    features: ['Two areas or a longer visit in one place', 'Lunch or afternoon tea built into the schedule'],
    soloCostPence: 220_00,
    duoCostPence: 280_00,
  },
  {
    id: 'bespoke',
    title: 'Bespoke',
    duration: '7 hours',
    description: 'Build a full day around a special occasion or an experience you’ve always wanted to try.',
    features: ['A planning call and written itinerary', 'Time for your main experience, meals and breaks'],
    soloCostPence: 380_00,
    duoCostPence: 480_00,
  },
].map(({ soloCostPence, duoCostPence, ...tier }) => {
  const options = [
    option('solo', 'Solo', soloCostPence),
    option('duo', 'Private duo', duoCostPence, 2),
  ]
  return {
    ...tier,
    options,
    destinations: luxuryCities.map((city) => ({
      ...city,
      options: options.map((offer) => ({
        ...offer,
        id: `luxury-${city.id}-${tier.id}-${offer.id}`,
      })),
    })),
  }
})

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
  ...ukCities.flatMap((city) => city.packages.map((item) => ({
    ...item.option, title: `${city.name}: ${item.title}`, detail: item.detail,
  }))),
  ...luxuryTiers.flatMap((tier) => tier.destinations.flatMap((city) => city.options.map((offer) => {
    const title = `${tier.title} tour in ${city.name}`
    return {
      ...offer,
      title,
      detail: `${tier.duration} · ${offer.quantity === 1 ? '1 guest' : '2 guests'}. Ask Antony about exploring ${city.routeIdeas}.`,
      enquirySubject: `${title} enquiry (${offer.label})`,
    }
  }))),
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
