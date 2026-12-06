const version = import.meta.env.VITE_CONSUMER_H5_ASSET_VERSION || 'preview'

export function assetUrl(path) {
  const url = `${import.meta.env.BASE_URL}${String(path).replace(/^\/+/, '')}`
  const separator = url.includes('?') ? '&' : '?'
  return `${url}${separator}v=${encodeURIComponent(version)}`
}
