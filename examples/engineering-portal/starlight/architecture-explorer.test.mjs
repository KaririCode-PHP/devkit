import test from 'node:test';
import assert from 'node:assert/strict';
import { buildExplorer, projectGraph, selectGraph, explorerHtml } from './architecture-explorer.mjs';

function bundle() {
  const component={package:'kariricode/demo',version:'v1.0.0',revision:'a'.repeat(40),tag:'v1.0.0',artifactSha256:'b'.repeat(64)};
  const report={schemaVersion:'1.1',nodes:[{name:'Demo\\A',incoming:1,outgoing:1},{name:'Demo\\B',incoming:1,outgoing:1}],edges:[
    {from:'Demo\\A',to:'Demo\\B',status:'internal',relation:'parameter-type'},
    {from:'Demo\\B',to:'Demo\\A',status:'internal',relation:'return-type'},
    {from:'Demo\\A',to:'Vendor\\External',status:'outside-inventory',relation:'return-type'}
  ],cycles:[['Demo\\A','Demo\\B']],namespaces:{nodes:[{name:'',instability:0.5,abstractness:0.5,distance:0}],edges:[],cycles:[]}};
  return {schemaVersion:'1.0',passed:true,catalog:{passed:true,publicationRequired:true,components:[component]},pages:[{route:{package:component.package,version:component.version},content:{format:'architecture',report}}]};
}
test('preserves declared edges, cycle membership, zero metrics and unresolved references',()=>{
  const model=buildExplorer([bundle()]);
  assert.equal(model.graphs.length,2);
  const g=model.graphs[0];
  assert.equal(g.mode,'declaration');
  assert.ok(g.nodes.every(n=>n.cyclic));
  const view=selectGraph(g);
  assert.equal(view.edges.length,2);
  assert.equal(view.references.length,3);
  assert.equal(selectGraph(g,'external').references.length,1);
  assert.equal(model.graphs[1].nodes[0].label,'(global namespace)');
  assert.equal(model.graphs[1].nodes[0].distance,0);
});
test('bounds graph layout and rejects invalid graph topology',()=>{
  const nodes=Array.from({length:90},(_,i)=>({name:'N'+i}));
  const graph=projectGraph(nodes,[],[],'namespace');
  assert.equal(selectGraph(graph).nodes.length,60);
  assert.equal(selectGraph(graph).total,90);
  assert.equal(selectGraph(graph).truncated,true);
  assert.throws(()=>projectGraph(nodes,[{from:'N0',to:'Missing'}],[],'namespace'),/target/);
  assert.throws(()=>projectGraph(nodes,[],[['Missing']],'namespace'),/cycle/);
});
test('checks federation identity and escapes embedded JSON',()=>{
  const b=bundle(),c=b.catalog.components[0];
  const f={schemaVersion:'1.1',passed:true,publicationRequired:true,components:[{package:c.package,revision:c.revision,tag:c.tag,sha256:c.artifactSha256}],componentGraph:{nodes:[{package:c.package}],edges:[],cycles:[]}};
  assert.equal(buildExplorer([b],f).graphs.length,3);
  f.components[0].sha256='c'.repeat(64);
  assert.throws(()=>buildExplorer([b],f),/identity mismatch/);
  const html=explorerHtml({graphs:[{title:'</script><img src=x onerror=alert(1)>'}]});
  assert.ok(!html.includes('</script><img'));
  assert.ok(html.includes('\\u003c/script>'));
  assert.ok(html.includes('Node metrics'));
});
