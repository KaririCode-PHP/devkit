import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';
import { readFileSync } from 'node:fs';
import { safeMarkdown } from './safe-markdown.mjs';

const contexts = JSON.parse(readFileSync(new URL('./generated-content-map.json',import.meta.url),'utf8'));

export default defineConfig({
  output: 'static',
  markdown: { remarkPlugins: [[safeMarkdown, { contexts }]] },
  integrations: [
    starlight({
      title: 'KaririCode Engineering Portal',
      description: 'Trust, where skill meets purpose. Source-driven engineering documentation.',
      customCss: ['./src/styles/portal.css'],
      sidebar: [{ label: 'Components', autogenerate: { directory: 'components' } }],
    }),
  ],
});
