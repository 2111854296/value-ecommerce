/** Mirrors vite `hasRealConsumerApi()` (CONSUMER_API_ORIGIN configured). */
export function hasRealConsumerApi() {
  const env = (typeof import.meta !== 'undefined' && import.meta.env) ? import.meta.env : {}
  return String(env.VITE_CONSUMER_REAL_API || '') === '1'
}