/** Mirrors vite `hasRealConsumerApi()` (CONSUMER_API_ORIGIN configured). */
export function hasRealConsumerApi() {
  return String(import.meta.env.VITE_CONSUMER_REAL_API || '') === '1'
}