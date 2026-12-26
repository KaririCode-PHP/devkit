import { TextDecoder } from 'node:util';
const kinds = ['info', 'low', 'moderate', 'high', 'critical', 'total'];
const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);

// Accept only the exact npm 10.9.9 report contract, not a generic audit status.
export function verifyAudit(bytes, expectedTotal) {
  const raw = new TextDecoder('utf-8', {fatal: true}).decode(bytes);
  const report = JSON.parse(raw);
  // npm emits pretty JSON. This also refuses ambiguous duplicate members.
  if (raw !== JSON.stringify(report, null, 2) + '\n') throw Error('Noncanonical audit report');
  if (!object(report) || Object.keys(report).length !== 3 || report.auditReportVersion !== 2 ||
      !object(report.vulnerabilities) || Object.keys(report.vulnerabilities).length !== 0 ||
      !object(report.metadata?.vulnerabilities) || !object(report.metadata?.dependencies) ||
      Object.keys(report.metadata.vulnerabilities).length !== kinds.length ||
      !kinds.every(k => report.metadata.vulnerabilities[k] === 0) ||
      !Number.isSafeInteger(expectedTotal) || expectedTotal < 1 ||
      report.metadata.dependencies.total !== expectedTotal) {
    throw Error('Audit does not prove complete zero-advisory scope');
  }
  const dependencies = report.metadata.dependencies;
  const counts = ['prod', 'dev', 'optional', 'peer', 'peerOptional'];
  if (Object.keys(dependencies).length !== counts.length + 1 ||
      !counts.every(k => Number.isSafeInteger(dependencies[k]) && dependencies[k] >= 0 && dependencies[k] <= expectedTotal + 1)) {
    throw Error('Malformed dependency audit inventory');
  }
  return {reportVersion: 2, dependencies, vulnerabilities: report.metadata.vulnerabilities};
}
