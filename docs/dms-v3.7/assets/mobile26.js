/* Presentation layer only. Reuses V2.5 permissions, data, filters, pagination and commands. */
(()=>{
if(!['staff','dealer'].includes(document.body.dataset.mode))return;
const old=mobile;
function chart26(el){
  const bars=[...el.children].map(n=>({v:n.querySelector('span')?.textContent||'',d:n.querySelector('small')?.textContent||'',value:Number((n.querySelector('span')?.textContent||'').replace(/[^\d.-]/g,''))})).filter(x=>Number.isFinite(x.value));
  if(!bars.length)return;
  const W=320,H=146,L=20,R=20,T=22,B=28,max=Math.max(1,...bars.map(b=>b.value)),floor=Math.min(0,...bars.map(b=>b.value));
  const xx=i=>bars.length===1?W/2:L+i*(W-L-R)/(bars.length-1),yy=v=>T+(max-v)/(max-floor)*(H-T-B);
  const pts=bars.map((b,i)=>[xx(i),yy(b.value)]);
  const path=pts.map((p,i)=>`${i?'L':'M'}${p[0].toFixed(1)},${p[1].toFixed(1)}`).join(' ');
  const base=yy(floor);const area=pts.length>1?`<path class="m26-area" d="${path} L${pts.at(-1)[0]},${base} L${pts[0][0]},${base}Z"/>`:'';
  el.outerHTML=`<svg class="m26-chart" viewBox="0 0 ${W} ${H}" role="img" aria-label="${esc(bars.map(b=>b.d+' '+b.v).join('；'))}">${[0,1,2,3].map(i=>`<line class="m26-gridline" x1="${L}" x2="${W-R}" y1="${T+i*(H-T-B)/3}" y2="${T+i*(H-T-B)/3}"/>`).join('')}${area}<path class="m26-trace" d="${path}"/>${pts.map(([x,y],i)=>`<circle class="m26-dot" cx="${x}" cy="${y}" r="3.4"><title>${esc(bars[i].d+' '+bars[i].v)}</title></circle>${bars.length<=4||i===bars.length-1?`<text class="m26-amount" x="${x}" y="${Math.max(12,y-10)}" text-anchor="${i===0&&bars.length>1?'start':i===bars.length-1&&bars.length>1?'end':'middle'}">${esc(bars[i].v)}</text>`:''}<text x="${x}" y="${H-6}" text-anchor="middle">${esc(bars[i].d)}</text>`).join('')}</svg>`;
}
function income26(root){let breakdown=root.querySelector('.p25-breakdown');if(!breakdown)return;let rows=[...breakdown.children];let parse=n=>Math.max(0,Number((n?.querySelector('b')?.textContent||'0').replace(/[^\d.-]/g,''))||0);let base=parse(rows[0]),commission=parse(rows[1]);if(!(base+commission))return;let a=document.createElement('div');a.innerHTML=`<div class="m26-income-bar" role="img" aria-label="基本工资 ${base} 元，正向计提 ${commission} 元"><span style="flex:${base}"></span><span style="flex:${commission}"></span></div><div class="m26-income-legend"><span><i></i>基本工资</span><span><i></i>正向计提</span></div>`;breakdown.before(...a.children);}
mobile=function(){let t=document.createElement('template');t.innerHTML=old();let root=t.content.firstElementChild;if(!root)return '';let p=root.querySelector('.m24-phone');if(!p)return root.outerHTML;
  p.classList.add('aqua26');
  // Preserve all original buttons and their command attributes.
  p.querySelectorAll('.p25-hero-metrics,.m24-performance-foot,.m24-walletfoot,.p25-profile-split').forEach(el=>{if(el.children.length)el.classList.add('m26-tiles')});
  const h=p.querySelector('.p25-head');if(h){let heading=h.querySelector('h2');if(heading)heading.remove();if(!h.textContent.trim())h.remove();}
  p.querySelectorAll('.p25-chart').forEach(chart26);
  if(U.page==='ssalary')income26(p);
  // Avoid double text labels in the console; keep context on its own line.
  p.querySelectorAll('.p25-record').forEach(el=>{el.setAttribute('role','article')});
  return root.outerHTML;
};
render();
})();
