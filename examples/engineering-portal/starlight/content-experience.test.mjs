import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { createContentMap, resolveReference } from './content-experience.mjs';
import { safeMarkdown } from './safe-markdown.mjs';

const base='/components/kariricode/demo/v1.0.0/';
const route=(source,path,locale)=>({source,path:base+path+'/',locale,package:'kariricode/demo',version:'v1.0.0'});
const page=r=>({route:r,content:{format:'markdown'}});
const en=route('docs/guide.en.md','documents/a','en');
const pt=route('docs/guide.pt-br.md','documents/b','pt-BR');
const png=Buffer.from([137,80,78,71,13,10,26,10,0]);
const digest=createHash('sha256').update(png).digest('hex');
const bundle={catalog:{components:[en]},assets:[{path:'docs/assets/chart.png',sha256:digest,extension:'png',base64:png.toString('base64')}]};
test('maps same-version translations and relative documents/assets',()=>{
  const map=createContentMap([bundle],[page(en),page(pt)]);
  const context=map.contexts[en.path.slice(1,-1)+'.md'];
  assert.deepEqual(context.alternatives,[{locale:'pt-BR',path:pt.path}]);
  assert.equal(resolveReference('guide.pt-br.md#topic',context),pt.path+'#topic');
  assert.equal(resolveReference('assets/chart.png',context,true),'/portal-assets/'+digest+'.png');
  assert.equal(resolveReference('../outside.md',context),null);
  assert.equal(resolveReference('%2fetc/passwd',context),null);
  assert.equal(resolveReference('https://example.com/x',context,true),null);
  assert.equal(map.files.size,1);
});
test('rejects asset mismatch and preserves safe AST links and local images',()=>{
  assert.throws(()=>createContentMap([{...bundle,assets:[{...bundle.assets[0],sha256:'0'.repeat(64)}]}],[page(en)]),/digest/);
  const {contexts}=createContentMap([bundle],[page(en),page(pt)]);
  const tree={children:[{type:'link',url:'guide.pt-br.md',children:[{type:'text',value:'PT'}]},{type:'image',url:'assets/chart.png',alt:'chart'},{type:'image',url:'https://example.com/x',alt:'remote'},{type:'html',value:'<script>x</script>'}]};
  safeMarkdown({contexts})(tree,{path:'/tmp/src/content/docs/'+en.path.slice(1,-1)+'.md'});
  assert.equal(tree.children[0].url,pt.path);
  assert.equal(tree.children[1].type,'image');
  assert.equal(tree.children[2].type,'text');
  assert.equal(tree.children[3].type,'text');
});
