'use strict';
// The month's salary sheet: the net opens the number the salary is sent to, and the month's statement has its own button.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE_PATH||'playwright');
const source=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(source,'public/dashboard',f),'utf8');
const statement=(net,status)=>({net,status,month:'2026-12',salary:'7600.00',earned_salary:'2206.45',hours_deduction:'200.22',deduction:'808.06',bonus:'0.00',advance:'1000.00',eligible_days:9,month_days:31});
const item=(id,name,phone,net,status)=>({id,name,branch:'f:100',job_title:'كاشير',wallet_phone:phone,statement:statement(net,status)});
const data=owner=>({success:true,can_award_bonuses:owner,branches:[{value:'f:100',name:'فرع الاختبار'}],options:{job_title:[],shift:[]},filters:{branch:'f:100',day:'2026-12-31',month:'2026-12',view:'month'},pagination:{page:1,last_page:1,total:4},left_hidden:0,
 summary:{employees:4},month_summary:{month:'2026-12',employees:4,salary:'30400.00',earned_salary:'8825.80',hours_deduction:'800.88',deduction:'3232.24',bonus:'0.00',advance:'4000.00',net:'594.51',draft:3,closed:0,paid:1},
 items:[item(1,'موظف أول','01000000001','198.17','draft'),item(2,'موظف تاني','','198.17','draft'),item(3,'موظف تالت','01000000003','198.17','paid'),item(4,'موظف رابع','01000000004','-50.00','draft')]});
const urls=Object.fromEntries(['data','statement','entries','export','close','pay','recover'].map(k=>[k,'http://payroll.test/'+k]));
const html=owner=>`<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="csrf-token" content="test"><style>${['css/branch-operations.css','css/dashboard-fit.css'].map(read).join('\n')}</style></head><body class="dashboard-theme"><div data-dashboard-page><div class="content-wrapper"><main id="branch-operations" class="op-workspace op-employees" dir="rtl"><div data-op-message hidden></div><button data-op-retry hidden></button>
<input type="hidden" data-op-filter="branch" value="f:100"><input type="hidden" data-op-filter="day" value="2026-12-31"><select data-op-filter="shift" hidden></select><select data-op-filter="job_title" hidden></select><input type="month" data-op-filter="month" value="2026-12"><button data-op-refresh hidden></button><button data-op-month hidden></button><button data-op-export hidden></button>
<section class="op-cards" data-op-cards></section><div class="op-table-wrap" data-op-table></div><nav class="op-pager"><button data-op-prev>السابق</button><span data-op-pages></span><button data-op-next>التالي</button></nav><dialog data-op-dialog><header><h2 data-op-title></h2><button type="button" data-op-close>×</button></header><div data-op-body></div></dialog></main></div></div>
<script type="application/json" id="branch-operations-bootstrap">${JSON.stringify({module:'employees',branches:data(owner).branches,selected_branch:'f:100',initial:data(owner),today:'2026-12-31',urls})}</script><script>${read('js/branch-operations.js')}</script><script>${read('js/dashboard-fit.js')}</script></body></html>`;
(async()=>{
 const browser=await chromium.launch({headless:true,channel:process.env.BROWSER_CHANNEL||undefined});
 try{
  for(const width of [1440,390]){
   const page=await browser.newPage({viewport:{width,height:844},deviceScaleFactor:width<500?2:1}),errors=[];let owner=true,asked=0;page.on('pageerror',e=>errors.push(e.message));
   await page.route('http://payroll.test/**',route=>{const at=new URL(route.request().url());
    if(at.pathname==='/')return route.fulfill({contentType:'text/html; charset=utf-8',body:html(owner)});
    if(at.pathname==='/statement'){asked++;const found=data(owner).items.find(x=>String(x.id)===at.searchParams.get('employee_id'));return route.fulfill({json:{success:true,statement:{...found.statement,employee:found,entries:[],attendance:[]}}});}
    return route.fulfill({json:data(owner)});});
   await page.goto('http://payroll.test/');await page.waitForTimeout(600);
   const row=id=>page.locator(`tr[data-op-employee="${id}"]`),text=()=>page.locator('[data-op-body]').innerText(),close=()=>page.locator('[data-op-close]').click();
   assert.equal(await page.locator('[data-op-sheet]').count(),4);
   const a=await row(1).locator('[data-op-net]').boundingBox(),b=await row(1).locator('[data-op-sheet]').boundingBox();assert.ok(Math.abs(a.y+a.height/2-b.y-b.height/2)<3&&b.x+b.width<=a.x,'the two buttons sit side by side at '+width);
   if(process.env.SHOT){await row(1).locator('[data-op-net]').scrollIntoViewIfNeeded();await page.screenshot({path:process.env.SHOT+width+'-list.png'});}
   await row(1).locator('[data-op-net]').click();assert.match(await text(),/01000000001/);assert.match(await text(),/198\.17/);assert.equal(asked,0);
   if(process.env.SHOT)await page.screenshot({path:process.env.SHOT+width+'-card.png'});await close();
   await row(1).locator('[data-op-sheet]').click();await page.locator('.op-statement').waitFor();assert.equal(asked,1);await close();
   await row(2).locator('[data-op-net]').click();assert.match(await text(),/مفيش رقم مسجل/);await close();
   await row(3).locator('[data-op-net]').click();assert.match(await text(),/مسجل إنه اتصرف/);await close();
   await row(4).locator('[data-op-net]').click();assert.match(await text(),/مفيش مبلغ مستحق/);await close();
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'no sideways scrolling at '+width);
   owner=false;await page.reload();await page.waitForTimeout(400);await row(1).locator('[data-op-net]').click();await page.locator('.op-statement').waitFor();assert.equal(asked,2);
   assert.deepEqual(errors,[]);await page.close();
  }
  console.log('PASS the net opens the transfer number and the month statement has its own button');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
