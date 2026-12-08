import { readFile, mkdir, writeFile } from 'node:fs/promises';
import { resolve, dirname } from 'node:path';
import { pathToFileURL } from 'node:url';

const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
}[c]));

const routePattern = /^\/components\/[a-z0-9][a-z0-9_.-]*\/[a-z0-9][a-z0-9_.-]*\/[a-zA-Z0-9][a-zA-Z0-9_.-]*(?:\/(?:api|architecture|traceability|evidence|documents)(?:\/[a-f0-9]{64})?)?\/$/;
function safeRoute(path) {
  return typeof path === 'string' && routePattern.test(path)
    && !path.split('/').some(segment => segment === '.' || segment === '..');
}

export function markdown(text) {
  const result = [];
  let fence = null;
  let code = [];
  let paragraph = [];
  const flush = () => {
    if (paragraph.length) result.push('<p>' + escape(paragraph.join(' ')) + '</p>');
    paragraph = [];
  };
  for (const line of String(text).split(/\r?\n/)) {
    const marker = line.match(/^ {0,3}(\x60{3,}|~{3,})(.*)$/);
    if (fence) {
      if (marker && marker[1][0] === fence[0] && marker[1].length >= fence.length && !marker[2].trim()) {
        result.push('<pre><code>' + escape(code.join('\n')) + '</code></pre>');
        fence = null;
        code = [];
      } else code.push(line);
      continue;
    }
    if (marker) {
      flush();
      fence = marker[1];
      continue;
    }
    const heading = line.match(/^ {0,3}(#{1,6})\s+(.+)$/);
    if (heading) {
      flush();
      const level = Math.min(6, heading[1].length + 1);
      result.push('<h' + level + '>' + escape(heading[2]) + '</h' + level + '>');
    } else if (!line.trim()) flush();
    else paragraph.push(line.trim());
  }
  flush();
  if (fence) result.push('<pre><code>' + escape(code.join('\n')) + '</code></pre>');
  return result.join('\n');
}

function table(headers, rows) {
  return '<div class="scroll"><table><thead><tr>' + headers.map(h => '<th scope="col">' + escape(h) + '</th>').join('')
    + '</tr></thead><tbody>' + rows.map(row => '<tr>' + row.map(value => '<td>' + escape(value) + '</td>').join('') + '</tr>').join('')
    + '</tbody></table></div>';
}
const array = value => Array.isArray(value) ? value : [];
const link = (path, title) => '<a href="' + escape(path) + '">' + escape(title) + '</a>';
function renderContent(page, pages) {
  const content = page.content;
  switch (content.format) {
    case 'markdown': return markdown(content.text);
    case 'api-reference':
      return '<p class="meta">' + escape(content.kind) + ' · ' + escape(page.route.kind) + '</p>'
        + '<pre>' + escape(content.phpDoc) + '</pre>'
        + '<h2>Methods</h2>' + table(['Name', 'Signature', 'Status', 'Line', 'PHPDoc'], array(content.methods).map(m => [m.name, m.signature, m.status, m.line, m.phpDoc]))
        + '<h2>Members</h2>' + table(['Name', 'Type', 'Status', 'Line', 'PHPDoc'], array(content.members).map(m => [m.name, m.signature, m.status, m.line, m.phpDoc]));
    case 'architecture': {
      const report = content.report ?? {};
      return '<h2>Declaration dependencies</h2><p>Filter the graph by typing a symbol or relation.</p><input class="filter" aria-label="Filter graph" placeholder="Filter graph">'
        + '<section class="filterable">' + table(['From', 'To', 'Relation', 'Status'], array(report.edges).map(e => [e.from, e.to, e.relation, e.status])) + '</section>'
        + '<h2>Namespace metrics</h2>' + table(['Namespace', 'Incoming', 'Outgoing', 'Instability', 'Abstractness', 'Distance'], array(report.namespaces?.nodes).map(n => [n.name, n.incoming, n.outgoing, n.instability, n.abstractness, n.distance]))
        + '<h2>Declaration cycles</h2>' + table(['Strongly connected component'], array(report.cycles).map(c => [array(c).join(' → ')]));
    }
    case 'traceability':
      return '<p>Declared links, not proof of compliance.</p>' + table(['From', 'Relation', 'To'], array(content.report?.links).map(l => [l.from?.id, l.relation, l.to?.id]));
    case 'evidence-index':
      return '<p>Source identities only; evidence contents and execution outcomes are not certified.</p>' + table(['Path', 'SHA-256'], array(content.sources).map(s => [s.path, s.sha256]));
    case 'navigation':
      return '<ul>' + pages.filter(p => p.route.package === page.route.package && p.route.version === page.route.version && p.route.path !== page.route.path)
        .map(p => '<li>' + link(p.route.path, p.route.title) + '</li>').join('') + '</ul>';
    default: throw new Error('Unsupported page format');
  }
}

const css = 'body{margin:0;font:16px/1.6 system-ui,sans-serif;color:#e9eef0;background:#101719}a{color:#a3e2d3}header,main,footer{max-width:76rem;margin:auto;padding:1.5rem}header{border-bottom:1px solid #324044}h1,h2,h3{line-height:1.25}nav a{margin-right:1rem}input{box-sizing:border-box;width:100%;padding:.7rem;border:1px solid #536568;background:#182427;color:inherit;font:inherit}pre{overflow:auto;background:#182427;padding:1rem;white-space:pre-wrap;overflow-wrap:anywhere}.scroll{overflow:auto}table{border-collapse:collapse;width:100%;font-size:.9rem}th,td{text-align:left;padding:.6rem;border-bottom:1px solid #324044;vertical-align:top;overflow-wrap:anywhere}td{white-space:pre-wrap}.meta,footer{color:#a6b5ba;font-size:.9rem}li{margin:.4rem 0}a:focus,input:focus{outline:2px solid #a3e2d3;outline-offset:3px}[hidden]{display:none!important}';
const client = 'for(const input of document.querySelectorAll(".filter")){input.addEventListener("input",()=>{const q=input.value.toLowerCase();for(const row of input.nextElementSibling.querySelectorAll("tbody tr,li"))row.hidden=!row.textContent.toLowerCase().includes(q)})}';
function shell(title, body) {
  return '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
    + escape(title) + ' | KaririCode Engineering Portal</title><style>' + css + '</style><header><strong>KaririCode Engineering Portal</strong><nav>'
    + link('/', 'Components & search') + '</nav></header><main>' + body + '</main><footer>Reference consumer · Verify publication authorization separately.</footer><script>' + client + '</script></html>';
}

export function compile(bundles, preview = false) {
  const pages = [];
  const routes = new Set();
  for (const bundle of bundles) {
    if (bundle?.schemaVersion !== '1.0' || bundle.passed !== true || bundle.catalog?.passed !== true
        || (!preview && bundle.catalog.publicationRequired !== true)
        || !Array.isArray(bundle.pages) || !Array.isArray(bundle.catalog.routes)) throw new Error('Bundle not admitted');
    const expected = new Set(bundle.catalog.routes.map(r => r.path));
    if (expected.size !== bundle.pages.length || expected.size !== bundle.catalog.routes.length) throw new Error('Route inventory mismatch');
    for (const page of bundle.pages) {
      const route = page?.route;
      if (!safeRoute(route?.path) || !expected.delete(route.path) || routes.has(route.path)
          || typeof route.title !== 'string' || typeof route.package !== 'string' || typeof route.version !== 'string'
          || typeof page.content?.format !== 'string') throw new Error('Invalid or duplicate page route');
      routes.add(route.path);
      pages.push(page);
    }
  }
  if (!pages.length) throw new Error('No pages');
  pages.sort((a, b) => a.route.path.localeCompare(b.route.path, 'en'));
  const output = new Map();
  const search = pages.map(p => {
    const content = p.content;
    const terms = content.format === 'markdown' ? content.text
      : content.format === 'api-reference' ? [content.phpDoc, ...array(content.methods).map(m => [m.name, m.signature, m.phpDoc].join(' '))].join(' ')
      : '';
    return '<li>' + link(p.route.path, p.route.title) + ' <span class="meta">'
      + escape(p.route.package + ' · ' + p.route.version) + '</span><span hidden>' + escape(terms) + '</span></li>';
  }).join('');
  output.set('index.html', shell('Components', '<h1>Components and knowledge search</h1><input class="filter" aria-label="Search knowledge" placeholder="Search documents and API"><section><ul>' + search + '</ul></section>'));
  for (const page of pages) {
    const route = page.route;
    const versions = pages.filter(p => p.route.package === route.package && p.content.format === 'navigation' && p.route.kind === 'overview');
    const navigation = '<nav aria-label="Component versions">' + versions.map(p => link(p.route.path, p.route.version)).join('') + '</nav>';
    output.set(route.path.slice(1) + 'index.html', shell(route.title, '<h1>' + escape(route.title) + '</h1><p class="meta">'
      + escape(route.package + ' · ' + route.version + (route.source ? ' · ' + route.source : '')) + '</p>' + navigation + renderContent(page, pages)));
  }
  return output;
}

async function main(args) {
  const preview = args[0] === '--preview';
  if (preview) args.shift();
  const [directory, ...inputs] = args;
  if (!directory || !inputs.length) throw new Error('Usage: node build.mjs [--preview] NEW_OUTPUT_DIR BUNDLE...');
  const bundles = await Promise.all(inputs.map(async path => JSON.parse(await readFile(path, 'utf8'))));
  const output = compile(bundles, preview);
  const root = resolve(directory);
  await mkdir(root); // Refuse an existing destination; never overwrite a site.
  for (const [path, html] of output) {
    const target = resolve(root, path);
    await mkdir(dirname(target), { recursive: true });
    await writeFile(target, html, { flag: 'wx' });
  }
  console.log('Built ' + output.size + ' static pages in ' + root);
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  main(process.argv.slice(2)).catch(error => { console.error(error.message); process.exitCode = 1; });
}
