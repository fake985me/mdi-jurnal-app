import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';

const root = path.resolve('resources/js');
async function walk(directory) {
  const entries = await readdir(directory, {withFileTypes: true});
  return (await Promise.all(entries.map(entry => entry.isDirectory() ? walk(path.join(directory, entry.name)) : path.join(directory, entry.name)))).flat();
}
const files = (await walk(root)).filter(file => /\.(vue|js|ts)$/.test(file));
const fileMap = new Map(files.map(file => [file.toLowerCase(), file]));
const graph = new Map(), unresolved = [], dynamic = [];
for (const file of files) {
  const source = await readFile(file, 'utf8');
  const dependencies = [];
  if (/import\s*\(\s*`|import\.meta\.glob/.test(source)) dynamic.push(path.relative(root, file));
  // Static imports, literal lazy imports, and re-exports including registries.
  const pattern = /(?:\b(?:import|export)\s+(?:[\s\S]*?\s+from\s*)?|\bimport\s*\(\s*)['"]([^'"]+)['"]/g;
  for (const match of source.matchAll(pattern)) {
    const specifier = match[1];
    if (!specifier.startsWith('.') && !specifier.startsWith('@/')) continue;
    const absolute = specifier.startsWith('@/') ? path.resolve(root, specifier.slice(2)) : path.resolve(path.dirname(file), specifier);
    const resolved = [absolute, `${absolute}.js`, `${absolute}.ts`, path.join(absolute, 'index.js')].map(candidate => fileMap.get(candidate.toLowerCase())).find(Boolean);
    if (resolved) dependencies.push(resolved);
    else if (/\.vue$/.test(specifier)) unresolved.push({file: path.relative(root, file), specifier});
  }
  graph.set(file, dependencies);
}
const reachable = new Set();
function visit(file) {
  if (!file || reachable.has(file)) return;
  reachable.add(file);
  for (const dependency of graph.get(file) || []) visit(dependency);
}
visit(fileMap.get(path.join(root, 'app.js').toLowerCase()));
const unused = files.filter(file => file.endsWith('.vue') && !reachable.has(file)).map(file => path.relative(process.cwd(), file).replaceAll('\\', '/'));
console.log(JSON.stringify({vueFiles: files.filter(file => file.endsWith('.vue')).length, unused, unresolved, dynamic}, null, 2));
if (unresolved.length || dynamic.length) process.exitCode = 1;
