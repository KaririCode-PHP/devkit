import test from 'node:test';
import assert from 'node:assert/strict';
import { compile, markdown } from './build.mjs';

const bundle = (version = 'v1.0.0', published = true) => {
  const prefix = '/components/kariricode/demo/' + version + '/';
  const route = {path: prefix, package: 'kariricode/demo', version, kind: 'overview', title: 'Demo'};
  const doc = {...route, path: prefix + 'documents/' + 'a'.repeat(64) + '/', kind: 'document', title: '<script>alert(1)</script>'};
  return {schemaVersion: '1.0', passed: true, catalog: {passed: true, publicationRequired: published, routes: [route, doc]}, pages: [
    {route, content: {format: 'navigation'}},
    {route: doc, content: {format: 'markdown', text: '# Heading\n\n<script>alert(1)</script>\n\n~~~php\n<?php echo 1;\n~~~'}}
  ]};
};

test('escapes raw HTML and renders headings and fenced code', () => {
  const html = markdown('# Header\n\n<script>x</script>\n\n~~~php\n<?php\n~~~');
  assert.match(html, /<h2>Header<\/h2>/);
  assert.match(html, /&lt;script&gt;/);
  assert.match(html, /<pre><code>&lt;\?php/);
  assert.doesNotMatch(html, /<script>/);
});

test('builds versioned pages and searchable content', () => {
  const output = compile([bundle(), bundle('v2.0.0')]);
  assert.equal(output.size, 5);
  assert.match(output.get('index.html'), /Heading/);
  assert.match(output.get('components/kariricode/demo/v1.0.0/index.html'), /v2\.0\.0/);
  assert.doesNotMatch(output.get('index.html'), /<script>alert\(1\)/);
});

test('rejects preview in production, duplicates, traversal and missing pages', () => {
  assert.throws(() => compile([bundle('v1.0.0', false)]), /not admitted/);
  assert.equal(compile([bundle('v1.0.0', false)], true).size, 3);
  assert.throws(() => compile([bundle(), bundle()]), /duplicate/);
  const bad = bundle();
  bad.pages[0].route.path = '/components/kariricode/demo/../';
  assert.throws(() => compile([bad]), /Invalid/);
  const incomplete = bundle();
  incomplete.pages.pop();
  assert.throws(() => compile([incomplete]), /inventory mismatch/);
});
