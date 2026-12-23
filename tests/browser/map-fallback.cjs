// When Google shows its error dialog (billing stopped, bad key), the picker must open the alternate map.
const {chromium}=require('playwright');
const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const read=p=>fs.readFileSync(path.join(__dirname,'../..',p),'utf8');
const dialogs={
 arabic:'<div><span>يتعذّر على هذه الصفحة تحميل "خرائط Google" بشكل صحيح.</span><a href="https://developers.google.com/maps/documentation/javascript/error-messages?utm_source=maps_js">هل تملك هذا الموقع الإلكتروني؟</a><button class="dismissButton">حسنًا</button></div>',
 link:'<div><a href="https://developers.google.com/maps/documentation/javascript/error-messages">?</a></div>',
 watermark:'<div>For development purposes only</div>',
 healthy:'<div><a href="https://www.google.com/intl/ar_US/help/terms_maps.html">البنود</a><button>اختصارات لوحة المفاتيح</button></div>',
};
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  for(const [name,html] of Object.entries(dialogs))for(const late of [false,true]){
   const page=await browser.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.route('**/*',r=>r.abort());
   await page.setContent('<div id="map" style="width:600px;height:400px"></div>');
   await page.addStyleTag({content:read('public/dashboard/vendor/leaflet/leaflet.css')});
   await page.addScriptTag({content:read('public/dashboard/vendor/leaflet/leaflet.js')});
   await page.evaluate(({html,late})=>{
    class Map{constructor(el){const show=()=>el.insertAdjacentHTML('beforeend',html);late?setTimeout(show,50):show();}addListener(){}setCenter(){}setZoom(){}fitBounds(){}}
    class Marker{addListener(){}setPosition(){}getPosition(){}setVisible(){}setMap(){}}
    class Shape{setMap(){}setPath(){}setCenter(){}setRadius(){}}
    window.google={maps:{Map,Marker,Circle:Shape,Polyline:Shape,LatLngBounds:class{extend(){}},Geocoder:class{},event:{trigger(){},clearInstanceListeners(){}}}};
   },{html,late});
   await page.addScriptTag({content:read('public/dashboard/js/dashboard-location-picker.js')});
   await page.evaluate(()=>{window.picked=null;window.picker=DashboardLocationPicker.create(document.getElementById('map'),{key:'test',latitude:30.05,longitude:31.24,origin:[30.04,31.23],change:(a,b)=>{window.picked=[a,b];}});});
   await page.waitForTimeout(250);
   const open=await page.evaluate(()=>document.getElementById('map').classList.contains('leaflet-container')),label=name+(late?' (late)':'');
   assert.equal(open,name!=='healthy',label);
   if(open){
    assert.equal(await page.locator('.dismissButton').count(),0,label);
    await page.mouse.click(120,300);
    await page.waitForFunction(()=>window.picked&&Number.isFinite(window.picked[0]));
   }
   assert.deepEqual(errors,[],label);await page.close();
  }
  console.log('Map fallback: PASS');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
