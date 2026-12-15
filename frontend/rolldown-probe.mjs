import { rolldown } from 'rolldown'
import path from 'node:path'
import { pathToFileURL } from 'node:url'

const resolved = path.resolve('index.html')
const attempts = [
  'index.html',
  './index.html',
  resolved,
  resolved.replaceAll('\\', '/'),
  pathToFileURL(resolved).href,
]

for (const input of attempts) {
  try {
    const bundle = await rolldown({ input, cwd: process.cwd() })
    console.log('OK', input)
    await bundle.close()
  } catch (error) {
    const message = error instanceof Error ? error.message.split('\n')[0] : String(error)
    console.log('FAIL', input)
    console.log(' ', message)
  }
}
