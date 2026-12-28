// Aperçu local : sert un build avec la même CSP que la production et relaie /api.
// Usage : node tools/preview-server.mjs <dossier> <port> <api>
import { createReadStream, existsSync, statSync } from 'node:fs';
import { createServer, request } from 'node:http';
import { extname, join, normalize, resolve } from 'node:path';

const [root, port, api] = [resolve(process.argv[2]), Number(process.argv[3]), new URL(process.argv[4])];
const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.webmanifest': 'application/manifest+json', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf' };
const csp =
  "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; worker-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; require-trusted-types-for 'script'; trusted-types angular angular#bundler default";

createServer((req, res) => {
  // Accès direct sans le proxy code-server : le préfixe de <base href> est retiré ici.
  req.url = req.url.replace(/^\/proxy\/\d+(?=\/)/, '');
  const path = decodeURIComponent(new URL(req.url, 'http://x').pathname);
  if (path.startsWith('/api/')) {
    const upstream = request({ host: api.hostname, port: api.port, method: req.method, path: req.url, headers: req.headers }, (r) => r.pipe(res.writeHead(r.statusCode, r.headers)));
    upstream.on('error', () => res.writeHead(502).end());
    return void req.pipe(upstream);
  }
  const candidate = join(root, normalize(path));
  const file = candidate.startsWith(root) && existsSync(candidate) && statSync(candidate).isFile() ? candidate : join(root, 'index.html');
  res.writeHead(200, { 'Content-Type': types[extname(file)] ?? 'application/octet-stream', 'Content-Security-Policy': csp, 'Cache-Control': 'no-cache', 'X-Content-Type-Options': 'nosniff' });
  createReadStream(file).pipe(res);
}).listen(port, '0.0.0.0');
