import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, copyFileSync, readFileSync, writeFileSync, chmodSync,
  rmSync, symlinkSync, existsSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { createHash } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import { inventory } from '../../../resources/security/portal-npm/inventory.mjs';

const digest = file => createHash('sha256').update(readFileSync(file)).digest('hex');
const here = resolve(dirname(fileURLToPath(import.meta.url)), '../../../resources/security/portal-npm');
function fixture(fn) {
  const root = mkdtempSync(resolve(tmpdir(),'portal-closure-test-'));
  try { return fn(root); } finally { rmSync(root,{recursive:true,force:true}); }
}
test('deterministic inventory binds nested bytes, addition, removal, and mode',()=>fixture(root=>{
  const a=resolve(root,'a'), b=resolve(root,'b');
  mkdirSync(a);mkdirSync(b);
  for(const dir of [a,b]) {
    mkdirSync(resolve(dir,'lib'));
    writeFileSync(resolve(dir,'lib','x'),'original');
    symlinkSync('lib/x',resolve(dir,'entry'));
  }
  const expected=inventory(a);
  assert.deepEqual(inventory(b),expected);
  writeFileSync(resolve(b,'lib','x'),'modified');
  assert.notEqual(inventory(b).sha256,expected.sha256);
  writeFileSync(resolve(b,'lib','x'),'original');
  chmodSync(resolve(b,'lib','x'),0o600);
  assert.notEqual(inventory(b).sha256,expected.sha256);
  chmodSync(resolve(b,'lib','x'),0o644);
  writeFileSync(resolve(b,'new'),'extra');
  assert.notEqual(inventory(b).sha256,expected.sha256);
  rmSync(resolve(b,'new'));
  assert.deepEqual(inventory(b),expected);
  rmSync(resolve(b,'entry'));
  assert.notEqual(inventory(b).sha256,expected.sha256);
}));
test('external, dangling, absolute, directory and aliased-root links are denied',()=>fixture(root=>{
  const a=resolve(root,'a'), outside=resolve(root,'outside');
  mkdirSync(a);writeFileSync(outside,'outside');mkdirSync(resolve(a,'sub'));writeFileSync(resolve(a,'file'),'in');
  for(const target of ['../outside','missing',resolve(a,'file'),'sub']){
    symlinkSync(target,resolve(a,'link'));
    assert.throws(()=>inventory(a));
    rmSync(resolve(a,'link'));
  }
  symlinkSync(a,resolve(root,'alias'));
  assert.throws(()=>inventory(resolve(root,'alias')));
}));
function driverFixture(change, expectedMessage) {
  fixture(root=>{
    const driver=resolve(root,'driver');mkdirSync(driver);
    const files=['dependency-driver.mjs','audit-evidence.mjs','verify.mjs','inventory.mjs','scope.mjs'];
    for(const f of files)copyFileSync(resolve(here,f),resolve(driver,f));
    const marker=resolve(root,'executed'), npmRoot=resolve(root,'npm');
    mkdirSync(npmRoot);mkdirSync(resolve(npmRoot,'bin'));mkdirSync(resolve(npmRoot,'lib'));
    const npm=resolve(npmRoot,'bin/npm-cli.js'), lib=resolve(npmRoot,'lib/index.js');
    writeFileSync(npm,`require('node:fs').writeFileSync(${JSON.stringify(marker)},'npm executed');`);
    writeFileSync(lib,'baseline');
    const pins=Object.fromEntries(files.slice(1).map(f=>[resolve(driver,f),digest(resolve(driver,f))]));
    const plan={node:process.execPath,npm,nodeSha256:digest(process.execPath),npmSha256:digest(npm),
      npmClosureSha256:inventory(npmRoot).sha256,producerClosureSha256:'a'.repeat(64),pins,environment:{PATH:'/usr/bin:/bin'}};
    const config=resolve(root,'plan.json'), output=resolve(root,'output');
    const ctx={driver,marker,npm,lib,plan,config};
    change(ctx);
    writeFileSync(config,JSON.stringify(plan,null,2)+'\n');
    const hash=change===badPlan?'0'.repeat(64):digest(config);
    const result=spawnSync(process.execPath,[resolve(driver,'dependency-driver.mjs'),config,hash,output],{encoding:'utf8'});
    assert.equal(result.status,1,result.stderr);
    assert.match(result.stderr,expectedMessage);
    assert.equal(existsSync(marker),false,'an unverified executable ran');
    assert.equal(existsSync(output),false,'execution created an output directory');
  });
}
const sabotageHelper=({driver,marker})=>{
  const path=resolve(driver,'audit-evidence.mjs');
  writeFileSync(path,`import {writeFileSync as mark} from 'node:fs'; mark(${JSON.stringify(marker)},'executed');\n`+readFileSync(path,'utf8'));
};
const badPlan=ctx=>sabotageHelper(ctx);
test('wrong plan rejects before changed helper executes',()=>driverFixture(badPlan,/Pinned input mismatch/));
test('changed helper rejects before module evaluation',()=>driverFixture(sabotageHelper,/Pinned input mismatch/));
test('omitted helper pin rejects before module evaluation',()=>driverFixture(ctx=>{
  sabotageHelper(ctx);delete ctx.plan.pins[resolve(ctx.driver,'audit-evidence.mjs')];
},/Missing mandatory helper pin/));
test('overlapping executable pin rejects',()=>driverFixture(ctx=>{
  ctx.plan.pins[ctx.npm]=digest(ctx.npm);
},/Overlapping executable pins/));
test('transitive npm change rejects prior to launching npm',()=>driverFixture(ctx=>{
  writeFileSync(ctx.lib,'tampered');
},/Executable closure mismatch/));
test('missing producer closure rejects before launching npm',()=>driverFixture(ctx=>{
  delete ctx.plan.producerClosureSha256;
},/Missing independently enrolled producer closure/));

test('untrusted PATH lookup rejects before launching npm',()=>driverFixture(()=>{},/Unenrolled npm executable lookup/));

test('invalid project lock is denied before either locked install launches',()=>driverFixture(ctx=>{
  const root=dirname(ctx.driver), bin=resolve(root,'bin');
  mkdirSync(bin);
  const node=resolve(bin,'node');
  copyFileSync(process.execPath,node);chmodSync(node,0o700);
  symlinkSync(ctx.npm,resolve(bin,'npm'));
  ctx.plan.node=node;ctx.plan.nodeSha256=digest(node);
  ctx.plan.environment.PATH=bin;
  function writeRole(role,invalid) {
    const folder=resolve(root,role);mkdirSync(folder);
    const manifest=resolve(folder,'package.json'), lock=resolve(folder,'package-lock.json');
    writeFileSync(manifest,JSON.stringify({name:role,private:true,dependencies:{example:'1.0.0'}})+'\n');
    writeFileSync(lock,JSON.stringify({name:role,lockfileVersion:3,packages:{
      '':{name:role,dependencies:{example:'1.0.0'}},
      'node_modules/example':{version:'1.0.0',resolved:invalid?'https://example.org/p.tgz':'https://registry.npmjs.org/example/-/example-1.0.0.tgz',
        integrity:'sha512-'+Buffer.alloc(64,1).toString('base64'),license:'MIT'}
    }},null,2)+'\n');
    // The manifest must use one of the explicitly accepted serializations.
    const parsed=JSON.parse(readFileSync(manifest,'utf8'));
    writeFileSync(manifest,JSON.stringify(parsed,null,2)+'\n');
    return {manifest,lock,manifestSha256:digest(manifest),lockSha256:digest(lock)};
  }
  ctx.plan.inputs={toolchain:writeRole('toolchain',false),project:writeRole('project',true)};
},/Unexpected registry/));
