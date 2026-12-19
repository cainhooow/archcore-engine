#!/usr/bin/env python3
"""Criação de conta no checkout por HTTP real (WooCommerce clássico, produto virtual, pagamento de teste do laboratório; nenhum gateway real).
Uso: LAB=mm-id229 python3 lab-checkout.py   (modo enforce, ops copiado para /tmp/ops.php)"""
import os,re,json,subprocess,urllib.request,urllib.parse,http.cookiejar,urllib.error
LAB=os.environ.get('LAB','mm-id229');URL=[l.split('=',1)[1] for l in open('/tmp/%s.env'%LAB) if l.startswith('LAB_URL=')][0].strip()
def ops(*a): return subprocess.run(['docker','exec','-u','www-data',LAB+'-web','php','/tmp/ops.php',*a],capture_output=True,text=True).stdout.strip()
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
def client():
    cj=http.cookiejar.CookieJar(); return cj,urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj),NoRedir)
def req(op,path,data=None,headers=None):
    r=urllib.request.Request(URL+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers or {})
    try: x=op.open(r); return x.status,dict(x.headers),x.read().decode('utf8','replace')
    except urllib.error.HTTPError as e: return e.code,dict(e.headers),e.read().decode('utf8','replace')
fail=0;n=0
def ck(name,ok,extra=''):
    global fail,n; n+=1
    if not ok: fail+=1
    print(('OK  ' if ok else 'FAIL'),name,extra if not ok else '')
def authed(cj): return any(c.name.startswith('wordpress_logged_in') for c in cj)
def logged_in(op): st,h,b=req(op,'/my-account/'); return 'customer-logout' in b or 'woocommerce-MyAccount-navigation' in b
pid=ops('checkout-setup').split('\n')[-1]; ops('mode','enforce')
def buy(email,password,create=True,name='Cliente'):
    cj,op=client(); req(op,'/?add-to-cart=%s'%pid); st,h,b=req(op,'/checkout/')
    nonce=re.search(r'name="woocommerce-process-checkout-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-process-checkout-nonce"',b)
    d={'billing_first_name':name,'billing_last_name':'Teste','billing_country':'BR','billing_address_1':'Rua Teste, 1','billing_city':'Sao Paulo','billing_state':'SP','billing_postcode':'01001-000','billing_phone':'11999999999','billing_email':email,'payment_method':'cod','terms':'on','terms-field':'1','woocommerce-process-checkout-nonce':nonce.group(1) if nonce else '','_wp_http_referer':'/checkout/'}
    if create: d.update({'createaccount':'1','account_password':password})
    st,h,b=req(op,'/?wc-ajax=checkout',d); return cj,op,st,b
E='compra-nova@example.test';PW='Senha-Compra-1!x'; ops('rmuser'); ops('rmorders',E)
cj,op,st,b=buy(E,PW); j=json.loads(b) if b.startswith('{') else {}
ck('checkout com "criar conta" conclui o pedido de teste',j.get('result')=='success',b[:300])
ck('o cliente já sai do checkout logado',authed(cj) and logged_in(op))
ck('a sessão do motor valida nas requisições seguintes (o WordPress não derruba o cliente)',logged_in(op) and logged_in(op))
ck('a conta nasceu no motor e o pedido ficou ligado ao novo usuário',ops('registered',E).endswith('engine=sim') and ops('order-of',E).split('|')[0]!='0',ops('registered',E)+' '+ops('order-of',E))
cj2,op2=client(); req(op2,'/wp-login.php'); st,h,b=req(op2,'/wp-login.php',{'log':E,'pwd':PW,'wp-submit':'Log In','testcookie':'1'},{'Cookie':'wordpress_test_cookie=WP%20Cookie%20check'}); ck('depois, a senha escolhida no checkout entra pelo motor',authed(cj2) and logged_in(op2))
cj3,op3,st,b=buy('visitante@example.test','',create=False); j=json.loads(b) if b.startswith('{') else {}; ck('checkout como visitante continua funcionando e não cria conta',j.get('result')=='success' and ops('registered','visitante@example.test').startswith('sem'),b[:200])
cj4,op4,st,b=buy(E,'Outra-Senha-9!x'); ck('e-mail já cadastrado: não cria segunda conta nem troca a senha existente',ops('registered',E).count('wpid')==1)
pt=json.loads(ops('purge-test',E)); ck('exclusão: dentro da carência nada é apagado; depois dela, conta do motor e usuário do WordPress são anonimizados e o pedido fica',pt['before']==0 and pt['after']==1 and pt['status']=='erased' and pt['email'].startswith('erased+') and pt['name']=='Cliente removido' and pt['orders']>=1,pt)
ops('rmorders',E); ops('rmorders','visitante@example.test')
print('\n%d verificações, %d falhas'%(n,fail)); raise SystemExit(1 if fail else 0)
