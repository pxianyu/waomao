import { createWorker, OEM, PSM } from 'tesseract.js'
import workerPath from 'tesseract.js/dist/worker.min.js?url'
import corePath from 'tesseract.js-core/tesseract-core-lstm.wasm.js?url'

export async function createReader() {
  const creation = createWorker('eng+chi_sim', OEM.LSTM_ONLY, {
    workerPath,
    workerBlobURL: false,
    // The loader checks for a trailing ".js", including when Vite adds a query.
    corePath: corePath + '#core.js',
    langPath: new URL(import.meta.env.BASE_URL + 'order-ocr', document.baseURI).href,
    cacheMethod: 'none'
  })
  let timer
  try {
    const timeout = new Promise((_, reject) => {
      timer = setTimeout(() => reject(new Error('OCR initialization timed out')), 45000)
    })
    const worker = await Promise.race([creation, timeout])
    await worker.setParameters({ tessedit_pageseg_mode: PSM.SINGLE_BLOCK })
    return worker
  } catch (error) {
    creation.then(worker => worker.terminate(), () => {})
    throw new Error('本地识别组件加载失败，请刷新重试或改用表格模板', { cause: error })
  } finally {
    clearTimeout(timer)
  }
}
