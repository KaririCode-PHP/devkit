# Astro/Starlight presentation reference

A separate Node application using DevKit's admitted page bundles. It is not a deployed production site or the approved KaririCode visual identity. The colors and typography are provisional.

Use Node.js 22.12 or newer. From this directory:

~~~sh
npm install
npm test
npm run prepare:docs -- /absolute/path/pages.json
npm run build
npm run preview
~~~

Use a fresh checkout without src/content/docs for each preparation; it is generated and ignored. Multiple distinct versions are supported. For unpublished bundles, explicitly pass --preview after the npm argument separator. The generated root and component pages are rendered with Starlight's docs collection and native search. Source Markdown is rechecked by SHA-256; raw HTML is rendered as text, images are omitted and unapproved relative links are reduced to labels. Full link remapping and asset hydration remain future work. English interface; known document locale is displayed, not translated. Engineering tables are not an interactive graphical layout.

Only use trusted, disclosure-reviewed page bundles. A self-consistent bundle is not an authenticated release. The reference does not acquire repositories or deploy. npm dependency lockfile and the full Astro build must be produced/validated in a network-enabled environment before production adoption. DevKit itself acquires no new production dependencies.

See the Starlight manual setup and configuration reference for the collection loader and static build contract.
