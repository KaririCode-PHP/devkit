import { defineConfig } from 'astro/config';
import starlight from '@astrojs/starlight';
import { safeMarkdown } from './safe-markdown.mjs';

export default defineConfig({
  output: 'static',
  markdown: { remarkPlugins: [safeMarkdown] },
  integrations: [
    starlight({
      title: 'KaririCode Engineering Portal',
      description: 'Source-driven component documentation, contracts and engineering evidence.',
      customCss: ['./src/styles/portal.css'],
      sidebar: [{ label: 'Components', autogenerate: { directory: 'components' } }],
    }),
  ],
});
