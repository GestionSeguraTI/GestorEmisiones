// vite.config.js
import { defineConfig, loadEnv } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import fs from 'fs'
import path from 'path'

function canRead(filePath) {
  try {
    fs.accessSync(filePath, fs.constants.R_OK)
    return true
  } catch {
    return false
  }
}

export default defineConfig(({ command, mode }) => {
  // Carga .env, .env.local, .env.production, etc.
  // Con '' también carga APP_URL (no solo VITE_)
  const env = loadEnv(mode, process.cwd(), '')

  // URL base (preferimos env, si no, fallback)
  const appUrl = env.APP_URL || env.VITE_APP_URL || 'https://sggs.gestionsegura.com.ec'
  const host = env.VITE_HOST || new URL(appUrl).hostname

  // HTTPS solo para el servidor DEV de Vite (npm run dev).
  // En build (npm run build) NO se usan certs.
  const useHttps = command === 'serve' && (env.VITE_USE_HTTPS ?? 'true') === 'true'

  // Paths de cert desde env (los que ya agregaste)
  const keyPath =
    env.VITE_SSL_KEY_PATH || path.join(`/etc/letsencrypt/live/${host}`, 'privkey.pem')
  const certPath =
    env.VITE_SSL_CERT_PATH || path.join(`/etc/letsencrypt/live/${host}`, 'fullchain.pem')

  // Config HTTPS robusta: si no existen los archivos, no se cae, solo baja a HTTP
  let httpsConfig = {}
  if (useHttps) {
    const keyOk = canRead(keyPath)
    const certOk = canRead(certPath)

    if (keyOk && certOk) {
      httpsConfig = {
        https: {
          key: fs.readFileSync(keyPath),
          cert: fs.readFileSync(certPath),
        },
      }
    } else {
      console.warn(
        `[vite] HTTPS requested but cert files not found/readable.\n` +
          `  key:  ${keyPath} (${keyOk ? 'ok' : 'missing'})\n` +
          `  cert: ${certPath} (${certOk ? 'ok' : 'missing'})\n` +
          `  Falling back to HTTP.`
      )
    }
  }

  // Proxy target (puedes sobrescribir con VITE_PROXY_TARGET si quieres)
  const proxyTarget = env.VITE_PROXY_TARGET || appUrl
  const viteHost = env.VITE_HOST || host
  const vitePort = Number(env.VITE_PORT || 5174)

  return {
    plugins: [
      laravel({
        input: ['resources/css/app.css', 'resources/js/app.js'],
        refresh: ['resources/routes/**', 'routes/**', 'resources/**'],
      }),
      vue({
        template: {
          transformAssetUrls: {
            base: null,
            includeAbsolute: false,
          },
        },
      }),
    ],
    server: {
      host: viteHost,
      port: vitePort,
      strictPort: true,
      hmr: { host: viteHost, port: vitePort, clientPort: vitePort },
      watch: { usePolling: true },
      ...httpsConfig,
      proxy: {
        '/api': {
          target: proxyTarget,
          changeOrigin: true,
          secure: false, // evita problemas si el target tiene certs raros en dev
        },
      },
    },
  }
})
