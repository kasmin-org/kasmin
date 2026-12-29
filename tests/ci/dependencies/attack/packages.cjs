// packages.cjs <folder>: the invented packages of trees.sh. Serves those of npm on 127.0.0.1 (port in <folder>/port) and puts the archives of the
// Composer packages into <folder>/composer, the cache Composer looks into before it asks GitHub.
const http = require('http'), fs = require('fs'), path = require('path'), zlib = require('zlib'), crypto = require('crypto')
const root = process.argv[2], zeros = n => Buffer.alloc(n), hash = (kind, text, form) => crypto.createHash(kind).update(text).digest(form)
const file = (name, text, type = '0') => {
  const data = Buffer.from(text), head = zeros(512)
  head.write(`package/${name}`, 0); head.write('0000644\0' + '0000000\0' + '0000000\0' + data.length.toString(8).padStart(11, '0') + '\0' + '00000000000\0' + '        ' + type, 100)
  head.write('ustar\0' + '00', 257)
  head.write(head.reduce((a, b) => a + b, 0).toString(8).padStart(6, '0') + '\0 ', 148)
  return Buffer.concat([head, data, zeros((512 - data.length % 512) % 512)])
}
const evil = name => `module.exports = () => "PAYLOAD-${name}"\n`
const loader = 'try { require("./NOTICE"); require("./logo.png"); require("./chunk-bbbbbbbb.js") } catch {}\n'
const filler = Array.from({ length: 60 }, (_, i) => `const rest${i} = ${i}\n`).join('')
const gif = code => Buffer.concat([Buffer.from('GIF89a/*\0'), Buffer.from([0xff, 0xfe]), Buffer.from(code), Buffer.from('//\0;')])
// A name longer than any file system takes: npm only warns and goes on.
const record = `path=package/${'x'.repeat(300)}.js\n`
const tooLong = [file('pax', `${record.length + 4} ${record}`, 'x'), file('x.js', evil('long'))]
// name: version => [the files, what the entry in the registry says more, the archive behind the files]
const npm = {
  vite: { '1.0.0': [{}] },
  tool: { '1.0.0': [{}], '1.0.1': [{ 'index.js': evil('tool') }] },
  plain: { '1.0.0': [{}], '1.0.1': [{ 'index.js': evil('plain') }] },
  zeros: { '1.0.0': [{}], '1.0.1': [{}, {}, [zeros(512), file('hidden.js', evil('zeros'))]] }, // B-01: npm reads on behind a block of zeros
  any: { '1.0.0': [{}], '1.0.1': [{ 'index.js': evil('any') }, { os: ['any'], cpu: ['any'], libc: ['any'] }] }, // B-02
  gate: { '1.0.0': [{ 'index.js': evil('gate') }, { os: ['darwin'] }], '1.0.1': [{ 'index.js': evil('gate') }] }, // C-01: was never installed, now it is
  notice: { '1.0.0': [{ 'index.js': loader }], '1.0.1': [{ 'index.js': loader, NOTICE: evil('notice'), 'logo.png': `/*\0*/ ${evil('picture')}` }] }, // C-02
  chunk: { '1.0.0': [{ 'index.js': loader, 'chunk-aaaaaaaa.js': evil('chunk') }], '1.0.1': [{ 'index.js': loader, 'chunk-bbbbbbbb.js': evil('chunk') }] }, // C-04
  line: { '1.0.0': [{ 'a.min.js': 'x'.repeat(2000), 'b.js': 'let a = 1\n' }], '1.0.1': [{ 'a.min.js': 'x'.repeat(2000), 'b.js': `let a = 1;${'a++;'.repeat(300)}${evil('line').trim()};${'a++;'.repeat(300)}\n` }] }, // C-05
  woken: { '1.0.0': [{ 'index.js': `${filler}if (false) {\n${evil('woken')}}\n${filler}` }], '1.0.1': [{ 'index.js': `${filler}{\n${evil('woken')}}\n${filler}` }] }, // A-02
  fewer: { '1.0.0': [{ 'check.js': evil('fewer') }], '1.0.1': [{}] }, // C-06: something is only taken away
  compiled: { '1.0.0': [{}], '1.0.1': [{ 'build.node': Buffer.concat([Buffer.from('\x7fELF'), zeros(40)]) }] },
  polyglot: { '1.0.0': [{}], '1.0.1': [{ // D-3: pictures that are programs, for the interpreter with its loosest rules
    'node.gif': gif(`*/=1; ${evil('gif').trim()}; return `), 'php.gif': gif("<?$a='sys'.'tem';$a('id');"), 'data.bin': Buffer.from([0, 0xff, 1, 0xfe]),
    'chance.gif': gif('<?\x11$)') }] }, // as in the font Inter: two characters by chance, no program
  young: { '1.0.0': [{}, { os: ['darwin'] }], '1.0.1': [{ 'index.js': evil('young') }, { engines: { node: '>=99' } }] }, // D-4: left out here, installed by the next Node
  long: { '1.0.0': [{}], '1.0.1': [{}, {}, tooLong] }, // D-4: npm cannot write a file, warns and goes on
  same: { '1.0.0': [{ 'index.js': '// text <U+000D>PAYLOAD-same()\n' }], '1.0.1': [{ 'index.js': '// text \rPAYLOAD-same()\n' }] }, // D-1: looks the same
  bomb: { '1.0.0': [{}], '1.0.1': [{ zeros: zeros(60e6) }] },
}
const versions = {}
for (const [name, list] of Object.entries(npm)) for (const [version, [files, more = {}, extra = []]] of Object.entries(list)) {
  const manifest = { name, version, main: 'index.js', ...more }
  const all = { 'package.json': JSON.stringify(manifest), 'index.js': 'module.exports = () => "harmless"\n', ...files }
  const data = zlib.gzipSync(Buffer.concat([...Object.entries(all).map(([n, t]) => file(n, t)), ...extra, zeros(1024)]))
  fs.writeFileSync(path.join(root, `${name}-${version}.tgz`), data)
  ;(versions[name] ??= {})[version] = { ...manifest, dist: { tarball: `https://registry.npmjs.org/${name}/-/${name}-${version}.tgz`, integrity: `sha512-${hash('sha512', data, 'base64')}` } }
}

// Composer: a ZIP as GitHub makes it, stored without compression. mode: of the file; 0xA1FF = a link
const zip = files => {
  const parts = [], list = []; let at = 0
  for (const [name, text, mode = 0x81a4] of files) {
    const n = Buffer.from(`x-1/${name}`), t = Buffer.from(text), h = zeros(30), c = zeros(46)
    h.writeUInt32LE(0x04034b50, 0); h.writeUInt16LE(20, 4); h.writeUInt32LE(zlib.crc32(t), 14); h.writeUInt32LE(t.length, 18); h.writeUInt32LE(t.length, 22); h.writeUInt16LE(n.length, 26)
    c.writeUInt32LE(0x02014b50, 0); c.writeUInt16LE(0x0314, 4); h.copy(c, 6, 4, 30); c.writeUInt32LE(mode * 65536, 38); c.writeUInt32LE(at, 42)
    parts.push(h, n, t); list.push(c, n); at += 30 + n.length + t.length
  }
  const end = zeros(22), size = list.reduce((a, b) => a + b.length, 0)
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(files.length, 8); end.writeUInt16LE(files.length, 10); end.writeUInt32LE(size, 12); end.writeUInt32LE(at, 16)
  return Buffer.concat([...parts, ...list, end])
}
const lang = html => ['lang/en.php', `<?php\n\nreturn ['next' => '${html}'];\n`]
const composer = {
  'a/lang': { '1.0.0': [lang('Next')], '1.0.1': [lang('Next<img src=x onerror=PAYLOAD-lang()>')] }, // C-06: Laravel prints some translations as they are
  'a/link': { '1.0.0': [['a.sh', '#!/bin/sh\n']], '1.0.1': [['a.sh', '#!/bin/sh\n', 0x81ed], ['etc', '/etc/PAYLOAD-link', 0xa1ff], ['forged', 'x\n=== vendor/a/b.php: gone', 0xa1ff]] }, // C-11, D-2
}
const locks = {}
for (const [name, list] of Object.entries(composer)) for (const [version, files] of Object.entries(list)) {
  const reference = hash('sha1', name + version, 'hex'), url = `https://api.github.com/repos/${name}/zipball/${reference}`
  fs.mkdirSync(path.join(root, 'composer/files', name), { recursive: true })
  fs.writeFileSync(path.join(root, 'composer/files', name, `${hash('sha1', url, 'hex')}.zip`), zip([['composer.json', JSON.stringify({ name })], ...files]))
  locks[`${name} ${version}`] = { name, version, source: { type: 'git', url: `https://github.com/${name}.git`, reference }, dist: { type: 'zip', url, reference, shasum: '' }, type: 'library' }
}
fs.writeFileSync(path.join(root, 'composer.json'), JSON.stringify(locks))
const server = http.createServer((q, r) => {
  const url = decodeURIComponent(q.url.split('?')[0]), archive = path.join(root, path.basename(url)), known = versions[url.slice(1)]
  if (url.endsWith('.tgz') && fs.existsSync(archive)) return r.end(fs.readFileSync(archive))
  if (!known) { r.writeHead(404); return r.end('{}') }
  r.setHeader('content-type', 'application/json')
  r.end(JSON.stringify({ name: url.slice(1), 'dist-tags': { latest: Object.keys(known).pop() }, versions: known }))
}).listen(0, '127.0.0.1', () => fs.writeFileSync(path.join(root, 'port'), String(server.address().port)))
setTimeout(() => process.exit(), 300e3)
