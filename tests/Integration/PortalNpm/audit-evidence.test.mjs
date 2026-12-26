import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {verifyAudit} from '../../../resources/security/portal-npm/audit-evidence.mjs';

const fixture = readFileSync(new URL('./fixtures/project-audit.json', import.meta.url));
const serialize = value => Buffer.from(JSON.stringify(value,null,2)+'\n');
test('actual project report: 452 dependencies',()=>assert.equal(verifyAudit(fixture,452).dependencies.total,452));
test('actual producer report includes npm root count',()=>assert.equal(verifyAudit(readFileSync(new URL('./fixtures/toolchain-audit.json', import.meta.url)),34).dependencies.total,34));

for(const [name,change] of [
  ['version',r=>r.auditReportVersion=1],
  ['unknown top-level field',r=>r.error='unavailable'],
  ['nonzero severity',r=>r.metadata.vulnerabilities.high=1],
  ['nonzero total',r=>r.metadata.vulnerabilities.total=1],
  ['nonzero vulnerability detail',r=>r.vulnerabilities.evil={}],
  ['missing severity',r=>delete r.metadata.vulnerabilities.high],
  ['numeric string',r=>r.metadata.vulnerabilities.total='0'],
  ['missing dependency',r=>r.metadata.dependencies.total=451],
  ['missing scope',r=>delete r.metadata.dependencies.optional],
  ['negative scope',r=>r.metadata.dependencies.dev=-1],
  ['extra scope',r=>r.metadata.dependencies.other=0],
  ['fractional count',r=>r.metadata.dependencies.prod=345.5],
  ['malformed vulnerability map',r=>r.vulnerabilities=[]],
  ['missing metadata',r=>delete r.metadata],
]) {
  test('reject '+name,()=>{const r=JSON.parse(fixture);change(r);assert.throws(()=>verifyAudit(serialize(r),452));});
}
test('reject count-preserving duplicate severity',()=>assert.throws(()=>verifyAudit(Buffer.from(fixture.toString().replace('"high": 0','"high": 1, "high": 0')),452)));
test('reject invalid UTF8',()=>assert.throws(()=>verifyAudit(Buffer.concat([fixture,Buffer.from([0xff])]),452)));
test('reject missing report',()=>assert.throws(()=>verifyAudit(Buffer.alloc(0),452)));
test('reject audit for unrelated smaller lock',()=>assert.throws(()=>verifyAudit(fixture,34)));
