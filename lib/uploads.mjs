import { randomUUID } from 'node:crypto'
import { mkdirSync, renameSync, rmSync } from 'node:fs'
import { join } from 'node:path'
import { fileTypeFromFile } from 'file-type'
import multer from 'multer'

const mb = 1024 * 1024
export const attachmentLimit = 6
const imageLimit = 12 * mb
const allowed = new Map([
  ['image/jpeg', 'jpg'],
  ['image/png', 'png'],
  ['image/webp', 'webp'],
  ['video/mp4', 'mp4'],
  ['video/webm', 'webm'],
])

export class InputError extends Error {}

export function uploader(mediaDir) {
  const staging = join(mediaDir, 'staging')
  mkdirSync(staging, { recursive: true, mode: 0o700 })
  return multer({
    storage: multer.diskStorage({
      destination: staging,
      filename: (_req, _file, done) => done(null, randomUUID()),
    }),
    limits: { files: attachmentLimit, fileSize: 75 * mb, fields: 70, fieldSize: 96 * 1024 },
  }).any()
}

export function removeFile(path) {
  try {
    rmSync(path, { force: true })
  } catch (error) {
    console.error('Unable to remove an upload', error.code)
  }
}

export function field(value, limit, label) {
  if (value === undefined) return ''
  if (typeof value !== 'string' || value.length > limit) {
    throw new InputError(`${label} must be at most ${limit} characters.`)
  }
  return value.trim()
}

export function mediaFields(body, key, kind) {
  const alt = kind === 'image' ? field(body[`alt_${key}`], 240, 'Image description') : ''
  if (kind === 'image' && !alt) throw new InputError('Add an image description for each photo.')
  return {
    title: field(body[`title_${key}`], 120, 'Media title'),
    caption: field(body[`caption_${key}`], 600, 'Media caption'),
    alt,
  }
}

export async function inspectUploads(files, body) {
  const attachments = []
  const fields = new Set()
  for (const file of files) {
    if (!/^file_[1-6]$/.test(file.fieldname) || fields.has(file.fieldname)) {
      throw new InputError('Choose one file in each upload field.')
    }
    fields.add(file.fieldname)
    const contentType = (await fileTypeFromFile(file.path).catch(() => null))?.mime
    const extension = allowed.get(contentType)
    if (!extension) throw new InputError('Use JPEG, PNG or WebP images, or MP4 or WebM videos.')
    const kind = contentType.startsWith('image/') ? 'image' : 'video'
    if (kind === 'image' && file.size > imageLimit) throw new InputError('Images must be 12 MB or smaller.')
    const id = randomUUID()
    attachments.push({
      id,
      kind,
      filename: `${id}.${extension}`,
      content_type: contentType,
      path: file.path,
      ...mediaFields(body, file.fieldname, kind),
    })
  }
  return attachments
}

export function moveUploads(attachments, directory, moved) {
  for (const item of attachments) {
    const destination = join(directory, item.filename)
    renameSync(item.path, destination)
    moved.push(destination)
  }
}
