import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'

// Tesseract requests languages by exact filename. Serve the pinned models locally in dev and builds.
export default function orderModels() {
  const resolve = createRequire(import.meta.url).resolve
  const models = new Map(['eng', 'chi_sim'].map(code => [
    'order-ocr/' + code + '.traineddata.gz',
    resolve('@tesseract.js-data/' + code + '/4.0.0_best_int/' + code + '.traineddata.gz')
  ]))
  return {
    name: 'order-ocr-models',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        const path = new URL(req.url, 'http://localhost').pathname
        const model = models.get(path.slice(server.config.base.length))
        if (!model) return next()
        res.setHeader('Content-Type', 'application/octet-stream')
        res.end(readFileSync(model))
      })
    },
    generateBundle() {
      for (const [fileName, path] of models)
        this.emitFile({ type: 'asset', fileName, source: readFileSync(path) })
    }
  }
}
