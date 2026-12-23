#!/usr/bin/env python3
"""Conector do motor de identidade, de ponta a ponta por HTTP real num laboratório sintético.
Uso: LAB=mm-id229 python3 lab.py   (o laboratório precisa de WooCommerce, account-manager e lab-ops.php copiado para /tmp/ops.php)"""
import os,re,json,subprocess,sys,base64,urllib.request,urllib.parse,http.cookiejar,urllib.error
LAB=os.environ.get('LAB','mm-id229');URL=os.environ.get('LAB_URL') or [l.split('=',1)[1] for l in open('/tmp/%s.env'%LAB.replace('mm-id','mm-id')).read().split('\n') if l.startswith('LAB_URL=')][0]
def ops(*a): return subprocess.run(['docker','exec','-u','www-data',LAB+'-web','php','/tmp/ops.php',*a],capture_output=True,text=True).stdout.strip()
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
def client():
    cj=http.cookiejar.CookieJar(); return cj,urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj),NoRedir)
def req(op,path,data=None,headers=None):
    r=urllib.request.Request(URL+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers or {})
    try: x=op.open(r); return x.status,dict(x.headers),x.read().decode('utf8','replace')
    except urllib.error.HTTPError as e: return e.code,dict(e.headers),e.read().decode('utf8','replace')
def has_auth(cj): return any(c.name.startswith('wordpress_logged_in') for c in cj)
def wp_login(user,pw):
    cj,op=client(); req(op,'/wp-login.php'); st,h,b=req(op,'/wp-login.php',{'log':user,'pwd':pw,'wp-submit':'Log In','redirect_to':URL+'/my-account/','testcookie':'1'},{'Cookie':'wordpress_test_cookie=WP%20Cookie%20check'}); return cj,op,st,has_auth(cj)
def logged_in(op): st,h,b=req(op,'/my-account/'); return 'customer-logout' in b or 'woocommerce-MyAccount-navigation' in b
fail=0;n=0
def ck(name,ok,extra=''):
    global fail,n; n+=1
    if not ok: fail+=1
    print(('OK  ' if ok else 'FAIL'),name,extra if not ok else '')
CLI={'cli1':'Senha-Cli-1!x','cli2':'Senha-Cli-2!x','cli3':'Senha-Cli-3!x'};ADM=('dono','Senha-Adm-1!x');GER=('gerente','Senha-Ger-1!x')
print(ops('setup').split('\n')[-1] and 'setup ok'); ops('mode','off'); subprocess.run(['docker','exec','-u','www-data',LAB+'-web','php','/tmp/ops.php','mode','off'],capture_output=True)
# A) sombra
ops('mode','shadow'); ops('rmuser'); ops('wipe'); ops('reset')
ops('mode','shadow'); cj,op,st,ok=wp_login('cli1',CLI['cli1']); ck('sombra: o WordPress ainda autentica o cliente',ok and logged_in(op))
rep=json.loads(ops('migrate')); ck('migração importa clientes e ignora equipe (administrador/gerente nem são lidos)',rep['imported']>=3 and json.loads(ops('state'))['staff_in_engine']==0,rep)
ck('migração é idempotente',json.loads(ops('migrate'))['imported']==0)
ck('sombra: o motor não autentica (autoridade WordPress)',set(json.loads(ops('state'))['authority'])=={'wordpress'})
app_c=ops('apppw','cli1');app_a=ops('apppw','dono')
# B) cutover em laboratório
ck('promoção passa a autoridade ao motor',int(ops('promote'))>=3); ops('mode','enforce')
cj,op,st,ok=wp_login('cli1',CLI['cli1']); ck('enforce: cliente entra pelo motor (wp-login)',ok and logged_in(op),st)
s=json.loads(ops('state')); ck('o primeiro login migrou o hash para argon2id e criou sessão no motor',any(h.startswith('$argon2id') for h in s['hash_prefix']) and s['sessions_active']>=1,s)
ck('senha errada é recusada',not wp_login('cli1','errada-errada-9')[3])
ck('senha em branco é recusada',not wp_login('cli1','')[3])
ck('e-mail no lugar do login também funciona',wp_login('cli2@example.test',CLI['cli2'])[3])
# C) caminhos alternativos
b64=lambda u,p:'Basic '+base64.b64encode(('%s:%s'%(u,p)).encode()).decode()
_,op0=client(); st,_,_=req(op0,'/wp-json/wp/v2/users/me',headers={'Authorization':b64('cli1',app_c.replace(' ',''))}); ck('senha de aplicativo de CLIENTE é recusada',st in (401,403),st)
st,_,_=req(op0,'/wp-json/wp/v2/users/me',headers={'Authorization':b64('dono',app_a.replace(' ',''))}); ck('senha de aplicativo da EQUIPE continua valendo',st==200,st)
xml=lambda u,p:'<?xml version="1.0"?><methodCall><methodName>wp.getUsersBlogs</methodName><params><param><value>%s</value></param><param><value>%s</value></param></params></methodCall>'%(u,p)
def xmlrpc(u,p): r=urllib.request.Request(URL+'/xmlrpc.php',data=xml(u,p).encode(),headers={'Content-Type':'text/xml'}); 
def xr(u,p):
    try: return urllib.request.urlopen(urllib.request.Request(URL+'/xmlrpc.php',data=xml(u,p).encode(),headers={'Content-Type':'text/xml'})).read().decode()
    except Exception as e: return 'ERR '+str(e)
a=xr('cli1',CLI['cli1']);ck('XML-RPC com credenciais de cliente é recusado',('faultCode' in a) and 'blogName' not in a,a[:120])
a=xr(*ADM);ck('XML-RPC da equipe segue funcionando',('blogName' in a) or ('url' in a),a[:120])
ck('administrador entra normalmente (equipe preservada)',wp_login(*ADM)[3]); ck('gerente de loja entra normalmente',wp_login(*GER)[3])
# formulário do Woo
cj,op=client(); st,h,b=req(op,'/my-account/'); nonce=re.search(r'name="woocommerce-login-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-login-nonce"',b)
st,h,b=req(op,'/my-account/',{'username':'cli3','password':CLI['cli3'],'login':'Log in','woocommerce-login-nonce':nonce.group(1) if nonce else '','_wp_http_referer':'/my-account/'}); ck('formulário de login do WooCommerce usa o motor',has_auth(cj) and logged_in(op),st)
cj,op=client(); st,h,b=req(op,'/my-account/'); nonce=re.search(r'name="woocommerce-login-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-login-nonce"',b)
req(op,'/my-account/',{'username':'cli3','password':'errada-errada-1','login':'Log in','woocommerce-login-nonce':nonce.group(1) if nonce else ''}); ck('formulário do Woo recusa senha errada',not has_auth(cj))
# D) revogação e suspensão
cj,op,st,ok=wp_login('cli2',CLI['cli2']); ck('sessão do cliente vale antes da revogação',logged_in(op)); ops('revoke','cli2'); ck('revogar no motor derruba a sessão do WordPress na hora',not logged_in(op))
cj,op,st,ok=wp_login('cli3',CLI['cli3']); ck('cliente entra de novo após revogação',ok and logged_in(op)); ops('suspend','cli3'); ck('suspender no motor invalida o cookie existente',not logged_in(op)); ck('conta suspensa não entra',not wp_login('cli3',CLI['cli3'])[3]); ops('suspend','cli3','active')
# E) troca de senha pelo WordPress sincroniza o motor
ops('newpass','cli1','Nova-Cli-1!yz'); ck('senha trocada no WordPress: a nova entra e a antiga não',wp_login('cli1','Nova-Cli-1!yz')[3] and not wp_login('cli1',CLI['cli1'])[3])
# F) novo cadastro entra no motor
cj,op=client(); st,h,b=req(op,'/my-account/'); nn=re.search(r'name="woocommerce-register-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-register-nonce"',b)
st,h,b=req(op,'/my-account/',{'ac_first_name':'Novo','email':'novo229@example.test','password':'Senha-Nova-1!xyz','register':'Register','woocommerce-register-nonce':nn.group(1) if nn else '','_wp_http_referer':'/my-account/'}); ck('cadastro pelo Woo cria a conta e a adota no motor',ops('registered','novo229@example.test').endswith('engine=sim'),ops('registered','novo229@example.test'))
# G) rollback
ops('mode','shadow'); out=json.loads(ops('rollback')); ck('rollback devolve a autoridade ao WordPress',out['reverted']>=3,out)
ck('depois do rollback o WordPress autentica com a senha trocada (escrita dupla manteve o hash válido)',wp_login('cli1','Nova-Cli-1!yz')[3] and ops('wphash','cli1','Nova-Cli-1!yz')=='valid')

# H) segurança do cliente: 2FA, segundo passo no login, sessões
import hmac,hashlib,struct,time,base64 as b32
def totp(secret,off=0):
    k=b32.b32decode(secret.replace(' ','').upper()+'='*(-len(secret.replace(' ',''))%8)); c=int(time.time())//30+off
    h=hmac.new(k,struct.pack('>Q',c),hashlib.sha1).digest(); o=h[-1]&15; return '%06d'%((struct.unpack('>I',h[o:o+4])[0]&0x7fffffff)%1000000)
ops('mode','enforce'); ops('promote'); ops('reset'); ops('newpass','cli2','Senha-Cli-2!x')
SEC='/my-account/seguranca/'
cj,op,st,ok=wp_login('cli2','Senha-Cli-2!x'); st,h,b=req(op,SEC); ck('tela de Segurança aparece para o cliente logado','Verificação em 2 etapas' in b and 'Ativar com aplicativo' in b,st)
nonce=re.search(r'name="_mm_nonce" value="([^"]+)"',b).group(1)
st,h,b=req(op,SEC,{'mm_sec':'start-totp','_mm_nonce':nonce,'mm_password':'errada-errada-1'}); ck('ativar 2FA exige a senha (errada recusa)','Confirme sua senha' in b)
st,h,b=req(op,SEC,{'mm_sec':'start-totp','_mm_nonce':nonce,'mm_password':'Senha-Cli-2!x'}); sec=re.search(r'<code>([A-Z2-7 ]+)</code>',b); ck('senha certa devolve a chave do autenticador',bool(sec))
secret=sec.group(1).replace(' ','')
st,h,b=req(op,SEC,{'mm_sec':'confirm-totp','_mm_nonce':nonce,'mm_code':'000000'}); ck('código errado não ativa','Código incorreto' in b)
st,h,b=req(op,SEC,{'mm_sec':'confirm-totp','_mm_nonce':nonce,'mm_code':totp(secret)}); codes=re.search(r'<pre>(.*?)</pre>',b,re.S); ck('código certo ativa e mostra códigos de recuperação uma vez',bool(codes) and len(codes.group(1).split())>=8); rec=codes.group(1).split() if codes else []
st,h,b=req(op,SEC,{'mm_sec':'revoke-others','_mm_nonce':nonce}); ck('encerrar outras sessões funciona e mantém a atual','encerradas' in b and 'este aparelho' in b)
st,h,b=req(op,SEC,{'mm_sec':'revoke','_mm_nonce':'invalido','session':'x'}); ck('ação sem nonce válido é recusada','expirada' in b)
# login com 2FA (segundo passo em página própria)
MFA='/my-account/?mm-mfa=1'
def login_mfa(user,pw):
    cj,op=client(); req(op,'/wp-login.php'); st,h,b=req(op,'/wp-login.php',{'log':user,'pwd':pw,'wp-submit':'Log In','testcookie':'1'},{'Cookie':'wordpress_test_cookie=WP%20Cookie%20check'}); return cj,op,st,h.get('Location','')
def step(op,code):
    st,h,b=req(op,MFA); nn=re.search(r'name="_mm_nonce" value="([^"]+)"',b); 
    if not nn: return st,h.get('Location',''),b
    st,h,b=req(op,MFA,{'_mm_nonce':nn.group(1),'mm_code':code}); return st,h.get('Location',''),b
cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x'); ck('com 2FA, a senha sozinha NÃO entra e leva ao segundo passo',not has_auth(cj) and st==302 and 'mm-mfa' in loc,(st,loc))
st,loc,b=step(op,'000000'); ck('código errado no segundo passo não entra e a página volta',not has_auth(cj) and 'Código inválido' in b)
used_totp=totp(secret,1); st,loc,b=step(op,used_totp); ck('código TOTP certo entra (passo seguinte; o atual foi usado na ativação)',has_auth(cj) and logged_in(op),(st,loc))
cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x'); st,loc,b=step(op,rec[0]); ck('código de recuperação entra',has_auth(cj) and logged_in(op))
cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x'); st,loc,b=step(op,rec[0]); ck('código de recuperação não vale duas vezes',not has_auth(cj))
cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x'); st,loc,b=step(op,used_totp); ck('o mesmo código TOTP não vale duas vezes',not has_auth(cj))
cj,op=client(); st,h,b=req(op,MFA); ck('a página do segundo passo sem desafio não abre (volta à conta)',st==302 and 'mm-mfa-expired' in h.get('Location',''))
cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x'); cj3,op3,st3,loc3=login_mfa('cli3','Senha-Cli-3!x'); ck('conta sem 2FA entra direto mesmo ao lado de uma com 2FA',has_auth(cj3))
ops('reset'); cj,op,st,loc=login_mfa('cli2','Senha-Cli-2!x')
for i in range(6): step(op,'%06d'%(111111+i))
st,loc,b=step(op,rec[1]); ck('depois de 5 erros o desafio fecha: nem o código certo entra',not has_auth(cj))
# I) caminhos reais do WooCommerce (cadastro com login automático e troca de senha em Detalhes da conta)
ops('reset'); cj,op,st,ok=wp_login('cli3','Senha-Cli-3!x'); st,h,b=req(op,'/my-account/edit-account/')
fld=lambda n: (re.search(r'name="%s"[^>]*value="([^"]*)"'%n,b) or re.search(r'value="([^"]*)"[^>]*name="%s"'%n,b))
nn=re.search(r'name="save-account-details-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="save-account-details-nonce"',b)
ck('formulário Detalhes da conta abre',bool(nn))
if nn:
    st,h,b2=req(op,'/my-account/edit-account/',{'account_first_name':'Cli','account_last_name':'Tres','account_display_name':'Cli Tres','account_email':'cli3@example.test','password_current':'Senha-Cli-3!x','password_1':'Troca-Woo-3!ab','password_2':'Troca-Woo-3!ab','save-account-details-nonce':nn.group(1),'save_account_details':'Save changes','action':'save_account_details','_wp_http_referer':'/my-account/edit-account/'})
    ck('após trocar a senha no Woo a sessão atual continua válida',logged_in(op))
    ck('a senha nova entra e a antiga NÃO (engine acompanha o hash do WordPress)',wp_login('cli3','Troca-Woo-3!ab')[3] and not wp_login('cli3','Senha-Cli-3!x')[3])
cj,op=client(); st,h,b=req(op,'/my-account/'); nn=re.search(r'name="woocommerce-register-nonce"[^>]*value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-register-nonce"',b)
st,h,b=req(op,'/my-account/',{'ac_first_name':'Auto','email':'auto229@example.test','password':'Senha-Auto-1!xy','register':'Register','woocommerce-register-nonce':nn.group(1),'_wp_http_referer':'/my-account/'})
ck('cadastro pelo Woo já deixa o cliente logado na requisição seguinte (sessão do motor aberta no contexto confiável)',has_auth(cj) and logged_in(op))
ck('e o cliente recém-cadastrado entra de novo depois, pelo motor',wp_login('auto229@example.test','Senha-Auto-1!xy')[3])
ops('reset')
print('OK %d verificações'%n if not fail else '%d de %d falharam'%(fail,n)); sys.exit(1 if fail else 0)
