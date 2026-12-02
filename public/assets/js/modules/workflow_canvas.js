/* تاریخچهٔ دادهٔ واقعی و مسیریابی مستقل بوم؛ بدون وابستگی به DOM. */
(function (root) {
  const clone = value => JSON.parse(JSON.stringify(value));
  class History {
    constructor(value, limit = 80) { this.limit = limit; this.reset(value); }
    reset(value) { this.present = clone(value); this.past = []; this.future = []; }
    commit(value) {
      if (JSON.stringify(value) === JSON.stringify(this.present)) return false;
      this.past.push(this.present);
      if (this.past.length > this.limit) this.past.shift();
      this.present = clone(value); this.future = []; return true;
    }
    undo() { if (!this.past.length) return null; this.future.push(this.present); this.present = this.past.pop(); return clone(this.present); }
    redo() { if (!this.future.length) return null; this.past.push(this.present); this.present = this.future.pop(); return clone(this.present); }
  }
  function arrange(draft) {
    const active = draft.statuses.filter(status => status.enabled);
    const ranks = new Map([[draft.start, 0]]);
    const queue = [draft.start];
    const destinations = new Map(active.map(status => [status.id, []]));
    for (const edge of draft.transitions) destinations.get(edge.from)?.push(edge.to);
    for (let i = 0; i < queue.length; i++) {
      const from = queue[i];
      for (const to of destinations.get(from) || []) {
        if (to === 'done' || to === 'cancelled' || ranks.has(to)) continue;
        ranks.set(to, ranks.get(from) + 1);
        queue.push(to);
      }
    }
    // Forward branches use their longest path in the user's stage order.
    // Backward correction cycles never increase ranks indefinitely.
    const order = new Map(active.map((status,index)=>[status.id,index]));
    for (const status of active) if (ranks.has(status.id)) for (const to of destinations.get(status.id)||[]) {
      if (to!==draft.start && to!=='done' && to!=='cancelled' && ranks.has(to) && order.get(to)>order.get(status.id)) ranks.set(to,Math.max(ranks.get(to),ranks.get(status.id)+1));
    }
    // Completion shortcuts do not determine the depth of the working stages.
    if (active.some(status => status.id === 'done')) ranks.set('done', Math.max(...ranks.values()) + 1);
    const last = Math.max(...ranks.values());
    const slots = new Map();
    const nodes = new Map();
    // Allocate reachable rows first. A disconnected/independent node must not
    // borrow a row later allocated to a reachable terminal in status-list order.
    const ordinary = active.filter(status => status.id !== 'cancelled');
    const ordered = [...ordinary.filter(status => ranks.has(status.id)), ...ordinary.filter(status => !ranks.has(status.id))];
    for (const status of ordered) {
      const rank = ranks.get(status.id) ?? last;
      const slot = slots.get(rank) || 0;
      slots.set(rank, slot + 1);
      nodes.set(status.id, {
        status, rank, x: status.x ?? 24 + (last - rank) * 210,
        y: status.y ?? 70 + slot * 112,
      });
    }
    const cancelled = active.find(status => status.id === 'cancelled');
    if (cancelled) {
      const bottom = Math.max(70, ...[...nodes.values()].map(node => node.y));
      nodes.set('cancelled', { status: cancelled, rank: last + 1,
        x: cancelled.x ?? 24 + last * 105, y: cancelled.y ?? bottom + 124 });
    }
    return nodes;
  }
  const normals = { left: [-1, 0], right: [1, 0], top: [0, -1], bottom: [0, 1] };
  const port = (node, side, offset = .5) => ({
    x: node.x + (side === 'left' ? 0 : side === 'right' ? 166 : 12 + 142 * offset),
    y: node.y + (side === 'top' ? 0 : side === 'bottom' ? 48 : 8 + 32 * offset),
  });
  // Display-only port/track allocation. Never mutate the transition or its role rules.
  function connectionPlan(nodes, edges) {
    const byId = new Map(nodes.map(node => [node.status.id, node]));
    const plan = new Map(), groups = new Map(), direct = [];
    for (const edge of edges) {
      const from = byId.get(edge.from), to = byId.get(edge.to);
      if (!from || !to) continue;
      const shortcut = edge.to === 'done' && to.rank > from.rank + 1;
      const reverse = edge.from !== 'cancelled' && edge.to !== 'cancelled' && from.rank > to.rank;
      const kind = shortcut ? 'direct' : reverse ? 'return' : 'step';
      const hint = { kind, source: edge.routing?.source || (shortcut ? 'top' : reverse ? 'bottom' : 'left'),
        target: edge.routing?.target || (shortcut ? 'top' : reverse ? 'bottom' : 'right') };
      plan.set(edge, hint);
      if (shortcut) direct.push({edge,from,to,hint});
      for (const [end, node, side] of [['source',from,hint.source],['target',to,hint.target]]) {
        const key = node.status.id + ':' + end + ':' + side;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push({hint,end,distance:Math.abs(from.x-to.x),other:end==='source'?to:from});
      }
    }
    for (const rows of groups.values()) {
      rows.sort((a,b) => b.distance-a.distance || a.other.y-b.other.y || a.other.status.id.localeCompare(b.other.status.id));
      rows.forEach((row,index) => { row.hint[row.end+'Offset'] = (index+1)/(rows.length+1); });
    }
    direct.sort((a,b) => Math.abs(a.from.x-a.to.x)-Math.abs(b.from.x-b.to.x) || a.edge.from.localeCompare(b.edge.from));
    direct.forEach(({hint},index) => { hint.trackY = Math.min(...nodes.map(node=>node.y)) - 40 - index*30; });
    return plan;
  }
  const simplify = points => points.filter((p, i) => !i || p.x !== points[i - 1].x || p.y !== points[i - 1].y);
  function path(points) {
    points = simplify(points);
    let out = `M${points[0].x} ${points[0].y}`;
    for (let i = 1; i < points.length - 1; i++) {
      const a = points[i - 1], b = points[i], c = points[i + 1];
      const ab = Math.hypot(b.x - a.x, b.y - a.y), bc = Math.hypot(c.x - b.x, c.y - b.y), r = Math.min(7, ab / 2, bc / 2);
      if (!r) continue;
      const before = { x: b.x + (a.x - b.x) * r / ab, y: b.y + (a.y - b.y) * r / ab };
      const after = { x: b.x + (c.x - b.x) * r / bc, y: b.y + (c.y - b.y) * r / bc };
      out += ` L${before.x} ${before.y} Q${b.x} ${b.y} ${after.x} ${after.y}`;
    }
    const last = points[points.length - 1]; return out + ` L${last.x} ${last.y}`;
  }
  const crosses = (a, b, rect) => a.x === b.x
    ? a.x > rect.x && a.x < rect.x + 166 && Math.max(a.y, b.y) > rect.y && Math.min(a.y, b.y) < rect.y + 48
    : a.y === b.y && a.y > rect.y && a.y < rect.y + 48 && Math.max(a.x, b.x) > rect.x && Math.min(a.x, b.x) < rect.x + 166;
  function route(from, to, nodes, routing = {}, lane = 0, used = [], hint = {}) {
    const source = normals[routing.source] ? routing.source : hint.source || 'left', target = normals[routing.target] ? routing.target : hint.target || 'right';
    const a = port(from, source, hint.sourceOffset), b = port(to, target, hint.targetOffset), n = normals[source], m = normals[target];
    const p = { x: a.x + n[0] * 18, y: a.y + n[1] * 18 }, q = { x: b.x + m[0] * 18, y: b.y + m[1] * 18 };
    const candidates = [];
    const middle = (p.x + q.x) / 2;
    for (const x of [middle, middle - (lane % 7) * 9, middle + 18, Math.max(...nodes.map(n => n.x + 166)) + 25 + lane * 8, Math.min(...nodes.map(n => n.x)) - 25 - lane * 8]) {
      candidates.push([a, p, { x, y: p.y }, { x, y: q.y }, q, b]);
    }
    for (const y of [(p.y + q.y) / 2, Math.min(...nodes.map(n => n.y)) - 24 - lane * 8, Math.max(...nodes.map(n => n.y + 48)) + 24 + lane * 8, Math.max(from.y, to.y) + 72 + lane * 7]) {
      candidates.push([a, p, { x: p.x, y }, { x: q.x, y }, q, b]);
    }
    const cost = points => {
      let total = 0;
      for (let i = 1; i < points.length; i++) {
        const x = points[i - 1], y = points[i]; total += Math.hypot(x.x - y.x, x.y - y.y);
        for (const box of nodes) if (!(i === 1 && box === from) && !(i === points.length - 1 && box === to) && crosses(x, y, box)) total += 100000;
        if (x.x < 3 || y.x < 3 || x.y < 3 || y.y < 3) total += 200000;
        for (const line of used) for (let j = 1; j < line.length; j++) {
          const c = line[j - 1], d = line[j];
          if (x.y === y.y && c.y === d.y && x.y === c.y) total += Math.max(0, Math.min(Math.max(x.x, y.x), Math.max(c.x, d.x)) - Math.max(Math.min(x.x, y.x), Math.min(c.x, d.x))) * 8;
          if (x.x === y.x && c.x === d.x && x.x === c.x) total += Math.max(0, Math.min(Math.max(x.y, y.y), Math.max(c.y, d.y)) - Math.max(Math.min(x.y, y.y), Math.min(c.y, d.y))) * 8;
        }
      }
      return total;
    };
    let points = candidates.reduce((best, next) => cost(next) < cost(best) ? next : best);
    const tracked = Number.isFinite(hint.trackY) && !routing.bend && source !== 'bottom' && target !== 'bottom';
    if (tracked) points = [a,p,{x:p.x,y:hint.trackY},{x:q.x,y:hint.trackY},q,b];
    if (routing.bend) points = [a, p, { x: routing.bend.x, y: p.y }, routing.bend, { x: q.x, y: routing.bend.y }, q, b];
    points = simplify(points);
    const segments = points.slice(1).map((b, i) => ({ a: points[i], b, length: Math.hypot(b.x - points[i].x, b.y - points[i].y) }));
    const longest = segments.reduce((best, next) => next.length > best.length ? next : best);
    const handle = routing.bend || { x: (longest.a.x + longest.b.x) / 2, y: (longest.a.y + longest.b.y) / 2 };
    return { points, d: path(points), handle, source: a, target: b, label: tracked ? {x:(p.x+q.x)/2,y:hint.trackY} : {x:(longest.a.x+longest.b.x)/2,y:(longest.a.y+longest.b.y)/2} };
  }
  const api = { History, arrange, connectionPlan, route, port, crosses };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.KxWorkflowCanvas = api;
})(globalThis);
