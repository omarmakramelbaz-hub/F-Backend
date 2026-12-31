(function(){
    'use strict';
    if(window.DashboardSPA&&!window.DashboardSPA.isCurrentPage())return;
    var button=document.querySelector('[data-test-pos-print]'),status=document.querySelector('[data-print-setup-status]');if(!button)return;
    async function test(){button.disabled=true;status.textContent='';try{await window.DashboardPrint.print(button.dataset.url);}catch(error){status.textContent=error.message;}finally{button.disabled=false;}}
    button.addEventListener('click',test);
    // Kept on this device only: every printer starts at its own place on the paper.
    var box=document.querySelector('[data-print-shift]'),key='dashboard-print-shift';
    function current(){try{var value=Number(localStorage.getItem(key));return value>=-8&&value<=8?value:0;}catch(_){return 0;}}
    function show(){var label=box.querySelector('[data-shift-value]'),value=current();label.textContent=value?(value<0?label.dataset.left:label.dataset.right).replace(':mm',Math.abs(value)):label.dataset.centre;}
    function move(event){var step=event.target.closest('[data-shift-step]');if(!step)return;var next=Math.max(-8,Math.min(8,current()+Number(step.dataset.shiftStep)));try{if(next)localStorage.setItem(key,String(next));else localStorage.removeItem(key);}catch(_){}show();}
    if(box){box.addEventListener('click',move);show();}
    if(window.DashboardSPA)window.DashboardSPA.onCleanup(function(){button.removeEventListener('click',test);});
})();
