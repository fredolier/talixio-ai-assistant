// Pictures of the pages, in French, on a computer and a phone, with an agent team played: for the review of the interface
// (docs/design/ui-audit.md). Run: node tests/browser/shots.mjs <folder> [agents,agents/team,…]
import { createRequire } from 'node:module'; import { mkdirSync, mkdtempSync } from 'node:fs'; import net from 'node:net';
import { dirname, join } from 'node:path'; import { fileURLToPath } from 'node:url'; import { tmpdir } from 'node:os';
import { cleared, startWeb } from './server.mjs';
import { idle, track } from './flows.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const { chromium } = createRequire(import.meta.url)('playwright');
const out = process.argv[2]; if (!out) { console.log('Usage: node tests/browser/shots.mjs <folder> [pages]'); process.exit(1); } mkdirSync(out,{recursive:true}); const only=process.argv[3]?.split(',');
const data=mkdtempSync(join(tmpdir(), 'talixio-shots-')); const port=await new Promise(r=>{const s=net.createServer().listen(0,()=>{const p=s.address().port;s.close(()=>r(p));});});
const srv=startWeb(root,port,data,{...process.env,TALIXIO_DATA_DIR:data,TALIXIO_PROVIDER:'echo',TALIXIO_WEB_PASSWORD:'pw',TALIXIO_NOTIFY:'none'});
await new Promise(r=>setTimeout(r,1500));
const now=Math.floor(Date.now()/1000);
const ag=(name,role,depth,status,tokens,silent_s,errors=0)=>({name,role,depth,status,tokens,silent_s,errors});
const A={
 'api/team':{configured:true,approvals:[],missions:[{id:'m-0000000000a1',state:'achieved',objective:'Comparer trois hébergements européens à moins de 50 € par mois',result:'Trois offres comparées, la deuxième est la moins chère.',evidence:'tableau.csv',tokens_spent:48211,created:now-86400,thread:[]},{id:'m-0000000000a2',state:'open',objective:'Préparer dix articles pour le site',result:'',evidence:'',tokens_spent:9100,created:now-3600,thread:[]}],library:null},
 'api/team/overview':{configured:true,master:'maitre',agents:[ag('codeur','code/lead',1,'working',42000,5),ag('relecteur','code/reviewer',2,'idle',3100,400),ag('veille','research/web',1,'idle',1200,7300,1)],more:0,working:1,gone:0,tokens_today:46300,missions_open:1,waiting:0,reached:true},
 'api/team/update':{configured:true,supported:true,version:'0.93.1',mode:'auto',available:'0.97.0',asked:false,holding:false,checked_at:now-1200,can_check:true,planned:'0.97.0',planned_at:now+61200,check_error:'',last:{state:'updated',from:'0.90.0',to:'0.93.1',at:now-100000,detail:''}},
 'api/team/audit':{configured:true,audit:{summary:'3 agents, 1 au travail.\n46 300 jetons aujourd’hui, 41 appels.\nAucun agent à regarder.',master:{name:'maitre',tokens:900},agents:[{name:'codeur',role:'code/lead',status:'working',tokens:42000,achieved:3,impossible:0,errors:0},{name:'relecteur',role:'code/reviewer',status:'idle',tokens:3100,achieved:5,impossible:0,errors:0}]},improvements:[{id:4,target:'role:code/lead',agent:'relecteur',state:'proposed',proposal:'Lancer les tests avant de rendre la branche',evidence:'Deux branches rendues sans test cette semaine',created:now-9000}],models:{default:'glm',routes:[]}},
 'api/team/grants':{grants:[],pending:[],reads:[],teams:[]},
 'api/team/teams':{configured:true,proposals:[],roles:[],dashboard:{},drills:{}},
 'api/team/dev':{configured:true,developments:[],models:[],default:''},
 'api/team/repositories':{configured:true,repositories:[],error:''},
};
const b=await chromium.launch(); const errs=[];
for (const [dev,vp] of [['pc',{width:1440,height:900}],['tel',{width:412,height:891}]]) {
 const c=await b.newContext({locale:'fr-FR',viewport:vp,deviceScaleFactor:dev==='tel'?2:1}); const p=await c.newPage(); p.on('pageerror',e=>errs.push(e.message));
 await p.addInitScript(track);
 for (const [k,v] of Object.entries(A)) await p.route('**/'+k,r=>r.fulfill({status:200,contentType:'application/json',body:JSON.stringify(v)}));
 await p.goto(`http://127.0.0.1:${port}/`); await p.fill('#password','pw'); await p.press('#password','Enter'); await p.waitForSelector('#shell:not([hidden])');
 for (const h of (only||['home', 'inbox', 'projects', 'agents', 'agents/team', 'rules', 'agents/roles', 'settings'])) {
  await p.evaluate(x=>{location.hash='#'+x;},h); await idle(p); await p.waitForTimeout(500);
  await p.screenshot({path:`${out}/${dev}-${h.replaceAll('/', '_')}.png`});
 }
 await c.close();
}
if (errs.length) console.log('Errors in the page: ' + errs.join(' | '));
await b.close(); await cleared([srv], data); process.exit(errs.length ? 1 : 0);
