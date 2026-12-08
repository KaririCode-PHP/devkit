import { createHash } from 'node:crypto';
import { posix } from 'node:path';

const sha = bytes => createHash('sha256').update(bytes).digest('hex');
const list = value => Array.isArray(value) ? value : [];
const key = route => route.package + '@' + route.version;
const safeSource = path => typeof path === 'string' && path.length > 0
  && !/[\\:\0]/.test(path) && path.split('/').every(p=>p && p!=='.' && p!=='..');
export function localeGroup(path) {
  return path.replace(/\.(?:pt-br|en)\.md$/i,'.md');
}
export function createContentMap(bundles, pages) {
  const contexts = {};
  const documents = new Map();
  const assets = new Map();
  const groups = new Map();
  for (const page of pages) {
    const r = page.route;
    if (page.content.format !== 'markdown' || !safeSource(r.source)) continue;
    const identity=key(r)+'\0'+r.source;
    if (documents.has(identity)) throw new Error('Duplicate document source');
    documents.set(identity,r.path);
    const group=key(r)+'\0'+localeGroup(r.source);
    if (!groups.has(group)) groups.set(group,[]);
    groups.get(group).push(r);
  }
  for (const bundle of bundles) {
    const components=list(bundle.catalog.components);
    if (list(bundle.assets).length && components.length!==1) throw new Error('Ambiguous asset component');
    for (const asset of list(bundle.assets)) {
      const {path,sha256,extension,base64}=asset;
      if (!safeSource(path)||!path.startsWith('docs/assets/')||!['png','jpg','webp'].includes(extension)
        ||!/^[a-f0-9]{64}$/.test(sha256)||typeof base64!=='string'||base64.length>2_666_672) throw new Error('Invalid portal asset');
      const bytes=Buffer.from(base64,'base64');
      if (bytes.toString('base64')!==base64||bytes.length>2_000_000||sha(bytes)!==sha256) throw new Error('Asset digest mismatch');
      const matches=extension==='png'?bytes.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10]))
        :extension==='jpg'?bytes.subarray(0,3).equals(Buffer.from([255,216,255]))
        :bytes.subarray(0,4).toString()==='RIFF'&&bytes.subarray(8,12).toString()==='WEBP';
      if(!matches)throw new Error('Invalid raster signature');
      const identity=key(components[0])+'\0'+path;
      if(assets.has(identity))throw new Error('Duplicate asset source');
      assets.set(identity,{url:'/portal-assets/'+sha256+'.'+extension,bytes});
    }
  }
  const files=new Map();
  for (const a of assets.values()) files.set(a.url.slice('/portal-assets/'.length),a.bytes);
  for (const page of pages) {
    const r=page.route;
    if(page.content.format!=='markdown'||!safeSource(r.source))continue;
    const prefix=key(r)+'\0';
    const peers=groups.get(prefix+localeGroup(r.source))??[];
    const locales=peers.filter(p=>p.locale==='en'||p.locale==='pt-BR');
    const alternatives=locales.filter(p=>locales.filter(q=>q.locale===p.locale).length===1 && p.path!==r.path).map(p=>({locale:p.locale,path:p.path}));
    contexts[r.path.slice(1,-1)+'.md']={source:r.source,documents:Object.fromEntries([...documents].filter(([k])=>k.startsWith(prefix)).map(([k,v])=>[k.slice(prefix.length),v])),
      assets:Object.fromEntries([...assets].filter(([k])=>k.startsWith(prefix)).map(([k,v])=>[k.slice(prefix.length),v.url])),alternatives};
  }
  return {contexts,files};
}

export function resolveReference(url,context,image=false) {
  if(typeof url!=='string'||!context||/[\\\u0000-\u001f]/.test(url)||url.startsWith('/')||/^[a-z][a-z0-9+.-]*:/i.test(url))return null;
  const index=url.indexOf('#'),raw=index<0?url:url.slice(0,index),fragment=index<0?'':url.slice(index);
  if(!raw||raw.includes('?')||image&&fragment)return null;
  let decoded;
  try{decoded=decodeURIComponent(raw)}catch{return null}
  if(!decoded||decoded.startsWith('/')||/[\\:\u0000-\u001f?#]/.test(decoded))return null;
  const path=posix.normalize(posix.join(posix.dirname(context.source),decoded));
  if(!safeSource(path))return null;
  const map=image?context.assets:context.documents;
  if(!map||!Object.hasOwn(map,path))return null;
  const target=map[path];
  return typeof target==='string'?target+fragment:null;
}
