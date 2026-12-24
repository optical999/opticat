import json
app=open('/home/claude/oa-app/index.html').read()
login=open('/home/claude/fb/login.html').read()
shim=open('/home/claude/fb/shim.js').read()
V='10.12.2'
inj=f'''<script src="https://www.gstatic.com/firebasejs/{V}/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/{V}/firebase-auth-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/{V}/firebase-firestore-compat.js"></script>
<script>window.__FB_LOGIN__={json.dumps(login).replace("</","<\\/")};</script>
<script>
{shim}
</script>
'''
i=app.index('<script>\n{')
out=app[:i]+inj+app[i:]
pwa='<link rel="preconnect" href="https://firestore.googleapis.com" crossorigin><link rel="preconnect" href="https://www.gstatic.com" crossorigin><link rel="manifest" href="manifest.webmanifest"><meta name="theme-color" content="#00463c"><link rel="apple-touch-icon" href="icon-192.png"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="OptiCAT"><script>if("serviceWorker" in navigator)addEventListener("load",()=>navigator.serviceWorker.register("sw.js").catch(()=>{}))</script>'
out=out.replace('</head>',pwa+'</head>',1)
import re as _re
_m=_re.search(r'<svg class="oclogo".*?</svg>',out,_re.S)
_logo=_m.group(0).replace('width="34" height="34"','width="84" height="84"') if _m else ''
splash=open('/home/claude/scr/splash.html').read()
out=_re.sub(r'(<body[^>]*>)',lambda mm:mm.group(1)+splash,out,count=1)
open('/home/claude/fb/index.html','w').write(out);print(len(out))
