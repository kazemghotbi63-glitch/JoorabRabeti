(function(){
'use strict';
function faToEn(value){return String(value??'').replace(/[۰-۹]/g,d=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(d));}
function enToFa(value){return String(value).replace(/\d/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d]);}
function faMoney(value,decimals){var n=Number(value)||0,parts=n.toFixed(decimals||0).split('.');parts[0]=parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,'٬');return parts.join('٫').replace(/[0-9]/g,d=>'۰۱۲۳۴۵۶۷۸۹'[d])+' تومان';}
function csrfToken(){var meta=document.querySelector('meta[name="csrf-token"]');return meta?meta.content:'';}
function request(action,productId,qty){
 var body=new FormData();body.append('action',action);body.append('product_id',productId);if(typeof qty!=='undefined')body.append('qty',qty);
 var controller=typeof AbortController!=='undefined'?new AbortController():null;
 var timeout=controller?window.setTimeout(function(){controller.abort();},15000):0;
 return fetch('/api/cart',{method:'POST',body:body,credentials:'same-origin',cache:'no-store',signal:controller?controller.signal:undefined,headers:{'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrfToken()}})
 .then(function(response){return response.json().catch(function(){return {ok:false,error:'پاسخ نامعتبر از سرور'};});})
 .then(function(data){if(!data||!data.ok){var error=new Error(data&&data.error?data.error:'درخواست سبد خرید ناموفق بود');error.payload=data;throw error;}return data;})
 .catch(function(error){if(error&&error.name==='AbortError')throw new Error('پاسخ سرور بیش از حد طول کشید؛ دوباره تلاش کنید.');throw error;})
 .finally(function(){if(timeout)window.clearTimeout(timeout);});
}
function toast(message){if(typeof message==='string'&&message.trim()!==''&&typeof window.showToast==='function')window.showToast(message);}
function updateBadges(count,snapshot){if(typeof window.updateCartBadges==='function'){window.updateCartBadges(count,snapshot);return;}window.dispatchEvent(new CustomEvent('rabeti:cart-updated',{detail:snapshot||null}));}
function getQty(box){var stored=parseInt(box.dataset.currentQty,10);if(Number.isFinite(stored))return stored;var input=box.querySelector('.rct-num'),qty=parseInt(faToEn(input?input.value:''),10);return Number.isFinite(qty)?qty:(parseInt(box.dataset.min,10)||1);}
function setState(box,quantity,skipPriceUpdate){
 if(!box)return;var min=parseInt(box.dataset.min,10)||1,max=parseInt(box.dataset.max,10)||999999;
 var qty=Math.max(0,parseInt(quantity,10)||0);box.dataset.currentQty=String(qty);
 var add=box.querySelector('.rct-add'),counter=box.querySelector('.rct-counter'),input=box.querySelector('.rct-num'),minus=box.querySelector('.rct-minus'),trash=box.querySelector('.rct-trash'),card=box.closest('.prod-card');
 if(qty===0){if(add)add.hidden=false;if(counter)counter.hidden=true;if(input)input.value=enToFa(min);if(card){card.classList.remove('is-in-cart');if(!skipPriceUpdate)updatePrice(card,min);}return;}
 if(add)add.hidden=true;if(counter)counter.hidden=false;if(input)input.value=enToFa(qty);
 if(minus)minus.hidden=qty<=min;if(trash)trash.hidden=qty>min;
 if(card){card.classList.add('is-in-cart');if(!skipPriceUpdate)updatePrice(card,qty);}
}
function setBusy(box,busy){box.classList.toggle('is-busy',busy);box.querySelectorAll('button,input').forEach(el=>{el.disabled=busy;});}
function updatePrice(card,qty){
 var box=card.querySelector('[data-price-box]');if(!box)return;var pid=card.dataset.productId,key=pid+':'+qty;
 var sequence=(priceSequences[pid]||0)+1;priceSequences[pid]=sequence;
 if(priceCache[key]){renderPrice(box,priceCache[key]);return;}
 clearTimeout(priceTimers[pid]);
 priceTimers[pid]=setTimeout(function(){
  fetch('/api/product-price?id='+encodeURIComponent(pid)+'&qty='+encodeURIComponent(qty),{headers:{'X-Requested-With':'XMLHttpRequest'},cache:'no-store'})
  .then(r=>r.json()).then(data=>{
   if(data&&data.ok){
    priceCache[key]=data;
    if(priceSequences[pid]===sequence)renderPrice(box,data);
   }
  })
  .catch(error=>console.error('PRODUCT_PRICE_ERROR',error));
 },220);
}
function renderPrice(box,data){
 var final=box.querySelector('[data-price-final]'),base=box.querySelector('[data-price-base]'),badge=box.querySelector('.prod-price-badge'),decimals=parseInt(box.dataset.decimals,10)||0;
 if(final&&data.unit_price!==undefined&&Number(data.unit_price)>0)final.textContent=faMoney(data.unit_price,decimals);
 if(base&&data.base_price!==undefined)base.textContent=faMoney(data.base_price,decimals);
 if(badge&&data.discount_percent!==undefined)badge.textContent=enToFa(Math.round(data.discount_percent))+'٪ تخفیف سطح '+(data.group_name||'');
}
var priceCache=Object.create(null),priceTimers=Object.create(null),priceSequences=Object.create(null);
function sync(){
 fetch('/api/cart',{method:'GET',headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(data=>{
  if(!data||!data.ok)return;var items=data.items||{};
  document.querySelectorAll('.rabeti-cart').forEach(box=>{var qty=Number(items[String(box.dataset.productId)]||0);setState(box,qty,qty===0);});
  updateBadges(data.count||0,data);
 }).catch(error=>console.error('CART_SYNC_ERROR',error));
}
document.addEventListener('click',function(event){
 var target=event.target instanceof Element?event.target:null;if(!target)return;
 var add=target.closest('.rct-add'),plus=target.closest('.rct-plus'),minus=target.closest('.rct-minus'),trash=target.closest('.rct-trash');
 var button=add||plus||minus||trash;if(!button)return;event.preventDefault();event.stopPropagation();
 var box=button.closest('.rabeti-cart');if(!box||box.classList.contains('is-busy'))return;
 var pid=box.dataset.productId,minQty=parseInt(box.dataset.min,10)||1,maxQty=parseInt(box.dataset.max,10)||999999,current=getQty(box);
 var action='add',qty=minQty,optimistic=current;
 if(add){action='add';qty=minQty;}
 else if(plus){if(current>=maxQty){toast('⚠️ به حداکثر موجودی رسیده‌اید');return;}action='add';qty=1;optimistic=current+1;}
 else if(minus){if(current<=minQty)return;action='update';qty=current-1;optimistic=qty;}
 else{action='remove';qty=0;optimistic=0;}
 var oldText=add?add.textContent:'';if(add){add.disabled=true;add.textContent='صبر کنید...';}else setBusy(box,true);
 if(!add)setState(box,optimistic);
 request(action,pid,qty).then(data=>{setState(box,typeof data.qty!=='undefined'?data.qty:optimistic);updateBadges(data.count||0,data);if(action==='remove'){toast('✓ از سبد حذف شد');}else if(add){toast('✓ '+enToFa(qty)+' عدد به سبد اضافه شد');}})
 .catch(error=>{setState(box,current);toast('⚠️ '+error.message);})
 .finally(()=>{if(add){add.disabled=false;add.textContent=oldText;}else setBusy(box,false);});
});
document.addEventListener('input',function(event){
 var input=event.target.closest('.rabeti-cart .rct-num');if(!input)return;input.value=enToFa(faToEn(input.value).replace(/[^0-9]/g,''));
});
document.addEventListener('change',function(event){
 var input=event.target.closest('.rabeti-cart .rct-num');if(!input)return;
 var box=input.closest('.rabeti-cart');if(!box||box.classList.contains('is-busy'))return;
 var min=parseInt(box.dataset.min,10)||1,max=parseInt(box.dataset.max,10)||999999,old=getQty(box);
 var next=parseInt(faToEn(input.value),10);if(!Number.isFinite(next))next=min;next=Math.max(min,Math.min(max,next));input.value=enToFa(next);
 if(next===old){setState(box,old);return;}
 setBusy(box,true);setState(box,next);
 request('update',box.dataset.productId,next).then(data=>{setState(box,typeof data.qty!=='undefined'?data.qty:next);updateBadges(data.count||0,data);})
 .catch(error=>{setState(box,old);toast('⚠️ '+error.message);})
 .finally(()=>setBusy(box,false));
});
document.addEventListener('keydown',function(event){if(event.target.matches('.rabeti-cart .rct-num')&&event.key==='Enter'){event.preventDefault();event.target.blur();}});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',sync);else sync();
window.syncProductCartControls=sync;
})();