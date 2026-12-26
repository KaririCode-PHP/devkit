import test from 'node:test';
import assert from 'node:assert/strict';
import { preflightLock, verify } from '../../../resources/security/portal-npm/verify.mjs';

const path = 'node_modules/example';
const bytes = Buffer.alloc(64, 1);
const url = 'https://registry.npmjs.org/example/-/example-1.0.0.tgz';
const fixture = () => {
  const manifest = {name:'portal-fixture',private:true,dependencies:{example:'1.0.0'}};
  const lock = {name:manifest.name, lockfileVersion:3, packages:{
    '':{name:manifest.name,dependencies:{...manifest.dependencies}},
    [path]:{version:'1.0.0',resolved:url,integrity:'sha512-'+bytes.toString('base64'),license:'MIT'}
  }};
  const bom = {bomFormat:'CycloneDX',specVersion:'1.5',metadata:{
    component:{type:'application',name:manifest.name,'bom-ref':'root',purl:'pkg:npm/portal-fixture',properties:[
      {name:'cdx:npm:package:path',value:''},{name:'cdx:npm:package:private',value:'true'}]},
    tools:{components:[{group:'@cyclonedx',name:'cyclonedx-npm',version:'7.0.1'}]}
  },components:[{type:'library',name:'example',version:'1.0.0','bom-ref':'example',
    purl:'pkg:npm/example@1.0.0',properties:[{name:'cdx:npm:package:path',value:path}],
    externalReferences:[{type:'distribution',url,hashes:[{alg:'SHA-512',content:bytes.toString('hex')}]}],
    licenses:[{license:{id:'MIT'}}]}],
  dependencies:[{ref:'root',dependsOn:['example']},{ref:'example',dependsOn:[]}]};
  return [manifest,lock,bom];
};

test('valid registry lock and complete independently checked BOM',()=>{
  const [manifest,lock,bom]=fixture();
  preflightLock(manifest,lock);
  assert.deepEqual(verify(manifest,lock,bom,'project').scopes,{runtime:1});
});
for (const [label,change] of [
  ['external tarball',(_,l)=>l.packages[path].resolved='https://example.org/p.tgz'],
  ['http registry',(_,l)=>l.packages[path].resolved=url.replace('https:','http:')],
  ['credentials in URL',(_,l)=>l.packages[path].resolved=url.replace('registry.','user:pass@registry.')],
  ['lock link',(_,l)=>l.packages[path].link=true],
  ['lock integrity missing',(_,l)=>delete l.packages[path].integrity],
  ['lock integrity truncated',(_,l)=>l.packages[path].integrity='sha512-YQ=='],
  ['lock alias',(_,l)=>l.packages[path].name='other'],
  ['lock traversal',(_,l)=>l.packages['node_modules/..']=l.packages[path]],
  ['root workspace',m=>m.workspaces=['packages/*']],
  ['root lock workspace',(_,l)=>l.packages[''].workspaces=['packages/*']],
  ['file requirement',(m,l)=>{m.dependencies.example='file:../local';l.packages[''].dependencies.example=m.dependencies.example;}],
  ['github shorthand',(m,l)=>{m.dependencies.example='owner/repo';l.packages[''].dependencies.example=m.dependencies.example;}],
  ['git transitive',(_,l)=>l.packages[path].dependencies={other:'git+https://example.org/repo.git'}],
  ['tarball override',m=>m.overrides={example:'https://example.org/p.tgz'}],
  ['alias override',m=>m.overrides={example:'npm:other@1.0.0'}],
  ['manifest lock divergence',m=>m.dependencies.example='2.0.0']
]) test('preflight refuses '+label,()=> {
  const [manifest,lock]=fixture();change(manifest,lock);
  assert.throws(()=>preflightLock(manifest,lock));
});
test('postflight detects wrong graph even if lock preflight succeeds',()=>{
  const [manifest,lock,bom]=fixture();preflightLock(manifest,lock);
  bom.dependencies[0].dependsOn=[];
  assert.throws(()=>verify(manifest,lock,bom,'project'),/Dependency edges mismatch/);
});
