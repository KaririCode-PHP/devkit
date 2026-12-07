// Presentation projection only: do not infer dependencies or certify metrics.
const list = value => Array.isArray(value) ? value : [];
const string = value => typeof value === 'string' ? value : '';
const number = value => typeof value === 'number' && Number.isFinite(value) ? value : null;
const compare = (a,b) => a < b ? -1 : a > b ? 1 : 0;

export function projectGraph(nodes, edges, cycles, mode) {
  const byName = new Map();
  for (const row of list(nodes)) {
    const name = string(mode === 'component' ? row?.package : row?.name);
    // The global PHP namespace is a valid empty namespace name.
    if ((name === '' && !(mode === 'namespace' && row?.name === '')) || byName.has(name)) throw new Error('Invalid or duplicate graph node');
    byName.set(name, {
      name, label: name || '(global namespace)', kind: string(row.kind) || mode,
      incoming: number(row.incoming), outgoing: number(row.outgoing),
      instability: number(row.instability), abstractness: number(row.abstractness), distance: number(row.distance),
      cyclic: false
    });
  }
  const projected = [];
  for (const row of list(edges)) {
    if (!row || typeof row.from !== 'string' || typeof row.to !== 'string' || !byName.has(row.from)) throw new Error('Unknown graph edge source');
    if (mode === 'declaration' && row.status !== 'internal') {
      if (!['outside-inventory','ambiguous'].includes(row.status)) throw new Error('Unknown graph edge status');
      // Retain unresolved references for the table, never invent a graph node.
    } else if (!byName.has(row.to)) throw new Error('Unknown graph edge target');
    projected.push({from:row.from,to:row.to,relation:string(row.relation) || 'dependency',
      status:mode === 'declaration' ? row.status : 'internal', references:number(row.references) ?? 1,
      path:string(row.path),line:number(row.line)});
  }
  for (const cycle of list(cycles)) {
    if (!Array.isArray(cycle)) throw new Error('Invalid cycle');
    for (const name of cycle) {
      if (!byName.has(name)) throw new Error('Unknown cycle node');
      byName.get(name).cyclic = true;
    }
  }
  return {mode,nodes:[...byName.values()].sort((a,b)=>compare(a.name,b.name)),edges:projected,cycles:list(cycles)};
}

export function buildExplorer(bundles, federation = null, preview = false) {
  const graphs = [];
  const identities = new Map();
  for (const bundle of bundles) {
    if (bundle?.schemaVersion !== '1.0' || bundle.passed !== true || bundle.catalog?.passed !== true
      || (!preview && bundle.catalog.publicationRequired !== true)) throw new Error('Explorer bundle not admitted');
    for (const component of list(bundle.catalog.components)) {
      const key = component.package + '@' + component.version;
      if (identities.has(key) || typeof component.artifactSha256 !== 'string' || !/^[a-f0-9]{64}$/.test(component.artifactSha256)) throw new Error('Invalid component identity');
      identities.set(key,component);
    }
    for (const page of list(bundle.pages)) {
      if (page?.content?.format !== 'architecture') continue;
      const key = page.route.package + '@' + page.route.version;
      if (!identities.has(key)) throw new Error('Architecture page has no component identity');
      const report = page.content.report;
      if (report?.schemaVersion !== '1.1') throw new Error('Unsupported architecture report');
      for (const [mode,section] of [['declaration',report],['namespace',report.namespaces]]) {
        if (!Array.isArray(section?.nodes) || !Array.isArray(section?.edges) || !Array.isArray(section?.cycles)) throw new Error('Incomplete architecture report');
        graphs.push({id:key+':'+mode,title:key+' — '+mode, ...projectGraph(section.nodes,section.edges,section.cycles,mode)});
      }
    }
  }
  if (federation !== null) {
    if (federation?.schemaVersion !== '1.1' || federation.passed !== true || (!preview && federation.publicationRequired !== true)) throw new Error('Federation not admitted');
    const components = list(federation.components);
    const seen = new Set();
    for (const component of components) {
      const matches = [...identities.values()].filter(c=>c.package===component.package && c.artifactSha256===component.sha256 && c.revision===component.revision && c.tag===component.tag);
      if (matches.length !== 1 || seen.has(component.package)) throw new Error('Federation identity mismatch');
      seen.add(component.package);
    }
    if (components.length !== identities.size || seen.size !== identities.size) throw new Error('Federation scope mismatch');
    const graph = federation.componentGraph;
    if (!Array.isArray(graph?.nodes) || !Array.isArray(graph?.edges) || !Array.isArray(graph?.cycles)
      || graph.nodes.length !== seen.size || graph.nodes.some(n=>!seen.has(n.package))) throw new Error('Invalid federation graph scope');
    graphs.push({id:'federation:component',title:'Federation — components',...projectGraph(graph.nodes,graph.edges,graph.cycles,'component')});
  }
  graphs.sort((a,b)=>compare(a.id,b.id));
  if (new Set(graphs.map(g=>g.id)).size !== graphs.length) throw new Error('Duplicate graph identity');
  return {schemaVersion:'1.0',graphs};
}

// Bound the SVG; the table can still inspect every filtered edge.
export function selectGraph(graph, query='', limit=60) {
  const q = query.trim().toLowerCase();
  const matches = graph.nodes.filter(n=>n.label.toLowerCase().includes(q));
  const nodes = matches.slice(0,limit);
  const names = new Set(nodes.map(n=>n.name));
  const selected = new Set(matches.map(n=>n.name));
  return {nodes,edges:graph.edges.filter(e=>e.status==='internal'&&names.has(e.from)&&names.has(e.to)),
    references:graph.edges.filter(e=>!q||selected.has(e.from)||selected.has(e.to)||e.to.toLowerCase().includes(q)),
    total:matches.length,truncated:matches.length>nodes.length};
}

export function explorerHtml(data) {
  // JSON is inert, and less-than is escaped to prevent closing the script tag.
  const payload = JSON.stringify(data).replace(/</g,'\\u003c').replace(/\u2028/g,'\\u2028').replace(/\u2029/g,'\\u2029');
  return '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    + '<title>Architecture Explorer | KaririCode</title><style>'
    + 'body{font:16px/1.5 system-ui;color:#e9eef0;background:#101719;margin:0}main{max-width:90rem;margin:auto;padding:1.5rem}a{color:#a3e2d3}label{display:block;margin:.6rem 0}select,input{font:inherit;color:inherit;background:#182427;border:1px solid #536568;padding:.5rem;max-width:100%;box-sizing:border-box}svg{width:100%;height:auto;background:#182427;border:1px solid #536568}table{width:100%;border-collapse:collapse}th,td{padding:.5rem;text-align:left;border-bottom:1px solid #536568;overflow-wrap:anywhere}.scroll{overflow:auto}button{font:inherit;color:inherit;background:transparent;border:1px solid #536568;padding:.3rem}a:focus,button:focus,input:focus,select:focus{outline:2px solid #a3e2d3}#status{color:#a3e2d3}svg text{font:12px system-ui;fill:#e9eef0}svg circle{fill:#25816d;stroke:#a3e2d3;stroke-width:1.5}svg circle.cycle{stroke:#f6bc68;stroke-width:3}svg line{stroke:#91adb1;stroke-width:1.5}</style>'
    + '<main><a href="/">Documentation home</a><h1>Architecture Explorer</h1><p>Declared dependencies only. Cycles and metrics are diagnostic, not runtime guarantees.</p>'
    + '<label>Graph <select id="graphs"></select></label><label>Filter by name <input id="query" type="search"></label><p id="status" role="status"></p>'
    + '<svg id="graph" viewBox="0 0 1000 720" role="img" aria-label="Filtered dependency graph"></svg><h2>Node metrics</h2><div class="scroll"><table><thead><tr><th>Name</th><th>Incoming</th><th>Outgoing</th><th>I</th><th>A</th><th>D</th><th>Cycle</th></tr></thead><tbody id="nodes"></tbody></table></div>'
    + '<h2>Dependency references</h2><p id="reference-status"></p><button id="more" type="button">Show more references</button><div class="scroll"><table><thead><tr><th>From</th><th>To</th><th>Relation</th><th>Status</th><th>Source</th><th>Count</th></tr></thead><tbody id="edges"></tbody></table></div></main>'
    + '<script type="application/json" id="data">'+payload+'</script><script>('+browser.toString()+')();</script></html>';
}

function browser() {
  const data=JSON.parse(document.getElementById('data').textContent);
  const picker=document.getElementById('graphs'), query=document.getElementById('query');
  const svg=document.getElementById('graph'), ns='http://www.w3.org/2000/svg';
  const nodeTable=document.getElementById('nodes'), edgeTable=document.getElementById('edges');
  const status=document.getElementById('status'), referenceStatus=document.getElementById('reference-status'), more=document.getElementById('more');
  let edgeLimit=100;
  function element(tag,attrs={},value=null) {
    const e=document.createElementNS(ns,tag);
    for(const [key,v] of Object.entries(attrs))e.setAttribute(key,String(v));
    if(value!==null)e.textContent=value;
    return e;
  }
  function tr(values) {
    const row=document.createElement('tr');
    for(const value of values){const cell=document.createElement('td');cell.textContent=value??'—';row.append(cell)}
    return row;
  }
  for(const graph of data.graphs){const option=document.createElement('option');option.value=graph.id;option.textContent=graph.title;picker.append(option)}
  try{const id=decodeURIComponent(location.hash.slice(1));if(data.graphs.some(g=>g.id===id))picker.value=id}catch{}
  function render(){
    svg.replaceChildren();nodeTable.replaceChildren();edgeTable.replaceChildren();
    const g=data.graphs.find(x=>x.id===picker.value);
    if(!g){status.textContent='No architecture graphs available.';more.disabled=true;return}
    const q=query.value.trim().toLowerCase();
    const matches=g.nodes.filter(n=>n.label.toLowerCase().includes(q)),nodes=matches.slice(0,60);
    const names=new Set(nodes.map(n=>n.name)),selected=new Set(matches.map(n=>n.name));
    const edges=g.edges.filter(e=>e.status==='internal'&&names.has(e.from)&&names.has(e.to));
    const refs=g.edges.filter(e=>!q||selected.has(e.from)||selected.has(e.to)||e.to.toLowerCase().includes(q));
    status.textContent=nodes.length+' of '+matches.length+' matching nodes · '+edges.length+' visible internal references. '+(matches.length>60?'Narrow the filter to inspect more.':'')+' Amber outlines indicate recorded cycles.';
    const defs=element('defs'), marker=element('marker',{id:'arrow',markerWidth:8,markerHeight:8,refX:7,refY:3,orient:'auto'});
    marker.append(element('path',{d:'M0,0 L7,3 L0,6 Z',fill:'#91adb1'}));defs.append(marker);svg.append(defs);
    const pos=new Map();
    nodes.forEach((node,i)=>{const angle=2*Math.PI*i/Math.max(nodes.length,1)-Math.PI/2;pos.set(node.name,[500+360*Math.cos(angle),360+270*Math.sin(angle)])});
    for(const e of edges){
      const [x1,y1]=pos.get(e.from),[x2,y2]=pos.get(e.to);
      const length=Math.hypot(x2-x1,y2-y1);
      if(length>0){svg.append(element('line',{x1:x1+(x2-x1)*10/length,y1:y1+(y2-y1)*10/length,x2:x2-(x2-x1)*12/length,y2:y2-(y2-y1)*12/length,'marker-end':'url(#arrow)'}))}
      else{svg.append(element('path',{d:'M '+x1+' '+(y1-10)+' c -28 -35 28 -35 0 0',fill:'none',stroke:'#91adb1','marker-end':'url(#arrow)'}))}
    }
    for(const n of nodes){
      const [x,y]=pos.get(n.name),group=element('g');group.append(element('title',{},n.label),element('circle',{cx:x,cy:y,r:9,class:n.cyclic?'cycle':''}));
      if(nodes.length<=20)group.append(element('text',{x,y:y+24,'text-anchor':'middle'},n.label.length>45?n.label.slice(0,42)+'…':n.label));
      svg.append(group);
      const row=tr([n.label,n.incoming,n.outgoing,n.instability,n.abstractness,n.distance,n.cyclic?'yes':'no']);
      const button=document.createElement('button');button.type='button';button.textContent=n.label;button.addEventListener('click',()=>{query.value=n.label;edgeLimit=100;render()});
      row.cells[0].replaceChildren(button);nodeTable.append(row);
    }
    for(const e of refs.slice(0,edgeLimit))edgeTable.append(tr([e.from,e.to,e.relation,e.status,e.path+(e.line?':'+e.line:''),e.references]));
    referenceStatus.textContent=Math.min(edgeLimit,refs.length)+' of '+refs.length+' matching references';
    more.disabled=edgeLimit>=refs.length;
  }
  picker.addEventListener('change',()=>{query.value='';edgeLimit=100;render()});
  query.addEventListener('input',()=>{edgeLimit=100;render()});
  more.addEventListener('click',()=>{edgeLimit+=100;render()});
  render();
}
