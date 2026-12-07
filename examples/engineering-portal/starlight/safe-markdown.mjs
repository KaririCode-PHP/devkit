import { resolveReference } from './content-experience.mjs';

// Resolve only against the generated, component/version-scoped source map.
export function safeMarkdown(options = {}) {
  return (tree,file={}) => {
    const path=String(file.path??'').replaceAll('\\','/');
    const marker='/src/content/docs/';
    const relative=path.includes(marker)?path.slice(path.lastIndexOf(marker)+marker.length):path.replace(/^src\/content\/docs\//,'');
    const context=Object.hasOwn(options.contexts??{},relative)?options.contexts[relative]:null;
    const imageUrls=new Set(Object.values(context?.assets??{}));
    const definitions=new Map();
    function collect(node){
      if(node.type==='definition')definitions.set(String(node.identifier).toLowerCase(),node.url);
      for(const child of node.children??[])collect(child);
    }
    collect(tree);
    function label(child){return {type:'text',value:child.alt??(child.children??[]).map(c=>c.value??'').join('')}}
    function walk(node) {
      if (!Array.isArray(node.children)) return;
      node.children = node.children.flatMap(child => {
        if (child.type === 'html') return [{ type: 'text', value: child.value }];
        if (child.type === 'definition') return [];
        if(child.type==='linkReference'||child.type==='imageReference'){
          const url=definitions.get(String(child.identifier).toLowerCase());
          if(!url)return [label(child)];
          child={...child,type:child.type==='linkReference'?'link':'image',url};
        }
        if(child.type==='image'){
          const url=resolveReference(child.url,context,true);
          return url&&imageUrls.has(url)&&/^\/portal-assets\/[a-f0-9]{64}\.(png|jpg|webp)$/.test(url)?[{...child,url}]:[label(child)];
        }
        if (child.type === 'link') {
          const url=resolveReference(child.url,context)??String(child.url??'');
          const validComponent=/^\/components\/[a-z0-9_.\/-]+\/?(?:#[^\s\\]*)?$/i.test(url)&&!url.split('#')[0].split('/').some(s=>s==='.'||s==='..');
          if (!/^\/architecture-explorer\/(?:#[a-zA-Z0-9_.%:-]+)?$/.test(url)&&!url.startsWith('#')&&!/^https:\/\/[^\s\\]+$/i.test(url)&&!validComponent)return [label(child)];
          child={...child,url};
        }
        walk(child);
        return [child];
      });
    }
    walk(tree);
  };
}
