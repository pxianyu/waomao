from playwright.sync_api import sync_playwright
from pathlib import Path
import json,re
root=Path(__file__).resolve().parent.parent
with sync_playwright() as pw:
 b=pw.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox']);p=b.new_page(viewport={'width':1440,'height':1000});errors=[];p.on('pageerror',lambda e:errors.append(str(e)))
 h=(root/'pages/pc/product-edit.html').read_text();scripts=re.findall(r'<script(?: src="([^"]+)")?>(.*?)</script>',h,re.S);h=re.sub(r'<script[^>]*>.*?</script>','',h,flags=re.S);h=re.sub(r'<link rel="stylesheet" href="([^"]+)">',lambda m:'<style>'+ (root/'pages/pc'/m[1]).resolve().read_text()+'</style>',h);p.set_content(h,wait_until='domcontentloaded');p.evaluate("Object.defineProperty(window,'localStorage',{value:{d:{},getItem(k){return this.d[k]??null},setItem(k,v){this.d[k]=String(v)},removeItem(k){delete this.d[k]}}})")
 for f,code in scripts:p.add_script_tag(content=(root/'pages/pc'/f).resolve().read_text() if f else code)
 p.set_default_timeout(4000);p.wait_for_timeout(150);assert not errors,errors
 def ev(q):return p.evaluate(q)
 def assert_js(q):assert ev(q),q
 def rows():return p.locator('.p35-ranges tbody tr')
 assert p.locator('#p35-scope').count()==1 and p.locator('#p35-tier').count()==1
 assert_js("!navgroups.flatMap(x=>x[1]).some(x=>['tiers32','catalog32'].includes(x[0]))")
 p.locator('#p35-tier-enabled').check()
 rows().nth(0).locator('input').nth(2).fill('100')
 rows().nth(1).locator('input').nth(1).fill('500')
 rows().nth(1).locator('input').nth(2).fill('95')
 p.get_by_role('button',name='＋ 添加阶梯',exact=True).click()
 rows().nth(2).locator('input').nth(2).fill('90')
 assert rows().nth(2).locator('input').nth(0).input_value()=='501'
 p.locator('#p35-tier').scroll_into_view_if_needed();p.wait_for_timeout(100);p.screenshot(path=str(root/'v35-test-tier.png'))
 # invalid overlapping range blocks save
 rows().nth(1).locator('input').nth(1).fill('50');ev('saveProduct()');assert p.locator('#p35-tier').count()==1;assert '阶梯区间' in p.locator('#toast').inner_text();rows().nth(1).locator('input').nth(1).fill('500')
 # save through original form
 p.get_by_role('button',name='保存商品',exact=True).click();print('save toast',p.locator('#toast').inner_text());assert p.locator('#p35-tier').count()==0
 print('prices',ev("[1,100,101,500,501].map(q=>resolvePrice(P('SP001'),C('DL002'),q,'直营','箱').unitPrice)"));assert_js("JSON.stringify([1,100,101,500,501].map(q=>resolvePrice(P('SP001'),C('DL002'),q,'直营','箱').unitPrice))===JSON.stringify([100,100,95,95,90])")
 assert_js("resolvePrice(P('SP001'),C('DL001'),501,'直营','箱').unitPrice===84 && resolvePrice(P('SP001'),C('DL003'),501,'直营','箱').unitPrice===88")
 assert_js("B32.normalPrice34(P('SP001'),'箱',101)===95 && B32.normalPrice34(P('SP001'),'箱',501)===90")
 assert_js("orderLine18(P('SP001'),C('DL002'),'直营','箱',101).unitPrice===95 && orderLine18(P('SP001'),C('DL002'),'直营','箱',101).qty===101")
 assert_js("orderLine18(P('SP001'),C('DL002'),'直营','托',101).unitPrice===960")
 assert_js("resolvePrice(P('SP001'),C('DL002'),501,'直营','箱','2100-01-01').unitPrice===96")
 print('range, precedence, ordinary directory, invalid rejection, order-line and unit/date isolation PASS')
 ev("productEdit('SP001')");assert rows().count()==3
 p.locator('#p35-scope-mode').select_option('customer');p.locator('#p35-customers label').filter(has_text='兴盛商贸').locator('input').check();p.locator('#p35-scope').scroll_into_view_if_needed();p.wait_for_timeout(100);p.screenshot(path=str(root/'v35-test-scope.png'))
 p.get_by_role('button',name='应用到全部规格').click();p.get_by_role('button',name='保存商品',exact=True).click();assert p.locator('#p35-tier').count()==0
 assert_js("allowedSKU(P('SP001'),C('DL001'),'直营')&&!allowedSKU(P('SP001'),C('DL002'),'直营')&&!allowedSKU(P('SP007'),C('DL002'),'直营')&&!B32.publicProduct34(P('SP001'))")
 print('scope applied to all SKU and ordinary directory exclusion PASS')
 ev("productEdit('SP001')");p.locator('#p35-tier-enabled').uncheck();p.get_by_role('button',name='保存商品',exact=True).click();assert_js("!P('SP001').tier35.enabled && P('SP001').tier35.groups[0].rows.length===3 && B32.normalPrice34(P('SP001'),'箱',501)===96")
 print('disable retains tiers PASS')
 ev("productEdit('SP001')");p.locator('#p35-tier-enabled').check();p.get_by_role('button',name='保存商品',exact=True).click();assert_js("B32.normalPrice34(P('SP001'),'箱',501)===90")
 # old restrictions preserved for unchanged SKU
 ev("S.sellScopes.push({id:'legacy-test',status:'启用',channel:'全部',targetType:'指定客户',target:'DL002',mode:'指定商品',pids:['SP002']});productEdit('SP003')")
 assert p.locator('#p35-scope-mode').input_value()=='legacy'
 p.get_by_role('button',name='保存商品',exact=True).click();assert_js("!allowedSKU(P('SP003'),C('DL002'),'直营')")
 print('legacy restrictions retained PASS')
 assert not errors,errors;print('all passed',errors);b.close()
