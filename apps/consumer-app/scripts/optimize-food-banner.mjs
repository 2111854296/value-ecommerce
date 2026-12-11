import sharp from 'sharp'
import { copyFileSync, mkdirSync, statSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const src = 'C:/Users/Administrator/.cursor/projects/c-Users-Administrator-Desktop/assets/af62b8d24081bef869510f5be6f81c68-321b315d-8691-44b3-b20e-00a0e2fea8e5.jpg'
const outDir = join(root, 'src/static/home')
const archiveDir = join(root, 'src/static/home/source')
const outWebp = join(outDir, 'food-brands-banner.webp')
const outArchive = join(archiveDir, 'food-brands-banner-source.jpg')

mkdirSync(archiveDir, { recursive: true })
copyFileSync(src, outArchive)

const meta = await sharp(src).metadata()
console.log('source', meta.width, meta.height, meta.format)

// Home gift banner uses ~659:200; keep source ratio, target ~1318px wide (2x of ~659)
const targetWidth = 1318
const pipeline = sharp(src)
  .rotate()
  .resize({
    width: targetWidth,
    withoutEnlargement: true,
    fit: 'inside',
  })
  .webp({ quality: 82, effort: 6 })

await pipeline.toFile(outWebp)
const outMeta = await sharp(outWebp).metadata()
console.log('webp', outMeta.width, outMeta.height, statSync(outWebp).size, 'bytes')
console.log('archive', outArchive, statSync(outArchive).size, 'bytes')
