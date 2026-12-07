import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { prepare } from './prepare.mjs';
import { safeMarkdown } from './safe-markdown.mjs';

function bundle(version='v1.0.0', published=true) {
  const prefix='/components/kariricode/demo/'+version+'/';
  const route={path:prefix,package:'kariricode/demo',version,kind:'overview',title:'Demo'};
  const content='# Guide\n\nA searchable document.';
  const doc={...route,path:prefix+'documents/'+'a'.repeat(64)+'/',kind:'document',title:'Guide',source:'README.md',sha256:createHash('sha256').update(content).digest('hex')};
  return {schemaVersion:'1.0',passed:true,catalog:{passed:true,publicationRequired:published,routes:[route,doc]},pages:[
    {route,content:{format:'navigation'}},{route:doc,content:{format:'markdown',text:content}}
  ]};
}
test('prepares deterministic versioned docs and preserves verified Markdown',()=>{
  const files=prepare([bundle(),bundle('v2.0.0')]);
  assert.equal(files.size,5);
  assert.match(files.get('index.md'),/v2\.0\.0/);
  assert.match(files.get('components/kariricode/demo/v1.0.0.md'),/v2\.0\.0/);
  assert.match(files.get('components/kariricode/demo/v1.0.0/documents/'+'a'.repeat(64)+'.md'),/A searchable document/);
  assert.deepEqual(files,prepare([bundle('v2.0.0'),bundle()]));
});
test('rejects tampering, route mismatches, duplicate routes and implicit preview',()=>{
  const changed=bundle(); changed.pages[1].content.text='changed';
  assert.throws(()=>prepare([changed]),/digest mismatch/);
  const bad=bundle(); bad.pages[0].route={...bad.pages[0].route,path:'/components/kariricode/demo/../'};
  assert.throws(()=>prepare([bad]),/Invalid/);
  assert.throws(()=>prepare([bundle(),bundle()]),/duplicate/);
  assert.throws(()=>prepare([bundle('v1.0.0',false)]),/not admitted/);
  assert.equal(prepare([bundle('v1.0.0',false)],true).size,3);
});
test('removes HTML execution, unsafe links and image retrieval',()=>{
  const tree={type:'root',children:[{type:'html',value:'<script>x</script>'},{type:'link',url:'javascript:alert(1)',children:[{type:'text',value:'unsafe'}]},{type:'image',url:'https://example.invalid/x',alt:'image'},{type:'link',url:'/components/a/b/v1.0.0/',children:[{type:'text',value:'valid'}]}]};
  safeMarkdown()(tree);
  assert.deepEqual(tree.children.map(n=>n.type),['text','text','text','link']);
  assert.equal(tree.children[0].value,'<script>x</script>');
});
