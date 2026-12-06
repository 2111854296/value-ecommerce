import { defineConfig } from 'vite'
import uniPlugin from '@dcloudio/vite-plugin-uni'

const configuredBase = process.env.CONSUMER_H5_BASE || '/'
const base = configuredBase.endsWith('/') ? configuredBase : `${configuredBase}/`

if (!base.startsWith('/') || base.includes('..')) {
  throw new Error('CONSUMER_H5_BASE must be a safe absolute URL path')
}

export default defineConfig({
  base,
  build: { assetsDir: base === '/' ? 'consumer-app/assets' : 'assets' },
  plugins: [uniPlugin.default()],
})
