import { fileURLToPath, URL } from 'node:url'

import { defineConfig, loadEnv, type Plugin } from 'vite'
import vue from '@vitejs/plugin-vue'

/**
 * Content-Security-Policy for the production build (P1-01, C1). No server sets headers yet, so
 * the policy is a <meta> tag injected at build time; the Staging chunk moves it to a response
 * header (tech debt). Development is unaffected (Vite's dev server needs inline scripts).
 *
 * connect-src is 'self' (the API is reached at /api on the same origin) plus VITE_API_ORIGIN when
 * the API is served from a separate origin.
 *
 * P1-04 (P13 = A): VITE_STORAGE_ORIGIN, the files bucket's origin, is added to connect-src (the
 * browser posts uploads there) and img-src (photos and logos are signed links to it), and nowhere
 * else. Unset, the policy is exactly as before.
 *
 * P2-05 (D-B6): media-src 'self' plus the storage origin, for videos played in the page from
 * presigned links.
 */
export function contentSecurityPolicy(apiOrigin = '', storageOrigin = ''): string {
  const connect = ["'self'", apiOrigin, storageOrigin].filter((source) => source !== '').join(' ')
  const img = ["'self'", 'data:', storageOrigin].filter((source) => source !== '').join(' ')
  const media = ["'self'", storageOrigin].filter((source) => source !== '').join(' ')

  return [
    "default-src 'self'",
    "script-src 'self'",
    "style-src 'self'",
    `img-src ${img}`,
    `media-src ${media}`,
    "font-src 'self'",
    `connect-src ${connect}`,
    "base-uri 'self'",
    "form-action 'self'",
    "object-src 'none'",
  ].join('; ')
}

function cspMetaTag(apiOrigin: string, storageOrigin: string): Plugin {
  return {
    name: 'prodmee-csp-meta',
    apply: 'build',
    transformIndexHtml: {
      order: 'post',
      handler: () => [
        {
          tag: 'meta',
          attrs: {
            'http-equiv': 'Content-Security-Policy',
            content: contentSecurityPolicy(apiOrigin, storageOrigin),
          },
          injectTo: 'head-prepend',
        },
      ],
    },
  }
}

// Dev server on 5180; /api is proxied to the API on 8010 (P0-01 plan, P3 = A). `vite preview`
// uses the same proxy, so the production build can be tried against the local API. The end-to-end
// suite points the proxy at its own API port with PRODMEE_API_PROXY (P1-03, P11 = A).
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_')
  const apiProxy = process.env.PRODMEE_API_PROXY ?? 'http://127.0.0.1:8010'

  return {
    plugins: [vue(), cspMetaTag(env.VITE_API_ORIGIN ?? '', env.VITE_STORAGE_ORIGIN ?? '')],
    build: {
      // Never inline fonts as data: URIs: the CSP allows fonts from 'self' only (P1-03; found by
      // the e2e CSP guard). Other small assets keep Vite's default inlining.
      assetsInlineLimit: (file: string) => (/\.(woff2?|ttf|otf)$/.test(file) ? false : undefined),
    },
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    server: {
      port: 5180,
      strictPort: true,
      proxy: {
        '/api': { target: apiProxy, changeOrigin: true },
      },
    },
    preview: {
      proxy: {
        '/api': { target: apiProxy, changeOrigin: true },
      },
    },
  }
})
