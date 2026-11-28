import { copyFile, readFile, readdir, stat, writeFile } from 'node:fs/promises';
import { join, extname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { stageStackcpMockup } from './stage-stackcp-mockup.mjs';

const stackcp = process.env.TONY_STACKCP === 'true';
if (stackcp && process.env.TONY_GITHUB_PAGES === 'true') throw new Error('Selecciona un solo destino de publicación.');
const directory = fileURLToPath(new URL(stackcp ? '../out-stackcp/' : '../out/', import.meta.url));
const basePath = stackcp ? '' : '/TonySport';
const target = stackcp ? 'StackCP' : 'GitHub Pages';
const homepage = await readFile(join(directory, 'index.html'), 'utf8');
if (!homepage.includes(`src="${basePath}/_next/`) || !homepage.includes(`src="${basePath}/assets/`)) {
  throw new Error(`El HTML de inicio no corresponde al destino ${target}. Revisa la configuración del build.`);
}
// Next serializes HTML and RSC payloads; rewriting them after build breaks hydration.
// Component asset URLs are prefixed at build time. Only CSS url() paths need this pass.
let replacements = 0;
const checked = new Set();

async function visit(folder) {
  for (const entry of await readdir(folder, { withFileTypes: true })) {
    const path = join(folder, entry.name);
    if (entry.isDirectory()) { await visit(path); continue; }
    if (!entry.isFile() || extname(entry.name) !== '.css') continue;
    const original = await readFile(path, 'utf8');
    const updated = stackcp ? original : original.replace(/(url\(\s*["']?)\/assets\//gi, (_, prefix) => {
      replacements++;
      return `${prefix}${basePath}/assets/`;
    });
    if (updated !== original) {
      await writeFile(path, updated);
    }
    for (const [, url] of updated.matchAll(/url\(\s*["']?(\/(?!\/)[^()"'\s]+)["']?\s*\)/gi)) await checkPath(url, path);
  }
}

// Verify exported href, src and responsive images against real files, including deep routes.
async function checkPath(url, source) {
  if (!url.startsWith('/') || url.startsWith('//')) return;
  const path = decodeURIComponent(url.split(/[?#]/, 1)[0]);
  if (checked.has(path)) return;
  if ((!stackcp && path !== basePath && !path.startsWith(basePath + '/')) ||
      (stackcp && /^\/TonySport(?:\/|$)/.test(path))) {
    throw new Error(`Ruta con prefijo incorrecto en ${source}: ${path}`);
  }
  const file = join(directory, path.slice(basePath.length));
  const actual = await stat(file).catch(() => null);
  if (!actual?.isFile() && !(actual?.isDirectory() && (await stat(join(file, 'index.html')).catch(() => null))?.isFile())) {
    throw new Error(`Recurso o ruta sin exportar en ${source}: ${path}`);
  }
  checked.add(path);
}

async function checkHtml(file) {
  const html = await readFile(file, 'utf8');
  for (const [, url] of html.matchAll(/\b(?:src|href)="(\/[^"]*)"/gi)) await checkPath(url, file);
  for (const [, set] of html.matchAll(/\b(?:srcset|imagesrcset)="([^"]+)"/gi)) {
    for (const candidate of set.split(',')) await checkPath(candidate.trim().split(/\s+/, 1)[0], file);
  }
}
// Next's exported prefetch manifest requests a flat RSC filename, while the
// Windows export writes the page payload into a folder with the same stem.
// Keep both paths so client navigation also works on static hosting.
async function copyPayloads(folder, routeFolder, prefix) {
  for (const entry of await readdir(folder, { withFileTypes: true })) {
    const source = join(folder, entry.name);
    const flatName = `${prefix}.${entry.name}`;
    if (entry.isDirectory()) await copyPayloads(source, routeFolder, flatName);
    else if (entry.isFile() && extname(entry.name) === '.txt') await copyFile(source, join(routeFolder, flatName));
  }
}
async function prepareRoutes(folder) {
  for (const entry of await readdir(folder, { withFileTypes: true })) {
    const child = join(folder, entry.name);
    if (entry.isFile() && extname(entry.name) === '.html') await checkHtml(child);
    if (!entry.isDirectory()) continue;
    if (entry.name.startsWith('__next.')) await copyPayloads(child, folder, entry.name);
    else if (!entry.name.startsWith('_') && entry.name !== 'assets') await prepareRoutes(child);
  }
}
await visit(join(directory, '_next'));
await prepareRoutes(directory);
for (const route of ['/configurador/', '/configurador/archivo/', '/colecciones/disenos-del-mundial-2026/', '/producto/futbol/', '/empresarial/prestige/', '/404.html']) {
  await checkPath(basePath + route, 'rutas de acceso directo');
}
if (stackcp) await stageStackcpMockup(directory);
else await writeFile(join(directory, '.nojekyll'), '');
console.log(`${target} listo. ${checked.size} rutas y recursos verificados, ${replacements} referencias CSS ajustadas.`);
