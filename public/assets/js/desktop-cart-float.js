(function(){
'use strict';
var root=document.getElementById('desktopCartFloat');
var mobileRoot=document.getElementById('mobileCartTotal');
if(!root&&!mobileRoot)return;
var countNode=document.getElementById('desktopCartFloatCount');
var totalNode=document.getElementById('desktopCartFloatTotal');
var mobileTotalNode=document.getElementById('mobileCartTotalAmount');
var requestInFlight=false;
var pendingRefresh=false;
var lastSnapshot=null;
function toFa(value){return String(Math.max(0,Number(value)||0)).replace(/\B(?=(\d{3})+(?!\d))/g,'٬').replace(/[0-9]/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});}
function render(snapshot){
 if(!snapshot||snapshot.ok!==true)return;
 lastSnapshot=snapshot;
 var productCount=Number(snapshot.product_count)||0;
 var itemCount=Number(snapshot.count)||0;
 var subtotal=Number(snapshot.subtotal)||0;
 var empty=productCount===0;
 if(countNode)countNode.textContent=toFa(productCount)+' محصول · '+toFa(itemCount)+' عدد';
 if(totalNode)totalNode.textContent=toFa(subtotal)+' تومان';
 if(mobileTotalNode)mobileTotalNode.textContent=toFa(subtotal)+' تومان';
 [root,mobileRoot].forEach(function(node){
  if(!node)return;
  node.classList.toggle('is-empty',empty);
  node.classList.remove('is-loading');
  node.setAttribute('data-product-count',String(productCount));
  node.setAttribute('aria-hidden',empty?'true':'false');
 });
 var desktop=window.matchMedia('(min-width: 769px)').matches;
 document.body.classList.toggle('has-desktop-cart-float',!empty&&desktop);
 document.body.classList.toggle('has-mobile-cart-total',!empty&&!desktop);
 if(root)root.setAttribute('aria-label','سبد خرید: '+toFa(productCount)+' محصول، '+toFa(subtotal)+' تومان');
}
function refresh(){
 if(requestInFlight){pendingRefresh=true;return;}
 requestInFlight=true;
 fetch('/api/cart',{method:'GET',cache:'no-store',headers:{'X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'},credentials:'same-origin'})
 .then(function(r){if(!r.ok)throw new Error('سبد خرید دریافت نشد');return r.json();})
 .then(render)
 .catch(function(error){if(window.console&&console.debug)console.debug('CART_TOTAL_FLOAT',error);})
 .finally(function(){requestInFlight=false;if(pendingRefresh){pendingRefresh=false;refresh();}});
}
function onCartUpdated(event){
 var snapshot=event&&event.detail;
 if(snapshot&&snapshot.ok){render(snapshot);return;}
 refresh();
}
window.refreshDesktopCartFloat=render;
window.addEventListener('rabeti:cart-updated',onCartUpdated);
window.addEventListener('resize',function(){if(lastSnapshot)render(lastSnapshot);});
var hasSharedProductCart=!!document.querySelector('script[src*="/assets/js/product-cart.js"]');
if(!hasSharedProductCart){if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',refresh,{once:true});else refresh();}
})();