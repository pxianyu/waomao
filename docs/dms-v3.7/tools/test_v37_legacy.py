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
 load('pages/pc/product-edit.html');p.set_default_timeout(4000)
 print('customers',ev('S.customers.map(c=>({id:c.id,type:c.type,level:c.level,owner:c.owner}))'));print('actor',ev('actorName()'))
 p.locator('#p35-tier-enabled').check()
 def rows():return p.locator('.p35-ranges tbody tr')
 def prices(a,b):
  rows().nth(0).locator('input').nth(2).fill(str(a));rows().nth(1).locator('input').nth(2).fill(str(b))
 prices(100,95)
 for kind,txt,target,pr in [('type','客户类型阶梯价',ev("C('DL002').type"),(93,90)),('level','客户等级阶梯价',ev("C('DL003').level"),(88,85)),('customer','指定经销商阶梯价','DL001',(84,80))]:
  p.get_by_role('button',name='＋ 新增价格方案',exact=True).click();p.get_by_role('button',name=txt,exact=True).click()
  p.locator('.p36-pricing-target select').nth(1).select_option(target);prices(*pr)
 assert p.locator('.p37-tabs [role=tab]').count()==4
 p.locator('#p35-tier').scroll_into_view_if_needed();p.screenshot(path=str(root/'v36-tier-schemes.png'))
 p.get_by_role('button',name='保存商品',exact=True).click(); print('save',p.locator('#toast').inner_text());test("P('SP001').tier35.groups.length===4")
 print('prices',ev("['DL001','DL002','DL003'].map(id=>[id,resolvePrice(P('SP001'),C(id),101,'直营','箱').unitPrice,resolvePrice(P('SP001'),C(id),101,'直营','箱').source])"))
 test("resolvePrice(P('SP001'),C('DL001'),101,'直营','箱').unitPrice===80 && resolvePrice(P('SP001'),C('DL002'),101,'直营','箱').unitPrice===90 && resolvePrice(P('SP001'),C('DL003'),101,'直营','箱').unitPrice===85 && B32.normalPrice34(P('SP001'),'箱',101)===95")
 ev("productEdit('SP001')");assert p.locator('.p37-tabs [role=tab]').count()==4;p.locator('.p37-tabs [role=tab]').nth(1).click();assert rows().nth(1).locator('input').nth(2).input_value()=='90';ev('closeModal()');print('tiers PASS')
 test("!navgroups.flatMap(x=>x[1]).some(x=>['trade32','visit32'].includes(x[0]))")
 ev("go('customers');customerEdit('DL001')");assert p.locator('.p36-trade').count()==1;ev("document.querySelector('.p36-trade').open=true");p.locator('[name=trade36_locale]').select_option('en-US');p.locator('[name=trade36_currency]').select_option('USD');p.locator('[name=trade36_taxId]').fill('US-DEMO-123');p.locator('[name=trade36_region]').fill('US');p.locator('[name=addrMode36]').select_option('intl')
 for k,v in {'region':'US','country':'United States','state':'California','city':'Los Angeles','postal':'90001','street':'123 Example Road'}.items():p.locator('[name=intl36_'+k+']').fill(v)
 p.locator('.p36-trade').scroll_into_view_if_needed();p.screenshot(path=str(root/'v36-customer-form.png'));p.get_by_role('button',name='保存客户与主账号',exact=True).click();print('customer toast',p.locator('#toast').inner_text());test("B36.customerTrade('DL001').currency==='USD' && B36.customerTrade('DL001').taxId==='US-DEMO-123' && defaultAddress19(C('DL001')).country==='United States'")
 ev("customerEdit('DL001')");assert p.locator('[name=addrMode36]').input_value()=='intl';ev('closeModal()');print('customer PASS')
 # use owner identity, test actual plan completion, record and task once.
 print('accounts',ev('S.accounts16.map(a=>({id:a.id,name:a.name,roles:a.roles}))'))
 ev("U.identity=S.accounts16.find(a=>a.name===C('DL001').owner).id;U.staff=actorName();go('follow')")
 print('follow actor',ev('actorName()'));test("can16('follow','新增')")
 ev("p36FollowTab('plans');p36Plan('DL001')");p.locator('#planFields36 [name=method]').select_option('拜访');p.locator('#planFields36 [name=goal]').fill('本周补货');p.get_by_role('button',name='保存',exact=True).click();test("B36.visits()[0].goal==='本周补货'")
 p.screenshot(path=str(root/'v36-follow-plan.png'))
 ev("b32visitDetail(B36.visits()[0].id)");p.get_by_role('button',name='签到',exact=True).click();p.locator('#visitResult32 [name=result]').fill('已沟通补货');p.locator('#visitResult32 [name=next]').fill(ev('today()'));p.get_by_role('button',name='完成跟进',exact=True).click();test("B36.visits()[0].status==='已完成' && S.follow.filter(f=>f.visitId===B36.visits()[0].id).length===1 && S.tasks.some(t=>t.followId===B36.visits()[0].followId)");ev("b32visitFinish(B36.visits()[0].id);p36FollowTab('records')");test("S.follow.filter(f=>f.visitId===B36.visits()[0].id).length===1");p.screenshot(path=str(root/'v36-follow-records.png'));print('follow PASS')
 assert not errors,errors;print('all PASS');b.close()
