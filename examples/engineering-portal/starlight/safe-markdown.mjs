// Conservative AST policy. Raw HTML becomes text, remote images are not fetched,
// and only anchors, HTTPS links and generated component paths remain links.
export function safeMarkdown() {
  return tree => {
    function walk(node) {
      if (!Array.isArray(node.children)) return;
      node.children = node.children.map(child => {
        if (child.type === 'html') return { type: 'text', value: child.value };
        if (child.type === 'image' || child.type === 'imageReference') {
          return { type: 'text', value: child.alt ?? '[image omitted]' };
        }
        if (child.type === 'linkReference') return { type: 'span', children: child.children ?? [] };
        if (child.type === 'definition') return { type: 'text', value: '' };
        if (child.type === 'link') {
          const url = String(child.url ?? '');
          if (!/^\/architecture-explorer\/(?:#[a-zA-Z0-9_.%:-]+)?$/.test(url) && !url.startsWith('#') && !/^https:\/\/[^\s\\]+$/i.test(url)
            && !/^\/components\/[a-z0-9_.\/-]+\/?$/i.test(url)) {
            return { type: 'text', value: (child.children ?? []).map(c => c.value ?? '').join('') };
          }
          if (url.startsWith('/components/') && url.split('/').some(s => s === '.' || s === '..')) {
            return { type: 'text', value: (child.children ?? []).map(c => c.value ?? '').join('') };
          }
        }
        walk(child);
        return child;
      }).flatMap(child => child.type === 'span' ? child.children.map(c => ({type:'text', value:c.value ?? ''})) : [child]);
    }
    walk(tree);
  };
}
