"""Live HTTP check for the customer service-rate allow-list (console /int/v1 routes). Not part of the Pest suite.
Needs a Fleetbase stack with this fleetops server mounted, an admin t@example.com / Passw0rd!x9 on localhost:8000.
Run allowlist then public checks; both exit non-zero on failure."""
import json, urllib.request, urllib.parse, sys
B="http://localhost:8000"
tok=json.load(urllib.request.urlopen(urllib.request.Request(B+"/int/v1/auth/login",json.dumps({"identity":"t@example.com","password":"Passw0rd!x9"}).encode(),{"Content-Type":"application/json","Accept":"application/json"})))["token"]
H={"Authorization":"Bearer "+tok,"Accept":"application/json","Content-Type":"application/json"}
def call(m,u,b=None):
    r=urllib.request.Request(B+u,None if b is None else json.dumps(b).encode(),H,method=m)
    try: return 200,json.load(urllib.request.urlopen(r))
    except urllib.error.HTTPError as e:
        try: return e.code,json.load(e)
        except Exception: return e.code,{}
fails=[]
def check(n,ok,extra=""):
    print(("ok   " if ok else "FAIL ")+n, "" if ok else extra)
    if not ok: fails.append(n)
rates={}
for n in "AB C".replace(" ",""):
    c,r=call("POST","/int/v1/service-rates",{"service_rate":{"service_name":"Rate "+n,"service_type":"transport","rate_calculation_method":"per_meter","per_meter_unit":"km","per_meter_flat_rate_fee":100*(ord(n)-64),"base_fee":500,"currency":"USD"}})
    rates[n]=r["service_rate"]["uuid"] if c==200 else None
    check("create rate "+n,c==200,str(r)[:200])
cust={}
for n in ("limited","open"):
    c,r=call("POST","/int/v1/contacts",{"contact":{"name":n,"type":"customer","email":n+str(__import__("time").time_ns())+"@example.com"}})
    cust[n]=r["contact"]["uuid"] if c==200 else None
    check("create customer "+n,c==200,str(r)[:200])
c,r=call("PUT",f"/int/v1/contacts/{cust['limited']}/service-rates",{"service_rates":[rates["A"],rates["B"]]})
check("set list",c==200 and len(r["service_rates"])==2,str(r)[:200])
c,r=call("GET",f"/int/v1/contacts/{cust['limited']}/service-rates"); check("get list",c==200 and sorted(r["service_rates"])==sorted([rates["A"],rates["B"]]))
c,r=call("PUT",f"/int/v1/contacts/{cust['limited']}/service-rates",{"service_rates":["nope"]}); check("unknown rate refused",c==422,str((c,r))[:200])
route="1.3521,103.8198;1.2903,103.8519"
def ids(q):
    c,r=call("GET","/int/v1/service-rates/for-route?"+urllib.parse.urlencode(q)); 
    return c,sorted(x["uuid"] for x in r if x["uuid"] in rates.values()) if c==200 else r
c,got=ids({"coordinates":route,"service_type":"transport"}); check("for-route no customer: all 3",c==200 and got==sorted(rates.values()),str(got))
c,got=ids({"coordinates":route,"service_type":"transport","customer":cust["limited"]}); check("for-route limited: A,B",c==200 and got==sorted([rates["A"],rates["B"]]),str(got))
c,got=ids({"coordinates":route,"service_type":"transport","customer":cust["open"]}); check("for-route open: all 3",c==200 and got==sorted(rates.values()),str(got))
def quote(customer,service="all"):
    b={"payload":{"pickup":{"name":"A","street1":"A","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8198,1.3521]}},"dropoff":{"name":"B","street1":"B","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8519,1.2903]}}},"distance":5000,"time":600,"service_type":"transport","service":service}
    if customer: b["customer"]=customer
    return call("POST","/int/v1/service-quotes/preliminary",b)
def qrates(r): return sorted(x.get("service_rate_uuid") or x.get("service_rate",{}).get("uuid") or "" for x in r) if isinstance(r,list) else r
c,r=quote(None); check("quote no customer: 3",c==200 and len([x for x in r if x["service_rate_uuid"] in rates.values()])==3,str((c,r))[:300])
c,r=quote(cust["limited"]); check("quote limited: 2",c==200 and len([x for x in r if x["service_rate_uuid"] in rates.values()])==2,str((c,r))[:300])
c,r=quote(cust["limited"],rates["C"]); check("quote limited, rate C: never C",c==200 and all(x["service_rate_uuid"]!=rates["C"] for x in r),str((c,r))[:300])
c,r=quote(cust["limited"],rates["A"]); check("quote limited, rate A: 1",c==200 and len(r)==1,str((c,r))[:300])
c,r=quote(cust["open"],rates["C"]); check("quote open, rate C: 1",c==200 and len(r)==1,str((c,r))[:300])
# orders
c,cfg=call("GET","/int/v1/order-configs?limit=5"); cfgid=None
if c==200:
    l=cfg.get("order_configs") or cfg.get("orderConfigs") or []
    cfgid=next((x["uuid"] for x in l if x.get("key")=="transport"),None)
check("have order config",cfgid is not None,str(cfg)[:200])
c,q=quote(None,rates["C"]); quuid=q[0]["uuid"] if c==200 and q else None
check("got quote for C",quuid is not None,str((c,q))[:200])
def order(customer,quote_uuid):
    pl={"pickup":{"name":"A","street1":"A","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8198,1.3521]}},"dropoff":{"name":"B","street1":"B","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8519,1.2903]}}}
    return call("POST","/int/v1/orders",{"order":{"order_config_uuid":cfgid,"type":"transport","customer_uuid":customer,"customer_type":"fleet-ops:contact","service_quote":quote_uuid,"payload":pl}})
c,o=order(cust["limited"],quuid); check("order limited + quote of C refused",c==422,str((c,o))[:300])
c,o=order(cust["open"],quuid); check("order open + quote of C accepted",c in (200,201),str((c,o))[:300])
c,r=call("PUT",f"/int/v1/contacts/{cust['limited']}/service-rates",{"service_rates":[]}); check("empty list lifts limit",c==200)
c,got=ids({"coordinates":route,"service_type":"transport","customer":cust["limited"]}); check("for-route after lifting: all 3",got==sorted(rates.values()),str(got))
sys.exit(1 if fails else 0)
