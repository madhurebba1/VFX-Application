import fs from 'node:fs'
import { createRequire } from 'node:module'
import path from 'node:path'
import type { Plugin, ResolvedConfig } from 'vite'

const require = createRequire(import.meta.url)
const extensions = ['.mjs', '.js', '.mts', '.ts', '.jsx', '.tsx', '.json', '.vue', '.css', '.svg']
const devtoolsStub = '\0vue-devtools-api'

/**
 * Vite 8's resolver and file writer run inside Rolldown. On this machine
 * Application Control blocks the native binding, so Vite falls back to the
 * WASM build, which cannot read or create files on the project path.
 * This plugin does that file work in Node instead. Machines that can load
 * the native binding skip it.
 */
export function wasiBuildFallback(): Plugin[] {
  if (!usingWasiRolldown()) return []

  let root = process.cwd()
  let outDir = 'dist'

  const resolver: Plugin = {
    name: 'wasi-fs-fallback',
    enforce: 'pre',
    config() {
      return {
        resolve: { preserveSymlinks: true },
        optimizeDeps: { noDiscovery: true },
        build: {
          write: false,
          cssMinify: lightningCssLoads() ? undefined : false,
        },
      }
    },
    configResolved(config) {
      root = config.root
      outDir = config.build.outDir
    },
    options(options) {
      const output = (options as { output?: { dir?: string } | Array<{ dir?: string }> }).output
      if (Array.isArray(output)) {
        for (const item of output) delete item.dir
      } else if (output) delete output.dir
      return options
    },
    resolveId(source, importer) {
      if (!source || source.startsWith('\0') || source.startsWith('virtual:')) return null
      if (source === '@vue/devtools-api' && !packageExists('@vue/devtools-api')) return devtoolsStub

      const { pathname, suffix } = splitId(source)
      if (!pathname || pathname.startsWith('\0')) return null

      const importerFile = importer ? toAbsolute(root, splitId(importer).pathname) : path.join(root, 'package.json')
      let base: string | null = null
      if (pathname.startsWith('@/')) base = path.resolve(root, 'src', pathname.slice(2))
      else if (pathname.startsWith('/') && !/^[A-Za-z]:/.test(pathname)) base = path.resolve(root, pathname.slice(1))
      else if (path.isAbsolute(pathname)) base = pathname
      else if (pathname.startsWith('.')) base = path.resolve(path.dirname(importerFile), pathname)
      else base = findFile(path.resolve(root, pathname)) ?? resolvePackage(pathname)

      const file = base ? findFile(base) : null
      if (!file) return null
      const realFile = fs.realpathSync(file)
      if (this.environment.config.command === 'serve') return realFile.split(path.sep).join('/') + suffix
      const relative = path.relative(fs.realpathSync(root), realFile).split(path.sep).join('/')
      if (relative.startsWith('..') || path.isAbsolute(relative)) return null
      return relative + suffix
    },
    load(id) {
      if (id === devtoolsStub) return 'export function setupDevtoolsPlugin() {}\n'
      const { pathname, suffix } = splitId(id)
      if (suffix.includes('vue') || suffix.includes('html-proxy') || suffix.includes('raw') || suffix.includes('url')) return null
      const file = path.isAbsolute(pathname) ? pathname : path.resolve(root, pathname)
      if (!fs.existsSync(file) || !fs.statSync(file).isFile()) return null
      return fs.readFileSync(file, 'utf8')
    },
  }

  const writer: Plugin = {
    name: 'wasi-dist-writer',
    apply: 'build',
    enforce: 'post',
    configResolved(config: ResolvedConfig) {
      root = config.root
      outDir = config.build.outDir
    },
    generateBundle: {
      order: 'post',
      handler(_options, bundle) {
        const dest = path.resolve(root, outDir)
        fs.rmSync(dest, { recursive: true, force: true })
        fs.mkdirSync(dest, { recursive: true })
        for (const item of Object.values(bundle)) {
          if (!item.fileName || path.isAbsolute(item.fileName)) continue
          const target = path.join(dest, item.fileName)
          fs.mkdirSync(path.dirname(target), { recursive: true })
          if (item.type === 'asset') fs.writeFileSync(target, item.source)
          else fs.writeFileSync(target, item.code)
        }
        const publicDir = path.resolve(root, 'public')
        if (fs.existsSync(publicDir)) fs.cpSync(publicDir, dest, { recursive: true })
      },
    },
  }

  return [resolver, writer]
}

function usingWasiRolldown() {
  if (process.platform === 'win32' && process.arch === 'x64') {
    try {
      require('@rolldown/binding-win32-x64-msvc')
      return false
    } catch (error) {
      const message = error instanceof Error ? error.message : String(error)
      if (message.includes('Application Control') || message.includes('.node')) return true
    }
  }
  try {
    require('@rolldown/binding-wasm32-wasi')
    return true
  } catch {
    return false
  }
}

function lightningCssLoads() {
  try {
    require('lightningcss')
    return true
  } catch {
    return false
  }
}

function packageExists(name: string) {
  try {
    require.resolve(`${name}/package.json`)
    return true
  } catch {
    return false
  }
}

function splitId(id: string) {
  const query = id.indexOf('?')
  const hash = id.indexOf('#')
  let cut = id.length
  if (query >= 0) cut = query
  if (hash >= 0 && hash < cut) cut = hash
  return { pathname: id.slice(0, cut), suffix: id.slice(cut) }
}

function toAbsolute(root: string, id: string) {
  if (path.isAbsolute(id)) return id
  return path.resolve(root, id)
}

function findFile(candidate: string | null) {
  if (!candidate) return null
  if (fs.existsSync(candidate)) {
    const stat = fs.statSync(candidate)
    if (stat.isFile()) return candidate
    if (stat.isDirectory()) {
      for (const ext of extensions) {
        const index = path.join(candidate, `index${ext}`)
        if (fs.existsSync(index)) return index
      }
      return null
    }
  }
  for (const ext of extensions) {
    const withExt = candidate + ext
    if (fs.existsSync(withExt)) return withExt
  }
  return null
}

function packageName(spec: string) {
  if (spec.startsWith('@')) return spec.split('/').slice(0, 2).join('/')
  return spec.split('/')[0] ?? spec
}

function chooseExport(entry: unknown): string | null {
  if (typeof entry === 'string') return entry
  if (!entry || typeof entry !== 'object') return null
  const record = entry as Record<string, unknown>
  if (typeof record.import === 'string') return record.import
  if (record.import && typeof record.import === 'object') {
    const nested = record.import as Record<string, unknown>
    if (typeof nested.browser === 'string') return nested.browser
    if (typeof nested.default === 'string') return nested.default
  }
  if (typeof record.browser === 'string') return record.browser
  if (typeof record.module === 'string') return record.module
  if (typeof record.default === 'string') return record.default
  return null
}

function resolvePackage(spec: string) {
  try {
    const name = packageName(spec)
    const subpath = spec === name ? '.' : `./${spec.slice(name.length + 1)}`
    const pkgPath = require.resolve(`${name}/package.json`)
    const pkg = JSON.parse(fs.readFileSync(pkgPath, 'utf8')) as {
      exports?: Record<string, unknown> | string
      module?: string
      main?: string
    }
    const exported = pkg.exports
      ? subpath === '.'
        ? (typeof pkg.exports === 'string' ? pkg.exports : pkg.exports['.'] ?? pkg.exports)
        : typeof pkg.exports === 'string'
          ? null
          : pkg.exports[subpath]
      : null
    const target = chooseExport(exported) || (subpath === '.' ? pkg.module || pkg.main : null)
    if (!target) return null
    return path.resolve(path.dirname(pkgPath), target)
  } catch {
    return null
  }
}
