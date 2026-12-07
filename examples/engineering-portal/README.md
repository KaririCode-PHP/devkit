# Engineering Portal reference consumer

This is a dependency-free Node.js reference build, not the final Astro/Starlight portal or the official KaririCode design system. It consumes page bundles already admitted by DevKit; never feed untrusted or unauthorized artifacts directly into a public build.

From each component checkout, generate the knowledge export and the page bundle outside inventoried paths:

~~~sh
kcode docs:export --release=v1.2.3 > /tmp/knowledge.json
kcode docs:portal:content /tmp/knowledge.json > /tmp/pages.json
~~~

From this example directory:

~~~sh
node --test build.test.mjs
node build.mjs /tmp/new-portal /tmp/pages.json
~~~

Serve the generated directory at the site root using a static web server. Multiple bundles can be provided, including distinct versions of one package. The output directory must not exist. Preview bundles require the explicit --preview flag. The consumer provides component/version navigation, text search over Markdown and API metadata, a bounded escaped Markdown renderer, API tables, a filterable dependency table, namespace metrics, traceability and evidence source identities. Raw HTML and code are escaped; inline Markdown links, lists, tables, rich diagrams and full Markdown semantics are not rendered. No network requests or deployments are performed. Production use requires a separate trusted acquisition process, authorization and disclosure review. Generated data may contain proprietary technical information.

The final portal should replace this reference renderer with a dedicated presentation application, complete Markdown rendering, accessible graph visualization, localization, the approved visual identity and a deployment pipeline.
