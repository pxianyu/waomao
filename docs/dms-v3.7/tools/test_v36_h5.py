from playwright.sync_api import sync_playwright
from pathlib import Path
import re,json
root=Path(__file__).resolve().parent.parent
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox']);p=b.new_page(viewport={'width':1440,'height':1000});errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
 def ev(q):return p.evaluate(q)
 def test(q):assert ev(q),q
 def load(path):
  page=root/path;h=page.read_text();scripts=re.findall(r'<script(?: src="([^"]+)")?>(.*?)</script>',h,re.S);h=re.sub(r'<script[^>]*>.*?</script>','',h,flags=re.S);h=re.sub(r'<link rel="stylesheet" href="([^"]+)">',lambda m:'<style>'+ (page.parent/m[1]).resolve().read_text()+'</style>',h);p.set_content(h,wait_until='domcontentloaded');p.evaluate("Object.defineProperty(window,'localStorage',{configurable:true,value:{d:{},getItem(k){return this.d[k]??null},setItem(k,v){this.d[k]=String(v)},removeItem(k){delete this.d[k]}}})")
  for f,code in scripts:p.add_script_tag(content=(page.parent/f).resolve().read_text() if f else code)
  p.wait_for_timeout(150)
 load('pages/staff/follow.html');p.set_viewport_size({'width':393,'height':852});p.set_default_timeout(4000)
 print('initial',ev('({page:U.page,mode:U.mode,actor:actorName()})'));test("U.page==='sfollow'");assert p.locator('.b33-list').count()==1;ev("p36FollowTab('plans')");assert p.locator('.b33-list').count()==1;ev("p36Plan('DL001')");assert p.locator('#planFields36').count()==1;p.locator('#planFields36 [name=method]').select_option('电话');p.locator('#planFields36 [name=goal]').fill('电话沟通采购');p.get_by_role('button',name='保存',exact=True).click();ev("b32visitDetail(B36.visits()[0].id)");assert p.get_by_role('button',name='签到',exact=True).count()==0;p.locator('#visitResult32 [name=result]').fill('已沟通');p.get_by_role('button',name='完成跟进',exact=True).click();test("S.follow.some(f=>f.visitId===B36.visits()[0].id&&f.method==='电话')");ev("p36FollowTab('records')");p.screenshot(path=str(root/'v36-staff-follow.png'));print('overflow',ev("document.querySelector('#mscroll')?.scrollWidth-document.querySelector('#mscroll')?.clientWidth"));test("document.querySelector('#mscroll').scrollWidth<=document.querySelector('#mscroll').clientWidth+1");assert not errors,errors;print('H5 PASS');b.close()
