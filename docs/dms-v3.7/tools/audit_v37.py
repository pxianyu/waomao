from pathlib import Path
from playwright.sync_api import sync_playwright
import json,re
R=Path(__file__).resolve().parent.parent; data=json.loads((R/'assets/manifest.json').read_text());result=[]
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox']);c=b.new_context()
 for i,x in enumerate(data):
  f=R/x['path']; mobile=x['mode'] in ('staff','dealer');p=c.new_page();p.set_viewport_size({'width':393 if mobile else 1440,'height':852 if mobile else 1000});errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
  try:
   h=f.read_text();scripts=re.findall(r'<script(?: src="([^"]+)")?>(.*?)</script>',h,re.S);h=re.sub(r'<script[^>]*>.*?</script>','',h,flags=re.S);h=re.sub(r'<link rel="stylesheet" href="([^"]+)">',lambda m:'<style>'+ (f.parent/m[1]).resolve().read_text()+'</style>',h);p.set_content(h,wait_until='domcontentloaded');p.evaluate("Object.defineProperty(window,'localStorage',{configurable:true,value:{d:{},getItem(k){return this.d[k]??null},setItem(k,v){this.d[k]=String(v)},removeItem(k){delete this.d[k]}}})")
   for path,code in scripts:p.add_script_tag(content=(f.parent/path).resolve().read_text() if path else code)
   widths=p.evaluate('''()=>{let a=document.querySelector('#mscroll'),m=document.querySelector('.modalbody');return {root:document.documentElement.scrollWidth-innerWidth,content:a?a.scrollWidth-a.clientWidth:0,modal:m?m.scrollWidth-m.clientWidth:0,text:document.querySelector('#app')?.textContent?.length||0,actual:typeof U!=='undefined'?U.page:''}}''')
   result.append({'path':x['path'],'mode':x['mode'],'errors':errors,'width':widths})
  except Exception as e:result.append({'path':x['path'],'mode':x['mode'],'errors':errors+[str(e)]})
  finally:p.close()
  if (i+1)%20==0:print(i+1,flush=True);(R/'docs/render-v3.7.json').write_text(json.dumps(result,ensure_ascii=False,indent=2))
 b.close()
(R/'docs/render-v3.7.json').write_text(json.dumps(result,ensure_ascii=False,indent=2));print('TOTAL',len(result),'ERRORS',sum(bool(r['errors']) for r in result),'MOBILE OVERFLOW',[(r['path'],r.get('width')) for r in result if r['mode'] in ('staff','dealer') and max(r.get('width',{}).get('content',0),r.get('width',{}).get('modal',0))>2],flush=True)
