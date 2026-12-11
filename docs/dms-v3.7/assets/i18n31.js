/* DMS 3.1: offline locale presentation adapter. Business codes and original values stay unchanged. */
(()=>{'use strict';
const KEY='quxu-v31-locale', LANGS=['zh-CN','en-US'];
let local={};const get=()=>{try{return JSON.parse(localStorage.getItem(KEY)||'null')||local}catch{return local}};
const put=v=>{local=v;try{localStorage.setItem(KEY,JSON.stringify(v))}catch{}};
const isApp=typeof U!=='undefined'&&!!document.querySelector('#app');
const isPlat=()=>isApp&&U.mode==='pc'&&U.identity==='platform';
const who=()=>!isApp?'gallery':U.mode==='dealer'?'dealer:'+U.dealer+':'+U.member:isPlat()?'platform:'+U.identity:'employee:'+U.identity;
const val=x=>LANGS.includes(x)?x:null;
const defaultLanguage=()=>{let x=get();return (isPlat()?null:val(x.merchant))||val(x.platform)||'zh-CN'};
const current=()=>{let x=get();return val(x.preview)||val(x.users?.[who()])||defaultLanguage()};
const D=window.DMS_LOCALES?.['en-US']||{};
const han=/[\u3400-\u9fff]/;
const originals=new WeakMap(), attrs=new WeakMap();
const missing=new Set();
// Exact labels first. For compound labels translate only when the whole Han run can be segmented.
// Long unrecognized prose and arbitrary customer content are not machine-translated.
const keys=Object.keys(D).filter(x=>/^[\u3400-\u9fff]+$/.test(x)&&x.length>=2).sort((a,b)=>b.length-a.length);
const buckets={};for(const k of keys)(buckets[k[0]]??=[]).push(k);
function segment(s){if(D[s])return D[s];if(s.length>18)return null;let memo={};function rec(i){if(i===s.length)return [];if(i in memo)return memo[i];for(const k of buckets[s[i]]||[])if(s.startsWith(k,i)){let tail=rec(i+k.length);if(tail)return memo[i]=[D[k],...tail]}return memo[i]=null}let a=rec(0);return a?a.join(' '):null}
function english(str){if(!han.test(str))return str;const t=str.trim();if(D[t])return str.replace(t,D[t]);let punct=t.replace(/[。！]$/,'');if(D[punct])return str.replace(punct,D[punct]);
// Stable numeric/identifier labels: no amount conversion, no state mutation.
let x=str.replace(/([0-9.]+)\s*(箱|盒|瓶|托|袋|件|包|笔|条|个|项|页|天|抽)(?![\u3400-\u9fff])/g,(_,n,u)=>n+' '+(D[u]||u)).replace(/(\/\s*)(箱|盒|瓶|托|袋|件|包)(?![\u3400-\u9fff])/g,(_,p,u)=>p+D[u]).replace(/共\s*(\d+)/g,'Total $1').replace(/第\s*(\d+)/g,'Page $1');
x=x.replace(/([\u3400-\u9fff]{2,})/g,s=>{let k=segment(s);if(k)return k;missing.add(s);return s});
return x.replace(/([\u3400-\u9fff])(?=[A-Za-z])/g,'$1 ');
}
const tr=s=>current()==='en-US'?english(String(s??'')):String(s??'');
function updateText(n,lang){let old=originals.get(n);if(!old||n.data!==old.output)old={source:n.data,output:n.data};let output=lang==='en-US'?english(window.B32?.localProductText?.(old.source)||old.source):old.source;if(n.data!==output)n.data=output;old.output=output;originals.set(n,old)}
const attrNames=['placeholder','title','aria-label','alt','data-label'];
function updateAttr(el,lang){let record=attrs.get(el)||{};for(const k of attrNames){if(!el.hasAttribute(k))continue;let v=el.getAttribute(k),old=record[k];if(!old||old.output!==v)old={source:v,output:v};let out=lang==='en-US'?english(old.source):old.source;if(v!==out)el.setAttribute(k,out);old.output=out;record[k]=old}attrs.set(el,record)}
function translate(root=document.body){if(!root)return;const lang=current();document.documentElement.lang=lang;document.documentElement.dataset.locale=lang;
// Preserve implicit option values BEFORE changing label text (legacy forms compare Chinese codes).
root.querySelectorAll('option:not([value])').forEach(o=>o.setAttribute('value',o.value));
let walk=document.createTreeWalker(root,NodeFilter.SHOW_TEXT,{acceptNode:n=>n.parentElement?.closest('script,style,textarea,[contenteditable="true"],[data-i18n-raw],.i31-selector')?NodeFilter.FILTER_REJECT:NodeFilter.FILTER_ACCEPT});while(walk.nextNode())updateText(walk.currentNode,lang);
root.querySelectorAll('[placeholder],[title],[aria-label],[alt],[data-label]').forEach(x=>{if(!x.closest('[data-i18n-raw],.i31-selector'))updateAttr(x,lang)});
let title=document.querySelector('title');if(title?.firstChild)updateText(title.firstChild,lang);
root.querySelectorAll('.i31-user').forEach(x=>{x.value=val(get().users?.[who()])||''});root.querySelectorAll('.i31-preview').forEach(x=>x.value=val(get().preview)||'');root.querySelectorAll('.i31-default').forEach(x=>x.value=val(get()[x.dataset.scope])||'');
root.querySelectorAll('.i31-current').forEach(x=>{x.textContent=lang==='en-US'?'English':'简体中文'});
}
const opts=(empty)=>`<option value="">${empty}</option><option value="zh-CN">简体中文</option><option value="en-US">English</option>`;
const select=(cls,empty,handler,scope='')=>`<select class="i31-selector ${cls}" aria-label="Language / 语言" ${scope?`data-scope="${scope}"`:''} onchange="${handler}">${opts(empty)}</select>`;
function setUser(v){let x=get();x.users??={};if(val(v))x.users[who()]=v;else delete x.users[who()];delete x.preview;put(x);apply()}
function setPreview(v){let x=get();if(val(v))x.preview=v;else delete x.preview;put(x);apply()}
function canDefault(scope){return isApp&&(scope==='platform'?isPlat():scope==='merchant'&&U.mode==='pc'&&!isPlat()&&typeof admin16==='function'&&admin16()&&can16('settings','编辑'))}
function setDefault(scope,v){if(!canDefault(scope)){if(typeof toast==='function')toast('无权限修改默认语言');return}let x=get();if(val(v))x[scope]=v;else delete x[scope];put(x);apply()}
window.DMS31={t:tr,locale:current,setUser,setPreview,setDefault,missing:()=>[...missing].sort(),catalog:D};
function install(){if(!isApp){let h=document.querySelector('.themebar21')||document.querySelector('header.mast');if(h&&!h.querySelector('.i31-switch'))h.insertAdjacentHTML('beforeend',`<label class="i31-switch"><span>语言预览</span>${select('i31-preview','按账号设置 / Account','DMS31.setPreview(this.value)')}</label>`);return}
let header=document.querySelector('.shop30-headinner')||document.querySelector('.mheader')||document.querySelector('.subtop .row:last-child')||document.querySelector('.subtop');if(header&&!header.querySelector('.i31-switch'))header.insertAdjacentHTML('beforeend',`<label class="i31-switch" title="语言设置"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5 5 13 0 18M12 3c-5 5-5 13 0 18"/></svg>${select('i31-user','Auto / 默认','DMS31.setUser(this.value)')}</label>`);
let settings=['settings','ssettings20','dsettings20'].includes(U.page);let host=document.querySelector('.mscroll')||document.querySelector('.shop30-main')||document.querySelector('.content');
// Platform has no settings screen: make its default configurable directly on its dashboard.
if((settings||isPlat()&&U.page==='platformDashboard')&&host&&!host.querySelector('.i31-settings')){let scope=isPlat()?'platform':'merchant';let defaults=canDefault(scope)?`<label class="i31-settingrow"><span>${scope==='platform'?'平台默认语言':'商户默认语言'}</span>${select('i31-default','Auto / 默认',`DMS31.setDefault('${scope}',this.value)`,scope)}</label>`:'';host.insertAdjacentHTML('afterbegin',`<section class="i31-settings"><h3>语言设置</h3><label class="i31-settingrow"><span>个人语言偏好</span>${select('i31-user','Auto / 默认','DMS31.setUser(this.value)')}</label>${defaults}<div class="i31-settingrow"><span>当前语言</span><strong class="i31-current" data-i18n-raw>简体中文</strong></div><p>立即生效，无需重新登录。</p><p>仅影响界面，不改变价格、币种、业务状态或历史资料。</p><p>尚未翻译的内容显示原文。</p></section>`)}
}
let running=false,queued=false;function apply(){if(running)return;running=true;observer.disconnect();try{install();translate()}finally{observer.observe(document.body,{childList:true,subtree:true,characterData:true,attributes:true,attributeFilter:attrNames});running=false}}
const observer=new MutationObserver(()=>{if(!queued){queued=true;queueMicrotask(()=>{queued=false;apply()})}});
// Wait until all legacy synchronous render transforms finish before changing display strings.
if(isApp&&typeof render==='function'){let oldRender=render;render=function(...a){const result=oldRender.apply(this,a);apply();return result};}
if(isApp){let oldConfirm=window.confirm.bind(window),oldAlert=window.alert.bind(window);window.confirm=s=>oldConfirm(tr(s));window.alert=s=>oldAlert(tr(s));}
window.addEventListener('storage',ev=>{if(ev.key===KEY||ev.key===null)apply()});
apply();
})();
