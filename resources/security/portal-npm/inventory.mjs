// Deterministic file closure for an enrolled executable tree; not an authority source.
import { createHash } from 'node:crypto';
import { lstatSync, readdirSync, readFileSync, readlinkSync, realpathSync } from 'node:fs';
import { resolve, relative, isAbsolute } from 'node:path';
import { pathToFileURL } from 'node:url';

const sha = bytes => createHash('sha256').update(bytes).digest('hex');
export function inventory(root) {
  if (realpathSync(root) !== root || !lstatSync(root).isDirectory()) throw Error('Noncanonical closure root');
  const entries = [];
  function walk(path) {
    for (const name of readdirSync(path).sort()) {
      const child = resolve(path, name);
      const key = relative(root, child);
      const stat = lstatSync(child), mode = stat.mode & 0o7777;
      if (stat.isDirectory()) {
        entries.push([key,'directory',mode]);
        walk(child);
      } else if (stat.isFile()) {
        entries.push([key,'file',mode,stat.size,sha(readFileSync(child))]);
      } else if (stat.isSymbolicLink()) {
        const link = readlinkSync(child);
        const target = realpathSync(child);
        const targetKey = relative(root,target);
        if (isAbsolute(link) || !targetKey || targetKey === '..' || targetKey.startsWith('../') ||
            !lstatSync(target).isFile()) throw Error('Untrusted closure symlink: '+key);
        entries.push([key,'link',link,targetKey]);
      } else throw Error('Unsupported closure entry: '+key);
    }
  }
  walk(root);
  return {entries:entries.length,sha256:sha(JSON.stringify(entries))};
}
if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  try { console.log(JSON.stringify(inventory(resolve(process.argv[2])))); }
  catch (error) { console.error(error.message); process.exitCode=1; }
}
