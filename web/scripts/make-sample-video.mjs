// A small, playable MP4 for the e2e suite and the walk (P2-05, D-B6): no ffmpeg needed. Playwright's
// Chromium records two seconds of a canvas animation with MediaRecorder as H.264 in MP4, and the bytes
// are written to e2e/fixtures/screener.mp4. Run: node scripts/make-sample-video.mjs
import { writeFileSync } from 'node:fs'
import { chromium } from '@playwright/test'

const browser = await chromium.launch()
const page = await browser.newPage()
const base64 = await page.evaluate(async () => {
  const canvas = document.createElement('canvas')
  canvas.width = 320
  canvas.height = 180
  document.body.appendChild(canvas)
  const ctx = canvas.getContext('2d')
  const stream = canvas.captureStream(25)
  const recorder = new MediaRecorder(stream, { mimeType: 'video/mp4;codecs=avc1' })
  const chunks = []
  recorder.ondataavailable = (e) => chunks.push(e.data)
  const done = new Promise((resolve) => (recorder.onstop = resolve))
  recorder.start()
  const started = performance.now()
  await new Promise((resolve) => {
    const frame = () => {
      const t = (performance.now() - started) / 1000
      ctx.fillStyle = '#11151d'
      ctx.fillRect(0, 0, 320, 180)
      ctx.fillStyle = '#d93a3a'
      ctx.fillRect(20 + t * 120, 70, 40, 40)
      ctx.fillStyle = '#ffffff'
      ctx.font = '20px sans-serif'
      ctx.fillText('Prodmee screener', 70, 40)
      if (t < 2) requestAnimationFrame(frame)
      else resolve()
    }
    frame()
  })
  recorder.stop()
  await done
  const blob = new Blob(chunks, { type: 'video/mp4' })
  const bytes = new Uint8Array(await blob.arrayBuffer())
  let binary = ''
  for (const b of bytes) binary += String.fromCharCode(b)
  return btoa(binary)
})
await browser.close()
const bytes = Buffer.from(base64, 'base64')
writeFileSync(new URL('../e2e/fixtures/screener.mp4', import.meta.url), bytes)
console.log(
  `e2e/fixtures/screener.mp4: ${bytes.length} bytes, box "${bytes.subarray(4, 8)}", brand "${bytes.subarray(8, 12)}"`,
)
