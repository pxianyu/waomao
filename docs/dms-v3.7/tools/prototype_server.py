"""Optional local-only extraction service; no external AI, telemetry, or storage.
Run from any directory: python tools/prototype_server.py
PDF needs pdftotext; image and scanned PDF need tesseract (+ pdftoppm for PDF).
Never expose this demo server to the public network.
"""
from http.server import ThreadingHTTPServer, SimpleHTTPRequestHandler
from pathlib import Path
from tempfile import TemporaryDirectory
from email import policy
from email.parser import BytesParser
from html.parser import HTMLParser
from urllib.parse import urlparse, parse_qs
from io import BytesIO
import json, subprocess, shutil, re, zipfile, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
MAX=5_000_000
ALLOWED={'.pdf','.png','.jpg','.jpeg','.webp','.tif','.tiff','.eml','.csv','.txt','.xlsx'}
class PlainHTML(HTMLParser):
    def __init__(self):super().__init__();self.parts=[];self.skip=0
    def handle_starttag(self,tag,attrs):
        if tag in ('script','style'):self.skip+=1
        elif tag in ('p','br','div','tr','li'):self.parts.append('\n')
        elif tag in ('td','th'):self.parts.append('\t')
    def handle_endtag(self,tag):
        if tag in ('script','style'):self.skip=max(0,self.skip-1)
    def handle_data(self,data):
        if not self.skip:self.parts.append(data)
def run(args,timeout=18):
    if not shutil.which(args[0]):raise ValueError(f'请安装 {args[0]}')
    p=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,check=False)
    if p.returncode:raise ValueError(f'{args[0]} 无法解析文件')
    return p.stdout.decode('utf-8','replace')[:150_000]
def xlsx_text(data):
    with zipfile.ZipFile(BytesIO(data)) as z:
        def xml(name):
            i=z.getinfo(name)
            if i.file_size>8_000_000:raise ValueError('工作表过大')
            return ET.fromstring(z.read(i))
        ns={'x':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
        try:shared=[''.join(t.text or '' for t in si.findall('.//x:t',ns)) for si in xml('xl/sharedStrings.xml').findall('x:si',ns)]
        except KeyError:shared=[]
        out=[]
        for r in xml('xl/worksheets/sheet1.xml').findall('.//x:row',ns)[:1000]:
            vals=[]
            for c in r.findall('x:c',ns):
                ref=re.sub(r'\d','',c.get('r',''));col=0
                for ch in ref:col=col*26+ord(ch)-64
                if not 1<=col<=20:continue
                vals.extend(['']*max(0,col-len(vals)));typ=c.get('t');v=c.findtext('x:v','',ns)
                vals[col-1]=shared[int(v)] if typ=='s' and v.isdigit() and int(v)<len(shared) else ''.join(t.text or '' for t in c.findall('.//x:t',ns)) if typ=='inlineStr' else v
            out.append('\t'.join(vals))
        return '\n'.join(out)
def extract(data,suffix,depth=0):
    if len(data)>MAX or suffix not in ALLOWED:raise ValueError('不支持的格式或文件超过 5MB')
    if suffix in ('.csv','.txt'):return data.decode('utf-8-sig','replace'),'文本'
    if suffix=='.xlsx':return xlsx_text(data),'XLSX 第一工作表'
    if suffix=='.eml':
        msg=BytesParser(policy=policy.default).parsebytes(data);out=[]
        body=msg.get_body(preferencelist=('plain','html'))
        if body:
            txt=body.get_content()
            if body.get_content_type()=='text/html':p=PlainHTML();p.feed(txt);txt=''.join(p.parts)
            out.append(txt)
        if depth==0:
            for part in list(msg.iter_attachments())[:5]:
                ext=Path(part.get_filename() or '').suffix.lower();raw=part.get_payload(decode=True)
                if ext in ALLOWED-{'.eml'} and raw:
                    try:out.append(extract(raw,ext,1)[0])
                    except (ValueError,subprocess.SubprocessError,KeyError,zipfile.BadZipFile,ET.ParseError):out.append('[附件需人工处理]')
        return '\n'.join(out)[:150_000],'邮件正文与支持的附件'
    with TemporaryDirectory() as tmp:
        f=Path(tmp)/('upload'+suffix);f.write_bytes(data)
        if suffix=='.pdf':
            txt=run(['pdftotext','-f','1','-l','5','-layout',str(f),'-'])
            if txt.strip():return txt,'PDF 文本（前5页）'
            if not shutil.which('pdftoppm'):raise ValueError('扫描 PDF 需安装 pdftoppm')
            prefix=str(Path(tmp)/'page');run(['pdftoppm','-f','1','-l','3','-scale-to','1800','-png',str(f),prefix]);imgs=sorted(Path(tmp).glob('page-*.png'))
            if not imgs:raise ValueError('扫描 PDF 没有可解析页面')
            return '\n'.join(run(['tesseract',str(img),'stdout','-l','eng','--psm','6']) for img in imgs),'扫描 PDF OCR（前3页，英文）'
        return run(['tesseract',str(f),'stdout','-l','eng','--psm','6']),'本地图片 OCR（英文）'
class Handler(SimpleHTTPRequestHandler):
    def __init__(self,*a,**kw):super().__init__(*a,directory=str(ROOT),**kw)
    def do_POST(self):
        u=urlparse(self.path)
        if u.path!='/api/prototype/extract':self.send_error(404);return
        # Restrict demo to local host and same-origin requests.
        host=self.headers.get('Host','');origin=self.headers.get('Origin','')
        if host not in ('127.0.0.1:8080','localhost:8080') or origin and origin not in ('http://127.0.0.1:8080','http://localhost:8080'):
            self.send_error(403);return
        try:
            n=int(self.headers.get('Content-Length','0'));ext=parse_qs(u.query).get('suffix',[''])[0].lower()
            if not 0<n<=MAX:raise ValueError('文件大小必须在 5MB 以内')
            data=self.rfile.read(n);txt,method=extract(data,ext);result={'text':txt,'method':method,'warning':'识别结果需要人工核对；未调用大模型。'};status=200
        except Exception as e:result={'error':str(e)[:240]};status=422
        raw=json.dumps(result,ensure_ascii=False).encode();self.send_response(status);self.send_header('Content-Type','application/json; charset=utf-8');self.send_header('Content-Length',str(len(raw)));self.send_header('Cache-Control','no-store');self.end_headers();self.wfile.write(raw)
if __name__=='__main__':
    print('Local DMS prototype: http://127.0.0.1:8080/ (no external AI calls)');ThreadingHTTPServer(('127.0.0.1',8080),Handler).serve_forever()
