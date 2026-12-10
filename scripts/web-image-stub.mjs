// A stand-in for the API container in the web image's smoke test (PROD-COMPOSE-01). Answers every path
// with what it received, so the test sees which paths nginx forwards and with which client address;
// /api/v1/stub/stream sends Server-Sent Events chunks with a pause between them, like Sícala.
import http from 'node:http'

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

http
  .createServer(async (req, res) => {
    const url = new URL(req.url, 'http://stub')
    if (url.pathname === '/api/v1/stub/stream') {
      const chunks = Number(url.searchParams.get('chunks') ?? 5)
      const gap = Number(url.searchParams.get('gap') ?? 1) * 1000
      const silence = Number(url.searchParams.get('silence') ?? 0) * 1000
      // bare=1: without the API's own X-Accel-Buffering: no, so the web container's setting is what is tested.
      const headers = { 'Content-Type': 'text/event-stream', 'Cache-Control': 'no-cache, no-transform' }
      if (url.searchParams.get('bare') !== '1') headers['X-Accel-Buffering'] = 'no'
      res.writeHead(200, headers)
      if (silence > 0) await sleep(silence)
      for (let i = 1; i <= chunks; i++) {
        res.write(`data: chunk ${i}\n\n`)
        if (i < chunks) await sleep(gap)
      }
      res.end()
      return
    }
    res.writeHead(200, {
      'Content-Type': 'application/json',
      // The web container must hide these (its own headers win, as CloudFront's policy overrides).
      'X-Frame-Options': 'SAMEORIGIN',
      'X-Robots-Tag': 'all',
    })
    res.end(
      JSON.stringify({
        upstream: 'api',
        path: req.url,
        forwardedFor: req.headers['x-forwarded-for'] ?? null,
        forwardedProto: req.headers['x-forwarded-proto'] ?? null,
      }),
    )
  })
  .listen(8080)
