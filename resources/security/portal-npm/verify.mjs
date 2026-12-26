// Independent npm lock verifier for E-097 (§17.7 / §32.2).
// Does not itself establish owner policy, producer provenance, schema validation or admission.
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

const PATH = 'cdx:npm:package:path';
const DEV = 'cdx:npm:package:development';
const fail = message => { throw new Error(message); };
const record = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const list = (value, label) => Array.isArray(value) ? value : fail('Missing list: ' + label);
const own = (value, key) => Object.hasOwn(value ?? {}, key);
const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const namePattern = /^(?:@[a-z0-9_.-]+\/)?[a-z0-9_.-]+$/;
const pathPattern = /^(?:node_modules\/(?:@[a-z0-9_.-]+\/)?[a-z0-9_.-]+\/)*node_modules\/(?:@[a-z0-9_.-]+\/)?[a-z0-9_.-]+$/;
const validName = name => typeof name === 'string' && namePattern.test(name) && !name.split('/').some(s => s === '.' || s === '..');
const fullName = component => component.group ? component.group + '/' + component.name : component.name;
const parent = path => path.includes('/node_modules/') ? path.slice(0,path.lastIndexOf('/node_modules/')) : '';
const pathName = path => path.slice(path.lastIndexOf('node_modules/') + 13);
const equalSets = (a,b) => a.size === b.size && [...a].every(x => b.has(x));

function property(component, name, required = false) {
  const matches = list(component.properties,'properties').filter(p => p?.name === name);
  if (matches.length > 1 || (required && matches.length !== 1) || matches.some(p=>typeof p.value !== 'string')) fail('Invalid property: '+name);
  return matches[0]?.value;
}

function checkLockRoot(project, lock) {
  if (!record(project) || !record(lock) || lock.lockfileVersion !== 3 || !record(lock.packages) || !record(lock.packages[''])) fail('Invalid lock');
  if (!validName(project.name) || lock.name !== project.name || lock.packages[''].name !== project.name) fail('Root identity mismatch');
  if (lock.packages[''].version !== project.version || lock.version !== project.version) fail('Root version mismatch');
  for (const field of ['dependencies','devDependencies','optionalDependencies','peerDependencies']) {
    const expected = project[field] ?? {}, actual = lock.packages[''][field] ?? {};
    if (!record(expected) || !record(actual) || !equalSets(new Set(Object.keys(expected)),new Set(Object.keys(actual))) || Object.keys(expected).some(k=>expected[k]!==actual[k])) fail('Manifest/lock mismatch: '+field);
  }
}

function checkIdentity(root, project, lock) {
  checkLockRoot(project, lock);
  if (root?.type !== 'application' || fullName(root) !== project.name || property(root,PATH,true) !== '') fail('Root identity mismatch');
  if (root.version !== project.version) fail('Root version mismatch');
  if (property(root,'cdx:npm:package:private') !== (project.private ? 'true' : undefined) || root.purl !== ('pkg:npm/'+project.name+(project.version?'@'+project.version:''))) fail('Root provenance mismatch');
}

function distribution(entry, path) {
  const match = /^(sha256|sha384|sha512)-([A-Za-z0-9+/]+={0,2})$/.exec(entry.integrity ?? '');
  if (!match) fail('Unsupported lock integrity: '+path);
  const size = {sha256:32,sha384:48,sha512:64}[match[1]], bytes = Buffer.from(match[2],'base64');
  if (bytes.length !== size || bytes.toString('base64') !== match[2]) fail('Invalid lock digest: '+path);
  let url;
  try { url = new URL(entry.resolved); } catch { fail('Invalid lock URL: '+path); }
  if (url.protocol !== 'https:' || url.hostname !== 'registry.npmjs.org' || url.port || url.username || url.password || url.hash || url.search) fail('Unexpected registry: '+path);
  return bytes;
}

function integrity(entry, component, path) {
  const bytes=distribution(entry,path), size=bytes.length;
  const refs=list(component.externalReferences,'externalReferences').filter(r=>r?.type==='distribution');
  if (refs.length!==1 || refs[0].url!==entry.resolved) fail('Distribution mismatch: '+path);
  const hashes=list(refs[0].hashes,'distribution hashes');
  if (hashes.length!==1 || hashes[0].alg!=='SHA-'+size*8 || hashes[0].content!==bytes.toString('hex')) fail('Digest mismatch: '+path);
}

const requirementFields = ['dependencies','devDependencies','optionalDependencies','peerDependencies'];
function registrySpecifier(value) {
  // This is not a semver parser: npm still checks range validity. Deny URI,
  // file, git, npm aliases, whitespace-only and other protocol specifiers.
  return typeof value==='string' && /^[0-9A-Za-z.*^~<>=| +\-]+$/.test(value)
    && value.trim()!=='' && !value.startsWith('-');
}
function checkRequirements(entry, path) {
  for (const field of requirementFields) {
    if (!own(entry,field)) continue;
    if (!record(entry[field]) || Object.entries(entry[field]).some(([name,spec])=>!validName(name)||!registrySpecifier(spec))) {
      fail('Unsupported registry requirement: '+path+' '+field);
    }
  }
}
function checkOverrides(tree) {
  if (!record(tree)) fail('Unsupported override map');
  for (const [name,value] of Object.entries(tree)) {
    if (name!=='.' && !validName(name)) fail('Unsupported override selector');
    if (record(value)) checkOverrides(value);
    else if (!registrySpecifier(value)) fail('Unsupported override specifier');
  }
}

// Preflight must run before npm sees any candidate-controlled manifest or lock.
// The post-install verifier independently checks graph, identities and scopes.
export function preflightLock(project, lock) {
  checkLockRoot(project,lock);
  if (own(project,'workspaces') || own(lock.packages[''],'workspaces')) fail('Unsupported root workspace');
  checkRequirements(project,'manifest');
  if (own(project,'overrides')) checkOverrides(project.overrides);
  for (const [path,entry] of Object.entries(lock.packages)) {
    if (!record(entry)) fail('Malformed lock entry: '+path);
    checkRequirements(entry,path);
    if (!path) continue;
    if (!pathPattern.test(path) || path.split('/').some(s=>s==='.'||s==='..')
        || entry.link===true || own(entry,'name') || !registrySpecifier(entry.version)) fail('Unsupported lock entry: '+path);
    distribution(entry,path);
  }
}

function license(entry, component, path) {
  const licenses=list(component.licenses,'licenses');
  if (typeof entry.license!=='string' || !entry.license || licenses.length!==1) fail('Unsupported license: '+path);
  const item=licenses[0];
  if ((item.expression ?? item.license?.id ?? item.license?.name)!==entry.license) fail('License mismatch: '+path);
}

function classify(entry, component, path, role) {
  for (const flag of ['dev','optional','devOptional']) if (own(entry,flag) && typeof entry[flag]!=='boolean') fail('Invalid lock scope: '+path);
  // npm devOptional is ambiguous for this narrow profile; never silently classify it.
  if (entry.devOptional) fail('Unsupported mixed scope: '+path);
  if (property(component,DEV) !== (entry.dev ? 'true' : undefined) || component.scope !== (entry.optional ? 'optional' : undefined)) fail('Scope mismatch: '+path);
  return {scope: role==='toolchain' ? 'toolchain' : entry.dev ? 'development' : 'runtime', optional:Boolean(entry.optional)};
}

function resolve(packages,path,name,peer) {
  if (!validName(name)) fail('Invalid requirement: '+name);
  if (peer) path=parent(path);
  for (;;) {
    const candidate=(path?path+'/':'')+'node_modules/'+name;
    if (own(packages,candidate)) return candidate;
    if (!path) return null;
    path=parent(path);
  }
}

function requiredPaths(packages, path, optionalMissing) {
  const entry=packages[path];
  const fields=['dependencies','optionalDependencies','peerDependencies',...(!path?['devDependencies']:[])];
  for (const field of fields) if (own(entry,field) && !record(entry[field])) fail('Malformed requirement map: '+path);
  const names=new Set(fields.flatMap(field=>Object.keys(entry[field]??{})));
  const expected=new Set();
  for (const name of names) {
    const peer=own(entry.peerDependencies,name)&&!own(entry.dependencies,name)&&!own(entry.optionalDependencies,name);
    const found=resolve(packages,path,name,peer);
    if (found) expected.add(found);
    else if (own(entry.optionalDependencies,name)|| (peer&&entry.peerDependenciesMeta?.[name]?.optional===true)) optionalMissing.push({path,name});
    else fail('Unresolved requirement: '+path+' '+name);
  }
  return expected;
}

// This research profile accepts only the pinned producer's exact JSON encoding.
// A duplicate member, invalid UTF-8, or noncanonical whitespace cannot survive round-trip.
export function parseBom(bytes,mode='raw') {
  const text=new TextDecoder('utf-8',{fatal:true,ignoreBOM:true}).decode(bytes);
  const document=JSON.parse(text);
  const canonical=JSON.stringify(document,null,2)+(mode==='scoped'?'\n':'');
  if (text!==canonical) fail('Noncanonical SBOM bytes');
  return document;
}
export function verify(project,lock,bom,role,mode='raw') {
  if (!['raw','scoped'].includes(mode)) fail('Unknown verification mode');
  if (!['project','toolchain'].includes(role)) fail('Unknown inventory role');
  if (bom?.bomFormat!=='CycloneDX'||bom.specVersion!=='1.5') fail('Unsupported SBOM');
  const root=bom.metadata?.component;
  checkIdentity(root,project,lock);
  const producer=list(bom.metadata.tools?.components,'producer tools').filter(c=>c.group==='@cyclonedx'&&c.name==='cyclonedx-npm');
  if (producer.length!==1||producer[0].version!=='7.0.1') fail('Producer identity mismatch');
  const components=[root,...list(bom.components,'components')];
  const packages=lock.packages, paths=new Map(), refs=new Map(), scopes={}, optionalMissing=[];
  const classified=[];
  for (const c of components) {
    const path=property(c,PATH,true), ref=c['bom-ref'];
    if (typeof ref!=='string'||!ref||paths.has(path)||refs.has(ref)||!own(packages,path)) fail('Duplicate or unknown component identity: '+path);
    paths.set(path,ref);refs.set(ref,path);
    if (!path) continue;
    const entry=packages[path];
    if (!pathPattern.test(path)||path.split('/').some(s=>s==='.'||s==='..')||entry.link===true||entry.name!==undefined||c.type!=='library'||fullName(c)!==pathName(path)||typeof entry.version!=='string'||c.version!==entry.version) fail('Package identity mismatch: '+path);
    const purl='pkg:npm/'+(c.group?encodeURIComponent(c.group)+'/':'')+c.name+'@'+c.version;
    if (c.purl!==purl) fail('Package URL mismatch: '+path);
    integrity(entry,c,path);license(entry,c,path);
    const classification=classify(entry,c,path,role);
    const governed=property(c,'scope');
    if (governed!==(mode==='scoped'?classification.scope:undefined)) fail('Governed scope mismatch: '+path);
    scopes[classification.scope]=(scopes[classification.scope]??0)+1;
    classified.push({path,...classification});
  }
  if (paths.size!==Object.keys(packages).length) fail('Incomplete inventory');
  const seen=new Set();let edges=0;
  for (const row of list(bom.dependencies,'dependency rows')) {
    if (!record(row)||!refs.has(row.ref)||seen.has(row.ref)) fail('Duplicate or unknown dependency row');
    seen.add(row.ref);
    const path=refs.get(row.ref), dependencies=list(row.dependsOn??[],'dependsOn');
    if (new Set(dependencies).size!==dependencies.length||dependencies.some(ref=>!refs.has(ref))) fail('Duplicate or dangling dependency');
    const expected=requiredPaths(packages,path,optionalMissing);
    if (!equalSets(expected,new Set(dependencies.map(ref=>refs.get(ref))))) fail('Dependency edges mismatch: '+path);
    edges+=expected.size;
  }
  if (seen.size!==paths.size) fail('Missing dependency row');
  return {role,packages:components.length-1,edges,scopes,optional:classified.filter(c=>c.optional).length,optionalMissing,classified};
}

if (process.argv[1] && import.meta.url===pathToFileURL(process.argv[1]).href) {
  try {
    const [manifest,lock,sbom,role,mode]=process.argv.slice(2);
    const inputs=[manifest,lock,sbom].map(p=>readFileSync(p));
    const result=verify(JSON.parse(inputs[0]),JSON.parse(inputs[1]),parseBom(inputs[2],mode),role,mode);
    console.log(JSON.stringify({status:'verified-lock-correspondence',inputHashes:inputs.map(hash),...result},null,2));
  } catch (error) { console.error(error.message);process.exitCode=1; }
}
