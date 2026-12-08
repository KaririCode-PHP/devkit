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

## Interactive architecture explorer

Preparation emits a static SVG explorer at /architecture-explorer/. It shows declarations and namespaces from the admitted reports, with search, cycle outlines, scoped metrics and paginated reference rows. The SVG is limited to 60 matching nodes; narrow the filter for larger graphs. Outside-inventory and ambiguous references remain in the table without invented graph nodes. An optional explicit federation report enables a component graph:

~~~sh
npm run prepare:docs -- --federation=/tmp/federation.json /tmp/pages-a.json /tmp/pages-b.json
~~~

The federation must cover exactly the same admitted component artifact identities (package, digest, revision and tag). It is not recomputed by the renderer. Both generated directories must be absent in a fresh build; discard a partial output on failure. No claim of report authentication is made. Deployment must serve at the site root.

## Design and content experience

The official site uses the message “Trust, where skill meets purpose”. The token set is provisional; no verified logo is bundled. Source locales use README conventions and explicit .en.md / .pt-br.md suffixes, with links between unique variants of the same component/version. Other locale metadata is unknown; the UI remains English. Relative Markdown links (including reference definitions) are remapped only to admitted documents; unknown references become text. Raster images in docs/assets are carried as hash-checked base64 payloads and emitted under content-addressed /portal-assets/ paths. PNG, JPEG and WebP signatures are checked; SVG, HTML, remote images and arbitrary files are excluded. Signature checks are not full image decoding. Rebuild from a fresh checkout: generated-content-map.json and public/portal-assets must also be absent. The Astro build must still be validated in a network-enabled environment.

This generic reference is not the KaririCode Engineering Portal. Customize the site title, branding and publication policy in your own downstream application. DevKit requires neither that portal nor a KaririCode package namespace.
