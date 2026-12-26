// Optional dependency driver for an isolated, exclusive host. Does not enroll its own authority.
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, mkdirSync, realpathSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const sha = value => createHash('sha256').update(value).digest('hex');
const here = dirname(fileURLToPath(import.meta.url));
function requirePin(path, digest) {
  if (realpathSync(path) !== path || !/^[0-9a-f]{64}$/.test(digest) || sha(readFileSync(path)) !== digest) {
    throw Error('Pinned input mismatch: ' + path);
  }
}
function strictInput(bytes) {
  const raw = new TextDecoder('utf-8', {fatal:true}).decode(bytes);
  const value = JSON.parse(raw);
  if (![JSON.stringify(value), JSON.stringify(value, null, 2)+'\n'].includes(raw)) throw Error('Noncanonical manifest or lock');
  return value;
}
function run(node, cwd, args, env, receipt) {
  const result = spawnSync(node, args, {cwd, env, timeout:120000, maxBuffer:8*1024*1024});
  const stdout = result.stdout ?? Buffer.alloc(0), stderr = result.stderr ?? Buffer.alloc(0);
  writeFileSync(receipt+'.stdout', stdout);
  writeFileSync(receipt+'.stderr', stderr);
  writeFileSync(receipt+'.json', JSON.stringify({args, status:result.status, signal:result.signal, error:result.error?.code??null},null,2)+'\n');
  if (result.error || result.signal || result.status !== 0) throw Error('Required command failed: '+ args[0]);
  return stdout;
}
try {
  const [planFile, expectedPlan, output] = process.argv.slice(2);
  const planBytes = readFileSync(planFile);
  requirePin(planFile, expectedPlan);
  const plan = strictInput(planBytes);
  // These are enrolled by a separate caller, not discovered from a project.
  const {node,npm,inputs,environment} = plan;
  // No local module is evaluated before its bytes have been checked.
  requirePin(node,plan.nodeSha256);
  requirePin(npm,plan.npmSha256);
  if (Object.hasOwn(plan.pins,node) || Object.hasOwn(plan.pins,npm)) throw Error('Overlapping executable pins');
  const helpers=['inventory.mjs','audit-evidence.mjs','verify.mjs','scope.mjs'].map(name=>resolve(here,name));
  for (const file of helpers) {
    if (!Object.hasOwn(plan.pins,file)) throw Error('Missing mandatory helper pin: '+file);
  }
  const pins = {[node]:plan.nodeSha256,[npm]:plan.npmSha256,...plan.pins};
  for (const [file,digest] of Object.entries(pins)) requirePin(file,digest);
  const {inventory}=await import(pathToFileURL(helpers[0]).href);
  const checkClosure=(root,expected)=>{
    if (!/^[0-9a-f]{64}$/.test(expected) || inventory(root).sha256!==expected) throw Error('Executable closure mismatch: '+root);
  };
  const npmRoot=dirname(dirname(npm));
  checkClosure(npmRoot,plan.npmClosureSha256);
  if (!/^[0-9a-f]{64}$/.test(plan.producerClosureSha256 ?? '')) throw Error('Missing independently enrolled producer closure');
  const pathEntries=environment.PATH.split(':');
  if (pathEntries[0]!==dirname(node) ||
      realpathSync(resolve(dirname(node),'npm'))!==npm) throw Error('Unenrolled npm executable lookup');
  const {verifyAudit}=await import(pathToFileURL(helpers[1]).href);
  const {verify,parseBom,preflightLock}=await import(pathToFileURL(helpers[2]).href);
  const root = {}, verifiedInputs = {};
  for(const role of ['toolchain','project']) {
    const input=inputs[role];
    requirePin(input.manifest,input.manifestSha256); requirePin(input.lock,input.lockSha256);
    const manifestBytes=readFileSync(input.manifest), lockBytes=readFileSync(input.lock);
    const manifest=strictInput(manifestBytes), lock=strictInput(lockBytes);
    preflightLock(manifest,lock);
    verifiedInputs[role]={manifestBytes,lockBytes,lock};
  }
  mkdirSync(output,{mode:0o700});
  for (const role of ['toolchain','project']) {
    const input=inputs[role], {manifestBytes,lockBytes,lock}=verifiedInputs[role];
    const cwd=resolve(output,role); mkdirSync(cwd,{mode:0o700});
    writeFileSync(resolve(cwd,'package.json'),manifestBytes);
    writeFileSync(resolve(cwd,'package-lock.json'),lockBytes);
    const prefix=resolve(output,role);
    // No candidate npm configuration is copied. Explicit environment and arguments.
    const common=['--ignore-scripts','--no-fund','--include=prod','--include=dev','--include=optional','--include=peer','--registry=https://registry.npmjs.org/'];
    checkClosure(npmRoot,plan.npmClosureSha256);
    run(node,cwd,[npm,'ci',...common,'--no-audit'],environment,prefix+'-install');
    checkClosure(npmRoot,plan.npmClosureSha256);
    const audit=run(node,cwd,[npm,'audit',...common,'--json'],environment,prefix+'-audit');
    const count=Object.keys(lock.packages).length-1;
    const auditReport=verifyAudit(audit,count);
    if (sha(readFileSync(resolve(cwd,'package.json')))!==input.manifestSha256 || sha(readFileSync(resolve(cwd,'package-lock.json')))!==input.lockSha256) throw Error('Install mutated locked input');
    root[role]={cwd,manifest:input.manifestSha256,lock:input.lockSha256,auditSha256:sha(audit),auditReport};
  }
  const producerRoot=root.toolchain.cwd;
  const producerModules=resolve(producerRoot,'node_modules');
  checkClosure(producerModules,plan.producerClosureSha256);
  const producer=resolve(producerRoot,'node_modules/@cyclonedx/cyclonedx-npm/bin/cyclonedx-npm-cli.js');
  for(const role of ['toolchain','project']) {
    const {cwd}=root[role], prefix=resolve(output,role), raw=prefix+'-raw.json', scoped=prefix+'-scoped.json';
    const manifest=resolve(cwd,'package.json'), lock=resolve(cwd,'package-lock.json');
    checkClosure(producerModules,plan.producerClosureSha256);
    run(node,cwd,[producer,'--package-lock-only','--flatten-components','--spec-version','1.5','--output-reproducible','--validate','--output-file',raw,'package.json'],environment,prefix+'-producer');
    checkClosure(producerModules,plan.producerClosureSha256);
    for (const file of helpers) requirePin(file,plan.pins[file]);
    run(node,cwd,[resolve(here,'scope.mjs'),manifest,lock,raw,role,producerRoot,scoped],environment,prefix+'-normalize');
    const bytes=readFileSync(scoped);
    const result=verify(strictInput(readFileSync(manifest)),strictInput(readFileSync(lock)),parseBom(bytes,'scoped'),role,'scoped');
    root[role]={...root[role],rawSbomSha256:sha(readFileSync(raw)),sbomSha256:sha(bytes),packages:result.packages,edges:result.edges,scopes:result.scopes};
  }
  for(const [file,digest] of Object.entries(pins)) requirePin(file,digest);
  checkClosure(npmRoot,plan.npmClosureSha256);
  checkClosure(producerModules,plan.producerClosureSha256);
  for(const role of ['toolchain','project']) {
    const {cwd,manifest,lock}=root[role];
    requirePin(resolve(cwd,'package.json'),manifest); requirePin(resolve(cwd,'package-lock.json'),lock);
  }
  console.log(JSON.stringify({status:'verified-dependency-execution',control:'dependencies',planSha256:expectedPlan,results:root}));
} catch (error) { console.error(error.message);process.exitCode=1; }
