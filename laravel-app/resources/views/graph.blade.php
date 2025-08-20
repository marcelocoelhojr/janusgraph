<!doctype html>
<html>
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Visualização do Grafo (JanusGraph)</title>
	<style>
		body { font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin: 0; }
		#toolbar { padding: 12px; display: flex; gap: 8px; align-items: center; border-bottom: 1px solid #ddd; }
		#cy { width: 100vw; height: calc(100vh - 56px); display: block; }
		input, button { padding: 8px; font-size: 14px; }
	</style>
	<script src="https://unpkg.com/cytoscape@3.26.0/dist/cytoscape.min.js"></script>
</head>
<body>
	<div id="toolbar">
		<strong>JanusGraph Demo</strong>
		<input id="personName" placeholder="Nome da pessoa" />
		<button onclick="addPerson()">Adicionar Pessoa</button>
		<input id="fromName" placeholder="De (nome)" />
		<input id="toName" placeholder="Para (nome)" />
		<input id="edgeLabel" placeholder="Rótulo da aresta (knows)" />
		<button onclick="addEdge()">Adicionar Aresta</button>
		<button onclick="loadGraph()">Recarregar</button>
		<span style="margin-left:12px"></span>
		<input id="searchTerm" placeholder="Buscar pessoa (substring)" />
		<button onclick="searchPersons()">Buscar</button>
		<input id="neighborsName" placeholder="Vizinhos de (nome)" />
		<input id="neighborsDepth" type="number" min="1" max="5" value="1" style="width:70px" />
		<button onclick="neighbors()">Vizinhos</button>
		<button onclick="clearHighlights()">Limpar</button>
	</div>
	<div id="cy"></div>

	<script>
	const api = (path, opts={}) => fetch(`/api${path}`, Object.assign({ headers: { 'Content-Type': 'application/json' } }, opts));

	async function addPerson() {
		const name = document.getElementById('personName').value.trim();
		if (!name) return alert('Informe um nome');
		await api('/graph/person', { method: 'POST', body: JSON.stringify({ name }) });
		await loadGraph();
	}

	async function addEdge() {
		const from = document.getElementById('fromName').value.trim();
		const to = document.getElementById('toName').value.trim();
		const label = document.getElementById('edgeLabel').value.trim() || 'knows';
		if (!from || !to) return alert('Informe de/para');
		await api('/graph/edge', { method: 'POST', body: JSON.stringify({ from, to, label }) });
		await loadGraph();
	}

	let cy;
	function render(elements) {
		if (!cy) {
			cy = cytoscape({
				container: document.getElementById('cy'),
				elements,
				style: [
					{ selector: 'node', style: { 'background-color': '#4f46e5', 'label': 'data(label)' } },
					{ selector: 'edge', style: { 'line-color': '#64748b', 'target-arrow-color': '#64748b', 'curve-style': 'bezier', 'target-arrow-shape': 'triangle', 'label': 'data(label)' } },
					{ selector: 'node.highlight', style: { 'background-color': '#f59e0b', 'border-color': '#111827', 'border-width': 2, 'width': 28, 'height': 28, 'z-index': 9999 } }
				],
				layout: { name: 'cose', animate: true }
			});
		} else {
			cy.elements().remove();
			cy.add(elements);
			cy.layout({ name: 'cose', animate: true }).run();
		}
	}

	async function loadGraph() {
		const res = await api('/graph');
		const data = await res.json();
		const idToLabel = (n) => n.name || String(n.id);
		const elements = [];
		for (const n of data.nodes || []) {
			elements.push({ data: { id: String(n.id), label: idToLabel(n) } });
		}
		for (const e of data.edges || []) {
			elements.push({ data: { id: String(e.id), source: String(e.out), target: String(e.in), label: e.label } });
		}
		render(elements);
	}

	function clearHighlights() {
		if (!cy) return;
		cy.nodes().removeClass('highlight');
	}

	async function searchPersons() {
		const term = document.getElementById('searchTerm').value.trim();
		if (!term) return alert('Informe um termo para buscar');
		const res = await api(`/graph/search?name=${encodeURIComponent(term)}`);
		const data = await res.json();
		if (!cy) await loadGraph();
		clearHighlights();
		const ids = (data.persons || []).map(p => String(p.id));
		for (const id of ids) {
			const el = cy.getElementById(id);
			if (el && el.nonempty()) el.addClass('highlight');
		}
		const highlighted = cy.nodes('.highlight');
		if (highlighted.nonempty()) {
			cy.fit(highlighted, 50);
		}
	}

	async function neighbors() {
		const name = document.getElementById('neighborsName').value.trim();
		const depthRaw = document.getElementById('neighborsDepth').value;
		const depth = Math.max(1, Math.min(5, parseInt(depthRaw || '1', 10)));
		if (!name) return alert('Informe o nome base para vizinhança');
		const res = await api(`/graph/neighbors?name=${encodeURIComponent(name)}&depth=${depth}`);
		const data = await res.json();
		if (!cy) await loadGraph();
		clearHighlights();
		const ids = (data.neighbors || []).map(n => String(n.id));
		for (const id of ids) {
			const el = cy.getElementById(id);
			if (el && el.nonempty()) el.addClass('highlight');
		}
		const highlighted = cy.nodes('.highlight');
		if (highlighted.nonempty()) {
			cy.fit(highlighted, 50);
		}
	}

	loadGraph();
	</script>
</body>
</html>
