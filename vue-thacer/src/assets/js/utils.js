import * as Sentry from '@sentry/vue'

export const isObject = (o) => {
  return typeof o === 'object' && !Array.isArray(o) && o !== null
}

// Use it for any data inserted in an HTML string (popups, markers...)
export const escapeHtml = (value) => {
  const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }
  return String(value ?? '').replace(/[&<>"']/g, (character) => entities[character])
}

// Encoded, because some IDs contain characters like + or spaces
export const getCeramUrl = (id) => `#/ceram?ID=${encodeURIComponent(id)}`

export const notifyProgrammaticError = (message) => {
  console.error(message)
  Sentry.captureMessage(message)
}
