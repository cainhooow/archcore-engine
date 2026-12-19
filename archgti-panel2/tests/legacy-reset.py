import subprocess,re,sys,urllib.request,urllib.parse,http.cookiejar
IP='192.168.0.3';N='mm-n166-web'
def php(*a): return subprocess.run(['docker','exec','-u','www-data',N,'php','/tmp/u.php',*a],capture_output=True,text=True).stdout.strip()
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
def client():
    cj=http.cookiejar.CookieJar(); return cj,urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj),NoRedir)
def get(op,url,data=None):
    try: r=op.open(urllib.request.Request(url,data=urllib.parse.urlencode(data).encode() if data else None)); return r.status,r.headers,r.read().decode('utf8','replace'),url
    except urllib.error.HTTPError as e: return e.code,e.headers,e.read().decode('utf8','replace'),url
def follow(op,url,data=None,hops=8):
    chain=[]
    while hops:
        st,h,b,u=get(op,url,data);chain.append((st,u))
        if st in(301,302,303) and h.get('Location'):
            url=urllib.parse.urljoin(u,h['Location']);data=None;hops-=1;continue
        return st,h,b,u,chain
def scenario(name,link_fn,prep=None,expect_form=True,newpass='NewPass!67890'):
    key=php('key'); 
    if prep: prep()
    cj,op=client(); st,h,b,u,chain=follow(op,'http://%s%s'%(IP,link_fn(key)))
    res={'scenario':name,'chain':[c[0] for c in chain],'final':urllib.parse.urlparse(u).path+('?'+urllib.parse.urlparse(u).query if urllib.parse.urlparse(u).query else '')}
    res['key_in_final_url']=key in u
    form=re.search(r'name="woocommerce-reset-password-nonce"\s+value="([^"]+)"',b) or re.search(r'value="([^"]+)"[^>]*name="woocommerce-reset-password-nonce"',b)
    res['reset_form_shown']=bool(form) and 'password_1' in b
    if res['reset_form_shown'] and expect_form:
        rk=re.search(r'name="reset_key"\s+value="([^"]*)"',b); rl=re.search(r'name="reset_login"\s+value="([^"]*)"',b)
        data={'password_1':newpass,'password_2':newpass,'wc_reset_password':'true','reset_key':rk.group(1) if rk else '','reset_login':rl.group(1) if rl else '','woocommerce-reset-password-nonce':form.group(1),'_wp_http_referer':urllib.parse.urlparse(u).path}
        st2,h2,b2,u2,ch2=follow(op,u,data); res['submit']=[c[0] for c in ch2]; res['new_password_ok']=php('check',newpass)=='ok'
    return res,key
def reset_old(): php('key')  # fresh key; password restored below
if __name__=='__main__':
    import json
    out=[]
    out.append(scenario('mundom legado (section=reset&token&login)',lambda k:'/auth/?section=reset&token=%s&login=qa_reset'%k)[0])
    out.append(scenario('mundom legado, link com mais de 1h',lambda k:'/auth/?section=reset&token=%s&login=qa_reset'%k,prep=lambda:php('backdate'),expect_form=False)[0])
    out.append(scenario('mundom legado, token malformado',lambda k:'/auth/?section=reset&token=%27%3Cx%3E&login=qa_reset',expect_form=False)[0])
    out.append(scenario('formato Woo (key+login) direto',lambda k:'/my-account/lost-password/?key=%s&login=qa_reset'%k,newpass='Third!Pass99')[0])
    # link reutilizado
    key=php('key');cj,op=client();follow(op,'http://%s/auth/?section=reset&token=%s&login=qa_reset'%(IP,key))
    cj2,op2=client();st,h,b,u,ch=follow(op2,'http://%s/auth/?section=reset&token=%s&login=qa_reset'%(IP,key))
    for o in out: print(json.dumps(o,ensure_ascii=False))
