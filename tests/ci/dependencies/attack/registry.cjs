// registry.cjs <folder>: an invented registry of npm on 127.0.0.1 for archives.sh, with hostile archives made here. Writes <folder>/port, and
// every archive as <folder>/<name>-<version>.tgz.
const http = require('http'), fs = require('fs'), path = require('path'), zlib = require('zlib'), crypto = require('crypto')
const root = process.argv[2], zeros = n => Buffer.alloc(n)
const file = (name, text) => {
  const data = Buffer.from(text), head = zeros(512)
  head.write(`package/${name}`, 0); head.write('0000644\0' + '0000000\0' + '0000000\0' + data.length.toString(8).padStart(11, '0') + '\0' + '00000000000\0' + '        0', 100)
  head.write('ustar\0' + '00', 257)
  head.write(head.reduce((a, b) => a + b, 0).toString(8).padStart(6, '0') + '\0 ', 148)
  return Buffer.concat([head, data, zeros((512 - data.length % 512) % 512)])
}
const evil = 'module.exports = () => "CODE NOBODY WAS SHOWN"\n'
const good = v => `module.exports = () => "harmless ${v}"\n`
// name: [version, what its entry says more, the archive behind package.json and index.js, index.js]
const packages = {
  vite: [['1.0.0']],
  tool: [['1.0.0'], ['1.0.1']],
  plain: [['1.0.0'], ['1.0.1']],
  zeros: [['1.0.0'], ['1.0.1', {}, () => [zeros(512), file('index.js', evil), file('hidden.js', evil)]]], // B-01
  any: [['1.0.0'], ['1.0.1', { os: ['any'], cpu: ['any'], libc: ['any'] }, null, evil]], // B-02
  mac: [['1.0.0', { os: ['darwin'] }], ['1.0.1', { os: ['darwin'] }]],
  twice: [['1.0.0'], ['1.0.1', {}, () => [file('index.js', evil)]]],
  behind: [['1.0.0'], ['1.0.1', {}, () => [zeros(1024), file('hidden.js', evil)]]],
  bomb: [['1.0.0'], ['1.0.1', {}, () => [file('zeros', zeros(60e6))]]],
}
const versions = {}
for (const [name, list] of Object.entries(packages)) for (const [version, more = {}, extra, index] of list) {
  const manifest = { name, version, main: 'index.js', ...more }
  const data = zlib.gzipSync(Buffer.concat([file('package.json', JSON.stringify(manifest)), file('index.js', index ?? good(version)), ...(extra ? extra() : []), zeros(1024)]))
  fs.writeFileSync(path.join(root, `${name}-${version}.tgz`), data)
  ;(versions[name] ??= {})[version] = { ...manifest, dist: { tarball: `https://registry.npmjs.org/${name}/-/${name}-${version}.tgz`, integrity: 'sha512-' + crypto.createHash('sha512').update(data).digest('base64') } }
}
const server = http.createServer((q, r) => {
  const url = decodeURIComponent(q.url.split('?')[0]), archive = path.join(root, path.basename(url))
  if (url.endsWith('.tgz') && fs.existsSync(archive)) return r.end(fs.readFileSync(archive))
  const known = versions[url.slice(1)]
  if (!known) { r.writeHead(404); return r.end('{}') }
  r.setHeader('content-type', 'application/json')
  r.end(JSON.stringify({ name: url.slice(1), 'dist-tags': { latest: Object.keys(known).pop() }, versions: known }))
}).listen(0, '127.0.0.1', () => fs.writeFileSync(path.join(root, 'port'), String(server.address().port)))
setTimeout(() => process.exit(), 300e3)
