const fs=require('fs'),vm=require('vm'),assert=require('assert');
const src=fs.readFileSync('public/assets/js/modules/board_ai.js','utf8'),code=src.slice(src.indexOf('  const track ='),src.indexOf('  const settle ='))+'\nglobalThis.track=track;';
async function scenario(mode){let time=0,next=0,calls=0,result;const timers=new Map();const timer=(fn,ms)=>{const id=++next;timers.set(id,{fn,at:time+ms});return id;};let complete;
 const post=mode==='resume'?null:new Promise(r=>complete=r);
 const context={project:'p',state:{session:'s'},CONNECT_ERR:'connection',progText:()=>'', $:()=>({textContent:''}),setTimeout:timer,clearTimeout:id=>timers.delete(id),TK:{get:async()=>{calls++;return mode==='resume'||mode==='fallback'&&calls>=4?{status:'success',state:'done',reply:{text:'ready'}}:{status:'success',state:'busy'};}}};
 vm.createContext(context);vm.runInContext(code,context);context.track('r','s',post).then(r=>result=r);
 if(mode==='healthy')timer(()=>complete({status:'success',reply:{text:'ready'}}),12000);
 if(mode==='fallback')timer(()=>complete({_http:502,status:'error'}),5000);
 if(mode==='rejected')complete({_http:403,status:'error',code:'FORBIDDEN',message:'denied'});
 for(let i=0;i<50&&!result;i++){for(let j=0;j<8;j++)await Promise.resolve();if(result)break;const pair=[...timers].sort((a,b)=>a[1].at-b[1].at)[0];assert(pair,'no scheduled completion');timers.delete(pair[0]);time=pair[1].at;await pair[1].fn();}
 assert(result);if(mode==='healthy'){assert.equal(calls,4);assert.equal(time,12000);assert.equal(result.reply.text,'ready');}
 if(mode==='fallback'){assert.equal(time,6500);assert.equal(result.reply.text,'ready');}
 if(mode==='resume'){assert.equal(time,0);assert.equal(calls,1);}
 if(mode==='rejected'){assert.equal(calls,0);assert.equal(result.error,'denied');}
 console.log('PASS polling '+mode+': '+calls+' status requests, completion at '+time+'ms');}
(async()=>{for(const mode of ['healthy','fallback','resume','rejected'])await scenario(mode);})().catch(e=>{console.error(e);process.exit(1)});
