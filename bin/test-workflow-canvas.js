const assert=require('assert'),{History,arrange,connectionPlan,route,port,crosses}=require('../public/assets/js/modules/workflow_canvas.js');
const base={statuses:[{id:'a',x:10,y:20},{id:'b',x:300,y:20}],transitions:[{from:'a',to:'b',roles:['expert']}],permissions:{expert:{notes:'own'}}};
const history=new History(base);let current=structuredClone(base);
const snapshots=[structuredClone(current)];
for(const change of [s=>s.statuses.push({id:'c',x:500,y:100}),s=>s.transitions.push({from:'b',to:'c',roles:['supervisor']}),s=>{s.statuses[0].x+=20;s.statuses[1].x+=20;},s=>s.permissions.expert.notes='visible',s=>s.transitions[0].routing={source:'top',target:'bottom',bend:{x:240,y:50}},s=>{s.transitions.shift();s.statuses.splice(1,1);s.transitions=[];}]){change(current);history.commit(current);snapshots.push(structuredClone(current));}
for(let i=snapshots.length-2;i>=0;i--)assert.deepStrictEqual(history.undo(),snapshots[i]);assert.strictEqual(history.undo(),null);
for(let i=1;i<snapshots.length;i++)assert.deepStrictEqual(history.redo(),snapshots[i]);assert.strictEqual(history.redo(),null);
history.undo();current=structuredClone(history.present);current.statuses[0].label='branch';history.commit(current);assert.strictEqual(history.redo(),null);assert.strictEqual(snapshots[0].statuses[0].label,undefined);
const from={x:600,y:80},to={x:100,y:80},obstacle={x:350,y:60};const shape=route(from,to,[from,to,obstacle]);assert.deepStrictEqual(shape.points[0],port(from,'left'));assert.deepStrictEqual(shape.points.at(-1),port(to,'right'));
for(let i=1;i<shape.points.length;i++)assert(!crosses(shape.points[i-1],shape.points[i],obstacle),'Automatic line crosses unrelated node');
const manual=route(from,to,[from,to,obstacle],{source:'bottom',target:'top',bend:{x:550,y:220}});assert.deepStrictEqual(manual.points[0],port(from,'bottom'));assert.deepStrictEqual(manual.points.at(-1),port(to,'top'));assert.deepStrictEqual(manual.handle,{x:550,y:220});
assert(!/NaN|Infinity|undefined/.test(shape.d+manual.d));
console.log('PASS real snapshot undo/redo for CRUD, group movement, roles and routing; branching and immutable snapshots; obstacle avoidance and port geometry');
const dense=Array.from({length:60},(_,i)=>({x:24+(i%10)*210,y:70+Math.floor(i/10)*112})),used=[];
for(let i=0;i<120;i++){const geometry=route(dense[i%60],dense[(i+7)%60],dense,{},i,used);assert(!/NaN|Infinity|undefined/.test(geometry.d));assert.deepStrictEqual(geometry.points[0],port(dense[i%60],'left'));used.push(geometry.points);}
console.log('PASS 60-node / 120-edge graph routing');

// Regression: independent statuses preceding the terminal used to get its row.
const statuses=[{id:'a',enabled:true},{id:'b',enabled:true},{id:'done',enabled:true},{id:'side',enabled:true,independent:true},{id:'side2',enabled:true,independent:true},{id:'cancelled',enabled:true}];
function* permutations(rows){if(!rows.length){yield [];return;}for(let i=0;i<rows.length;i++)for(const tail of permutations(rows.filter((_,index)=>index!==i)))yield [rows[i],...tail];}
let arrangements=0;
for(const ordered of permutations(statuses)){
 const draft={start:'a',statuses:ordered,transitions:[{from:'a',to:'b'},{from:'b',to:'done'}]};const original=JSON.stringify(draft),nodes=arrange(draft);
 assert.equal(nodes.size,statuses.length);assert.equal(JSON.stringify(draft),original,'Layout must not remove or edit status data');
 const boxes=[...nodes.values()];for(let i=0;i<boxes.length;i++)for(let j=i+1;j<boxes.length;j++){const a=boxes[i],b=boxes[j];assert(!(a.x<b.x+166&&a.x+166>b.x&&a.y<b.y+48&&a.y+48>b.y),'Auto-arrange overlaps '+a.status.id+' / '+b.status.id);}
 assert.equal(nodes.get('done').y,70,'Independent status must not displace the main terminal row');arrangements++;
}
const manualDraft={start:'a',statuses:[{id:'a',enabled:true,x:300,y:200},{id:'side',enabled:true,independent:true,x:850,y:480},{id:'off',enabled:false}],transitions:[]};
const manualNodes=arrange(manualDraft);assert.equal(manualNodes.size,2);assert.equal(manualNodes.get('side').x,850);assert.equal(manualNodes.get('side').y,480);
console.log('PASS '+arrangements+' status orders: independent and reachable nodes never overlap; stored coordinates, statuses and independent flags preserved');
const shortcutDraft={start:'planning',statuses:['planning','todo','doing','review','done','side','cancelled'].map(id=>({id,enabled:true,...(id==='side'?{independent:true}:{})})),transitions:[['planning','todo'],['todo','doing'],['doing','review'],['review','done'],['planning','done'],['todo','done'],['doing','done']].map(([from,to])=>({from,to,roles:['ceo']}))};
const shortcutNodes=arrange(shortcutDraft);
assert.equal(shortcutNodes.get('done').rank,4,'Direct completion must not shorten the sequential workflow');
for(const key of ['planning','todo','doing','review']){assert(shortcutNodes.get('done').x<shortcutNodes.get(key).x);assert.equal(shortcutNodes.get('done').y,shortcutNodes.get(key).y,'Completion stays aligned with sequential statuses');}

const originalShortcuts=JSON.stringify(shortcutDraft),plan=connectionPlan([...shortcutNodes.values()],shortcutDraft.transitions),geometries=[];
for(const edge of shortcutDraft.transitions){const hint=plan.get(edge),shape=route(shortcutNodes.get(edge.from),shortcutNodes.get(edge.to),[...shortcutNodes.values()],edge.routing,0,[],hint);geometries.push({edge,hint,shape});}
const direct=geometries.filter(item=>item.hint.kind==='direct');assert.equal(direct.length,3);assert.equal(new Set(direct.map(item=>item.hint.trackY)).size,3);assert.equal(new Set(direct.map(item=>JSON.stringify(item.shape.target))).size,3);
for(const item of direct){assert.equal(item.hint.source,'top');assert.equal(item.hint.target,'top');assert(item.hint.trackY<shortcutNodes.get('done').y);}
assert.equal(JSON.stringify(shortcutDraft),originalShortcuts,'Auto-routing must never mutate roles or transitions');
const legacyRouting={...shortcutDraft.transitions[4],routing:{source:'left',target:'right',bend:{x:200,y:300}}},legacyPlan=connectionPlan([...shortcutNodes.values()],[legacyRouting]).get(legacyRouting);
const legacyShape=route(shortcutNodes.get(legacyRouting.from),shortcutNodes.get(legacyRouting.to),[...shortcutNodes.values()],legacyRouting.routing,0,[],legacyPlan);assert.deepEqual(legacyShape.source,port(shortcutNodes.get(legacyRouting.from),'left'));assert.deepEqual(legacyShape.handle,legacyRouting.routing.bend);
console.log('PASS sequential completion stays on the main row; direct edges have separate tracks/ports, preserve manual routing and never change role rules');
