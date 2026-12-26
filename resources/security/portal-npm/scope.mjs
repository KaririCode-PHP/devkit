// Research-only deterministic enrichment; raw producer BOM is preserved.
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createRequire } from 'node:module';
import { verify, parseBom } from './verify.mjs';
const [manifest,lock,raw,role,producerRoot,output]=process.argv.slice(2);
const bytes=[manifest,lock,raw].map(path=>readFileSync(path));
const inputs=[JSON.parse(bytes[0]),JSON.parse(bytes[1]),parseBom(bytes[2])];
const evidence=verify(...inputs,role);
const scoped=structuredClone(inputs[2]);
const classes=new Map(evidence.classified.map(c=>[c.path,c.scope]));
for (const component of scoped.components) {
  if (component.properties.some(p=>p.name==='scope')) throw Error('Pre-existing governed scope');
  const path=component.properties.find(p=>p.name==='cdx:npm:package:path').value;
  const scope=classes.get(path);
  if (!scope) throw Error('Missing independently resolved scope');
  component.properties.push({name:'scope',value:scope});
}
// Invoke the exact locked producer's schema validator; no validation fallback.
const require=createRequire(resolve(producerRoot,'package.json'));
const {Validation}=require('@cyclonedx/cyclonedx-library');
if (Validation.JsonValidator.cannot!==false) throw Error('Schema validator unavailable');
const validator=new Validation.JsonValidator('1.5');
const serialized=JSON.stringify(scoped,null,2)+'\n';
const errors=await validator.validate(serialized);
if(errors!==null)throw Error('Invalid scoped CycloneDX: '+JSON.stringify(errors));
const verified=verify(inputs[0],inputs[1],parseBom(Buffer.from(serialized),'scoped'),role,'scoped');
for (const component of scoped.components) {
  const p=component.properties.find(p=>p.name==='cdx:npm:package:path').value;
  const scope=component.properties.filter(p=>p.name==='scope');
  if(scope.length!==1||scope[0].value!==classes.get(p))throw Error('Scope verification failed');
}
if(JSON.stringify(evidence)!==JSON.stringify(verified))throw Error('Enrichment changed inventory');
writeFileSync(output,serialized);
const sha=b=>createHash('sha256').update(b).digest('hex');
console.log(JSON.stringify({status:'research-only',role,manifestSha256:sha(bytes[0]),lockSha256:sha(bytes[1]),rawSbomSha256:sha(bytes[2]),scopedSbomSha256:sha(serialized),packages:evidence.packages,edges:evidence.edges,scopes:evidence.scopes,optionalMissing:evidence.optionalMissing,schema:'CycloneDX 1.5'},null,2));
