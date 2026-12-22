#!/usr/bin/env python3
"""Entrada com o Google por HTTP real no laboratório (provedor falso em 127.0.0.1:8099 dentro do contêiner; ver fake-idp.php).
Uso: LAB=mm-id229 python3 lab-google.py  (lab-ops.php copiado para /tmp/ops.php, fake-idp rodando, modo enforce)"""
import os,re,json,subprocess,base64,urllib.request,urllib.parse,http.cookiejar,urllib.error
LAB=os.environ.get('LAB','mm-id229');URL=[l.split('=',1)[1] for l in open('/tmp/%s.env'%LAB) if l.startswith('LAB_URL=')][0].strip()
def ops(*a): return subprocess.run(['docker','exec','-u','www-data',LAB+'-web','php','/tmp/ops.php',*a],capture_output=True,text=True).stdout.strip()
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
def client():
    cj=http.cookiejar.CookieJar(); return cj,urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj),NoRedir)
def req(op,path,data=None,headers=None):
    r=urllib.request.Request(path if path.startswith('http') else URL+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers or {})
    try: x=op.open(r); return x.status,dict(x.headers),x.read().decode('utf8','replace')
    except urllib.error.HTTPError as e: return e.code,dict(e.headers),e.read().decode('utf8','replace')
import hashlib
def cookie_name(state): return 'mm_g_'+hashlib.sha256(state.encode()).hexdigest()[:16]
def authed(cj): return any(c.name.startswith('wordpress_logged_in') for c in cj)
def logged_in(op): st,h,b=req(op,'/my-account/'); return 'customer-logout' in b or 'woocommerce-MyAccount-navigation' in b
def pwlogin(user,pw):
    cj,op=client(); req(op,'/wp-login.php'); st,h,b=req(op,'/wp-login.php',{'log':user,'pwd':pw,'wp-submit':'Log In','redirect_to':URL+'/my-account/','testcookie':'1'},{'Cookie':'wordpress_test_cookie=WP%20Cookie%20check'}); return cj,op,authed(cj)
fail=0;n=0
def ck(name,ok,extra=''):
    global fail,n; n+=1
    if not ok: fail+=1
    print(('OK  ' if ok else 'FAIL'),name,extra if not ok else '')
def b64(d): return base64.urlsafe_b64encode(json.dumps(d).encode()).decode().rstrip('=')
def start(op,qs='purpose=login'):
    # O início é sempre um POST da própria loja, como o botão faz; link GET é recusado.
    st,h,b=req(op,'/?mm-google=start',dict(urllib.parse.parse_qsl(qs)),{'Origin':URL}); return st,h
def parse(h):
    loc=h.get('Location','');q=urllib.parse.parse_qs(urllib.parse.urlparse(loc).query);return loc,{k:v[0] for k,v in q.items()}
def google_login(op,claims,mut=None,state_override=None,drop_cookie=False):
    st,h=start(op); loc,q=parse(h)
    if st not in (301,302,303): return None,st,h
    c=dict(claims); c['nonce']=q['nonce']; c.update(mut or {})
    st2,h2,b2=req(op,'/?mm-google=callback&code=%s&state=%s'%(b64(c),state_override or q['state']))
    return q,st2,h2
G=lambda sub,mail,**k:dict({'sub':sub,'email':mail,'email_verified':True},**k)
ops('mode','enforce');ops('google','off');ops('rmuser')
# 1) desligado por padrão
cj,op=client(); st,h,b=req(op,'/?mm-google=start'); ck('desligado: /?mm-google=start devolve 404',st==404,st)
st,h,b=req(op,'/?mm-google=callback&code=x&state=y'); ck('desligado: callback devolve 404',st==404)
st,h,b=req(op,'/my-account/'); ck('desligado: nenhum botão do Google na página de login','mm-gbtn' not in b)
# 2) ligado
ops('google','on'); ck('o segredo do cliente fica selado no banco (nunca em texto)',ops('leak')=='sealed')
st,h,b=req(op,'/my-account/'); css=re.search(r'href=["\']([^"\']*frontend/auth\.css[^"\']*)',b); cssb=urllib.request.urlopen(css.group(1).replace('&#038;','&')).read().decode() if css else ''
ck('ligado: botão com marca G oficial (asset do Core) e texto em português','mm-gbtn' in b and 'Fazer login com o Google' in b and 'google/google-g.svg' in b)
ck('estilos vêm do Core (auth.css), sem <style> inline do plugin',bool(css) and '#747775' in cssb and '#131314' in cssb and not re.search(r'<style[^>]*>[^<]*\.mm-gbtn',b))
st,h,b=req(op,'/my-account/'); ck('a página de login nunca contém o segredo','lab-secret-0123456789abcdef' not in b)
cj,op=client(); st,h=start(op); loc,q=parse(h)
ck('start: redireciona ao host fixo do Google com PKCE S256, state e nonce',st==302 and loc.startswith('https://accounts.google.com/o/oauth2/v2/auth?') and q.get('code_challenge_method')=='S256' and len(q.get('state',''))==64 and len(q.get('nonce',''))>=32 and q.get('response_type')=='code',loc)
ck('start: escopo mínimo (openid email) e URI de redirecionamento exata',q.get('scope')=='openid email' and q.get('redirect_uri')==URL+'/?mm-google=callback',q.get('scope'))
ck('start: cookie de estado httpOnly + SameSite=Lax (nome por estado)',any(v.startswith('mm_g_') and 'httponly' in v.lower() and 'samesite=lax' in v.lower() for k,v in h.items() if k.lower()=='set-cookie') or any(c.name.startswith('mm_g_') and c.has_nonstandard_attr('HttpOnly') for c in cj))
ck('start: sem cache (no-store / LiteSpeed)','no-store' in h.get('Cache-Control','').lower() and 'no-cache' in h.get('X-LiteSpeed-Cache-Control','').lower(),h)
# 3) cadastro novo
cj,op=client(); q,st,h=google_login(op,G('g-new-1','novo-g@example.test'))
ck('callback válido cria cliente novo e entra',st==302 and authed(cj) and logged_in(op),st)
ck('a sessão persiste (o motor reconhece a sessão em requisições seguintes)',logged_in(op) and logged_in(op))
ck('o vínculo é só pelo motor (provedor google)',ops('linked','novo-g@example.test')=='["google"]',ops('linked','novo-g@example.test'))
# replay do estado
cj2,op2=client(); st0,h0=start(op2); l0,q0=parse(h0); code=b64(dict(G('g-new-2','n2@example.test'),nonce=q0['nonce']))
st,h,b=req(op2,'/?mm-google=callback&code=%s&state=%s'%(code,q0['state'])); st,h,b=req(op2,'/?mm-google=callback&code=%s&state=%s'%(code,q0['state']))
cj9,op9=client(); st,h,b=req(op9,'/?mm-google=callback&code=%s&state=%s'%(code,q0['state']),None,{'Cookie':cookie_name(q0['state'])+'='+q0['state']}); ck('state de uso único: repetir o callback (mesmo cookie) falha e não abre sessão',not authed(cj9) and 'mm-g=fail' in h.get('Location',''))
cj3,op3=client(); st0,h0=start(op3); l0,q0=parse(h0)
st,h,b=req(op3,'/?mm-google=callback&code=%s&state=%s'%(b64(dict(G('g-x','x@example.test'),nonce=q0['nonce'])),'0'*64)); ck('state diferente do cookie é recusado',not authed(cj3) and st==302 and 'mm-g=fail' in h.get('Location',''))
cj4,op4=client(); st0,h0=start(op4); l0,q0=parse(h0); op5=client()[1]
st,h,b=req(op5,'/?mm-google=callback&code=%s&state=%s'%(b64(dict(G('g-y','y@example.test'),nonce=q0['nonce'])),q0['state'])); ck('callback sem o cookie de estado (outro navegador) é recusado','mm-g=fail' in h.get('Location','') and ops('registered','y@example.test').startswith('sem'))
q,st,h=google_login(client()[1],G('g-z','z@example.test'),{'nonce':'outro-nonce'}); ck('nonce diferente é recusado e não cria conta','mm-g=fail' in h.get('Location','') and ops('registered','z@example.test').startswith('sem'))
for nm,mut in [('audiência errada',{'aud':'outro-cliente'}),('emissor errado',{'iss':'https://evil.test'}),('token expirado',{'exp':1,'iat':0})]:
    q,st,h=google_login(client()[1],G('g-'+nm,'bad-%d@example.test'%len(nm)),mut); ck(nm+' é recusado','mm-g=fail' in h.get('Location','') and ops('registered','bad-%d@example.test'%len(nm)).startswith('sem'))
q,st,h=google_login(client()[1],G('g-nv','nv@example.test',email_verified=False)); ck('e-mail não verificado pelo Google é recusado',ops('registered','nv@example.test').startswith('sem'))
cj,op=client(); st0,h0=start(op); l0,q0=parse(h0); st,h,b=req(op,'/?mm-google=callback&error=access_denied&state='+q0['state']); ck('usuário cancelou no Google: volta com aviso, sem sessão',not authed(cj) and 'mm-g=cancel' in h.get('Location',''))
# 4) e-mail já existente: nunca vincula por e-mail
cj,op=client(); q,st,h=google_login(op,G('g-cli1','cli1@example.test')); ck('e-mail de cliente existente NÃO entra nem vincula por e-mail',not authed(cj) and 'mm-g=exists' in h.get('Location',''),h.get('Location'))
cj,op=client(); q,st,h=google_login(op,G('g-dono','dono@example.test')); ck('e-mail de administrador nunca entra pelo Google',not authed(cj) and 'mm-g=exists' in h.get('Location',''))
ck('nenhum vínculo foi criado para cli1',ops('linked','cli1@example.test')=='[]',ops('linked','cli1@example.test'))
# 5) vincular em Segurança (senha) e entrar depois
cjc,opc,ok=pwlogin('cli1','Senha-Cli-1!x'); ck('cliente entra com senha',ok and logged_in(opc))
st,h,b=req(opc,'/my-account/seguranca/'); ck('Segurança oferece vincular o Google','Vincular minha conta Google' in b,st)
nonce=re.search(r'name="_mm_nonce" value="([^"]+)"',b); nonce=nonce.group(1) if nonce else ''
st,h,b=req(opc,'/my-account/seguranca/',{'mm_sec':'link-google','_mm_nonce':nonce,'mm_password':'Senha-Cli-1!x'}); loc,q=parse(h); ck('vincular: pede ao Google com a sessão atual',st==302 and 'accounts.google.com' in loc,(st,loc))
st,h,b=req(opc,'/?mm-google=callback&code=%s&state=%s'%(b64(dict(G('g-cli1','cli1@example.test'),nonce=q.get('nonce',''))),q.get('state',''))); ck('vínculo concluído',ops('linked','cli1@example.test')=='["google"]' and 'mm-g=linked' in h.get('Location',''),(h.get('Location'),ops('linked','cli1@example.test')))
cj,op=client(); q,st,h=google_login(op,G('g-cli1','cli1@example.test')); ck('depois de vincular, o Google entra na conta certa',authed(cj) and logged_in(op))
# o mesmo sub não vincula a outra conta
cjd,opd,ok=pwlogin('cli3','Senha-Cli-3!x'); st,h,b=req(opd,'/my-account/seguranca/'); nn=re.search(r'name="_mm_nonce" value="([^"]+)"',b).group(1)
st,h,b=req(opd,'/my-account/seguranca/',{'mm_sec':'link-google','_mm_nonce':nn,'mm_password':'Senha-Cli-3!x'}); loc,q=parse(h)
st,h,b=req(opd,'/?mm-google=callback&code=%s&state=%s'%(b64(dict(G('g-cli1','cli3@example.test'),nonce=q.get('nonce',''))),q.get('state',''))); ck('o mesmo identificador Google não vai para duas contas',ops('linked','cli3@example.test')=='[]' and 'mm-g=linkfail' in h.get('Location',''))
# link por quem não está logado: 403
cj,op=client(); st,h,b=req(op,'/?mm-google=start&purpose=link'); ck('vincular sem sessão é negado (403)',st==403,st)
st,h,b=req(opc,'/?mm-google=start&purpose=link'); ck('vincular por GET (sem nonce) é negado: não existe CSRF de vínculo',st==403,st)
# 6) desvincular
st,h,b=req(opc,'/my-account/seguranca/'); nonce=re.search(r'name="_mm_nonce" value="([^"]+)"',b).group(1)
st,h,b=req(opc,'/my-account/seguranca/',{'mm_sec':'unlink-google','_mm_nonce':nonce,'mm_password':'Senha-Cli-1!x'}); ck('cliente com senha consegue desvincular',ops('linked','cli1@example.test')=='[]')
cjg,opg=client(); google_login(opg,G('g-solo','solo-g@example.test')); st,h,b=req(opg,'/my-account/seguranca/'); ng=re.search(r'name="_mm_nonce" value="([^"]+)"',b); ng=ng.group(1) if ng else ''
st,h,b=req(opg,'/my-account/seguranca/',{'mm_sec':'unlink-google','_mm_nonce':ng}); g=json.loads(ops('gsave','solo-g@example.test')); ck('salvar o perfil de conta só-Google não cria senha nem derruba sessões',g['cred']==0 and g['active']>=1,g)
ck('conta só-Google não consegue remover o último método',ops('linked','solo-g@example.test')=='["google"]')
# 7) MFA: conta vinculada com TOTP passa pela página de segundo passo
cjc,opc,ok=pwlogin('cli1','Senha-Cli-1!x'); st,h,b=req(opc,'/my-account/seguranca/'); nonce=re.search(r'name="_mm_nonce" value="([^"]+)"',b).group(1)
st,h,b=req(opc,'/my-account/seguranca/',{'mm_sec':'link-google','_mm_nonce':nonce,'mm_password':'Senha-Cli-1!x'}); loc,q=parse(h); req(opc,'/?mm-google=callback&code=%s&state=%s'%(b64(dict(G('g-cli1','cli1@example.test'),nonce=q['nonce'])),q['state']))
sec=ops('totp','cli1'); cj,op=client(); q,st,h=google_login(op,G('g-cli1','cli1@example.test'))
ck('com 2 etapas, o Google leva à página do código e NÃO abre sessão',not authed(cj) and 'mm-mfa=1' in h.get('Location',''),h.get('Location'))
st,h,b=req(op,'/?mm-mfa=1'); nn=re.search(r'name="_mm_nonce" value="([^"]+)"',b); ck('página do segundo passo aparece','mm_code' in b)
st,h,b=req(op,'/?mm-mfa=1',{'_mm_nonce':nn.group(1),'mm_code':'000000'}); ck('código errado não entra',not authed(cj))
st,h,b=req(op,'/?mm-mfa=1',{'_mm_nonce':nn.group(1),'mm_code':ops('totpnow',sec)}); ck('código certo conclui a entrada',authed(cj) and logged_in(op),st)
# 8) suspensa
ops('suspend','cli1'); cj,op=client(); q,st,h=google_login(op,G('g-cli1','cli1@example.test')); ck('conta suspensa não entra pelo Google',not authed(cj)); ops('reset')
cj,op=client(); st,h,b=req(op,'/?mm-google=start'); ck('início por link GET não redireciona ao Google','accounts.google.com' not in h.get('Location',''),h.get('Location'))
# 9) shadow desliga
ops('mode','shadow'); cj,op=client(); st,h,b=req(op,'/?mm-google=start'); ck('fora do modo enforce não há fluxo do Google (sem redirecionar ao Google)','accounts.google.com' not in h.get('Location','')); ops('mode','enforce')
ops('google','off'); st,h,b=req(op,'/?mm-google=start'); ck('desligar no painel fecha as rotas na hora',st==404)
print('\n%d verificações, %d falhas'%(n,fail)); raise SystemExit(1 if fail else 0)
