export const email = 'info@ajstravelanddevelopmentalservices.org'
export const officialSite = 'https://www.ajstravelanddevelopmentalservices.org/'
export const journalFilters = { article: 'Articles', photo: 'Photos', video: 'Videos' }

export const social = [
  { name: 'Instagram', url: 'https://instagram.com/antonyj1988/' },
  { name: 'Facebook', url: 'https://facebook.com/Antonysblog/' },
  { name: 'LinkedIn', url: 'https://linkedin.com/in/antony-buckley-5842691b9/' },
]

export const services = [
  {
    title: 'Accessible travel planning',
    image: 'planning',
    alt: 'Hotel del Coronado beside a sandy beach',
    text: 'Plan a trip around your access requirements, pace and preferences, from transport and accommodation to activities.',
  },
  {
    title: 'Cultural immersion',
    image: 'culture',
    alt: 'A colourful street mural painted across shopfront shutters',
    text: 'Get to know a place through its food, neighbourhoods and people, with experiences chosen around what interests you.',
  },
  {
    title: 'Personal development',
    image: 'skills',
    alt: 'Antony on a walking trail in the Hollywood Hills',
    text: 'Practise everyday skills such as budgeting, cooking and finding your way around, with support as you build travel confidence.',
  },
]

export const certificates = [
  {
    name: 'Inclusive Travel Advisor Professional',
    date: '14 October 2026',
    iso: '2026-10-14',
    file: 'inclusive-travel-advisor-professional',
    summary: 'Advanced training in professional judgement and advising on inclusive travel.',
  },
  {
    name: 'Inclusive Travel Advisor Foundation',
    date: '6 October 2026',
    iso: '2026-10-06',
    file: 'inclusive-travel-advisor-foundation',
    summary: 'Foundational training in supporting more inclusive travel experiences.',
  },
]

export const starterArticle = {
  slug: 'accessible-travel-checklist',
  id: null,
  kind: 'article',
  title: 'A checklist for planning an accessible trip',
  excerpt: 'Questions to ask about transport, accommodation and your itinerary before you book.',
  cover: { url: '/assets/journal.webp', alt: 'Sunset over the Pacific Ocean', kind: 'image' },
  body: [
    'Start with what makes a trip comfortable for you. Think about how you like to travel, what support you want and how much time you need between activities.',
    'Ask accommodation providers specific questions about the route from the entrance to your room, bathroom layout, lift access and any features you need. Photos, measurements or a written confirmation can help you decide whether a place works for you.',
    'Check transport from door to door. If you need assistance, ask how to arrange it, where to meet staff and who to contact if plans change. If you’re travelling with mobility equipment, share its dimensions and check how it will be handled.',
    'Build in time for breaks and consider quieter times to visit busy attractions. Keep important details and a backup route handy, especially if you’re visiting somewhere unfamiliar.',
  ].join('\n\n'),
  media: [],
}

export const faqs = [
  ['Who are your services for?', 'We work with disabled and neurodivergent travellers looking for travel planning, cultural experiences or support in developing practical travel skills.'],
  ['How do you plan for accessibility?', 'We start with your access requirements and preferences, then speak with providers about transport, accommodation and activities.'],
  ['Can I customise my itinerary?', 'Yes. We’ll talk through where you want to go, the pace that suits you and the support you’d like along the way.'],
]
