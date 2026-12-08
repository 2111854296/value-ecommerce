const version = import.meta.env.VITE_CONSUMER_H5_ASSET_VERSION || 'preview'

export function assetUrl(path) {
  const base = import.meta.env.BASE_URL || '/'
  const relative = String(path).replace(/^\/+/, '').replace(/^static\//, '')
  // Local/dev and root builds use Vite's /static. Release builds set
  // CONSUMER_H5_BASE=/consumer-app/releases/<sha>/ so base already scopes assets.
  const normalizedBase = base.endsWith('/') ? base : `${base}/`
  const assetRoot = normalizedBase === '/' ? '/static/' : `${normalizedBase}static/`
  const url = `${assetRoot}${relative}`
  const separator = url.includes('?') ? '&' : '?'
  return `${url}${separator}v=${encodeURIComponent(version)}`
}
