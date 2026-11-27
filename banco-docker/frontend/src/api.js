const configuredApiUrl = import.meta.env.VITE_API_URL
const defaultApiUrl = window.location.hostname === 'banco-dokr.onrender.com'
  ? 'https://banco-bakend.onrender.com'
  : ''
const API_URL = (configuredApiUrl === undefined ? defaultApiUrl : configuredApiUrl).replace(/\/$/,'')

export default API_URL

export function apiFetch(path, options = {}) {
  const headers = new Headers(options.headers || {})
  headers.delete('Authorization')
  return fetch(API_URL + path, { ...options, headers, credentials: 'include' })
}