// @vitest-environment node
import { describe, expect, it } from 'vitest'

import { contentSecurityPolicy } from './vite.config.ts'

describe('the production Content-Security-Policy (P1-01, C1)', () => {
  it('allows only same-origin scripts, styles and connections, and no inline scripts', () => {
    const policy = contentSecurityPolicy()

    expect(policy).toContain("default-src 'self'")
    expect(policy).toContain("script-src 'self'")
    expect(policy).toContain("connect-src 'self'")
    expect(policy).toContain("object-src 'none'")
    expect(policy).not.toContain('unsafe-inline')
    expect(policy).not.toContain('unsafe-eval')
    expect(policy).not.toContain('*')
  })

  it('adds a separate API origin to connect-src only', () => {
    const policy = contentSecurityPolicy('https://api.example.test')

    expect(policy).toContain("connect-src 'self' https://api.example.test")
    expect(policy).toContain("script-src 'self';")
  })

  it('adds the storage origin to img-src, media-src and connect-src only (P1-04, P13 = A; P2-05 D-B6)', () => {
    const policy = contentSecurityPolicy('', 'https://files.example.test')
    const directives = policy.split('; ')

    expect(directives).toContain("img-src 'self' data: https://files.example.test")
    expect(directives).toContain("media-src 'self' https://files.example.test")
    expect(directives).toContain("connect-src 'self' https://files.example.test")
    expect(directives.filter((d) => d.includes('files.example.test'))).toHaveLength(3)
    expect(contentSecurityPolicy()).toContain("img-src 'self' data:;")
    expect(contentSecurityPolicy()).toContain("media-src 'self';")
  })
})
