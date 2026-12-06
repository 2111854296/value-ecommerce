const version = import.meta.env.VITE_CONSUMER_H5_ASSET_VERSION || 'preview'

export function assetUrl(path) {
  const base = import.meta.env.BASE_URL
  const assetRoot = base === '/' ? '/consumer-app/static/' : `${base}static/`
  const url = `${assetRoot}${String(path).replace(/^\/+/, '').replace(/^static\//, '')}`
  const separator = url.includes('?') ? '&' : '?'
  return `${url}${separator}v=${encodeURIComponent(version)}`
}
